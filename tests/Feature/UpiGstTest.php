<?php

namespace Tests\Feature;

use App\Models\ClothType;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentLink;
use App\Models\Order;
use App\Models\ShopPaymentSetting;
use App\Models\Tax;
use App\Models\User;
use App\Services\GstCalculator;
use App\Services\RazorpayGateway;
use App\Support\AmountInWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Wave 2B: UPI collect, Razorpay payment links + webhook, GST split/snapshot and GSTR-1 export.
 * Everything runs offline: the Razorpay SDK is replaced by a fake RazorpayGateway.
 */
class UpiGstTest extends TestCase
{
    use RefreshDatabase;

    private const SHOP_GSTIN = '27AAPFU0939F1ZV';      // Maharashtra (27), valid checksum
    private const CUSTOMER_GSTIN = '29AAGCB7383J1Z4';  // Karnataka (29), valid checksum
    private const WEBHOOK_SECRET = 'whsec_test_123456';

    private User $owner;
    private User $otherOwner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        forgetTaxRateCache();
        $this->owner = $this->makeUser(['type' => 'owner', 'name' => 'Owner A', 'shop_name' => 'Silai Ghar']);
        $this->owner->forceFill(['parent_id' => $this->owner->id])->save();
        $this->otherOwner = $this->makeUser(['type' => 'owner', 'name' => 'Owner B']);
        $this->otherOwner->forceFill(['parent_id' => $this->otherOwner->id])->save();
    }

    // ------------------------------------------------------------------ helpers

    private function makeUser(array $attributes = []): User
    {
        $user = new User();
        $user->forceFill(array_merge([
            'name' => 'Test User',
            'email' => uniqid('user', true) . '@example.com',
            'password' => Hash::make('correct-password'),
            'type' => 'owner',
            'lang' => 'en',
            'parent_id' => 1,
            'is_active' => 1,
            'email_verified_at' => now(),
        ], $attributes))->save();

        return $user;
    }

    private function makeStaff(User $shop, array $permissions, string $type = 'employee'): User
    {
        $staff = $this->makeUser(['type' => $type, 'parent_id' => $shop->id]);
        $role = new Role();
        $role->forceFill(['name' => $type . '-' . uniqid(), 'guard_name' => 'web', 'parent_id' => $shop->id])->save();
        foreach ($permissions as $name) {
            $role->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
        $staff->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $staff->fresh();
    }

    private function actAs(User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user);
    }

    private function makeCustomer(User $shop, ?string $gstin = null, ?string $stateCode = null): User
    {
        $customer = $this->makeUser(['type' => 'customer', 'parent_id' => $shop->id, 'name' => 'Ravi Traders', 'phone_number' => '9876543210']);
        $profile = new Customer();
        $profile->forceFill([
            'user_id' => $customer->id,
            'customer_id' => random_int(1, 99999),
            'parent_id' => $shop->id,
            'gstin' => $gstin,
            'state_code' => $stateCode,
        ])->save();

        return $customer;
    }

    private function makeTax(User $shop, float $rate): Tax
    {
        $tax = new Tax();
        $tax->forceFill(['tax' => 'GST ' . $rate, 'rate' => $rate, 'parent_id' => $shop->id])->save();

        return $tax;
    }

    private function makeClothType(User $shop, float $amount = 1000, ?Tax $tax = null, ?string $hsn = '998821'): ClothType
    {
        $clothType = new ClothType();
        $clothType->forceFill([
            'title' => 'Sherwani stitching', 'gender' => 'Male', 'amount' => $amount,
            'taxes' => $tax ? (string) $tax->id : null, 'hsn_sac' => $hsn, 'parent_id' => $shop->id,
        ])->save();

        return $clothType;
    }

    /** Invoice with one line (amount x qty, optional tax) created through the models. */
    private function makeInvoice(User $shop, ?User $customer, float $amount, int $qty = 1, ?Tax $tax = null, ?string $date = null, ?ClothType $clothType = null): Invoice
    {
        static $number = 100;
        $invoice = new Invoice();
        $invoice->forceFill([
            'invoice_id' => ++$number,
            'customer_id' => $customer ? $customer->id : 0,
            'invoice_date' => $date ?? now()->toDateString(),
            'due_date' => $date ?? now()->toDateString(),
            'status' => 'unpaid',
            'parent_id' => $shop->id,
        ])->save();

        $item = new InvoiceItem();
        $item->forceFill([
            'invoice_id' => $invoice->id,
            'cloth_type_id' => $clothType ? $clothType->id : 0,
            'quantity' => $qty,
            'amount' => $amount,
            'tax' => $tax ? (string) $tax->id : null,
            'note' => 'Stitching',
            'parent_id' => $shop->id,
        ])->save();

        return Invoice::withoutGlobalScopes()->find($invoice->id);
    }

    private function configureRazorpay(User $shop): void
    {
        ShopPaymentSetting::updateOrCreate(['parent_id' => $shop->id], [
            'razorpay_key_id' => 'rzp_test_ABCDEFGH12345',
            'razorpay_key_secret' => 'secret_key_abcdefgh',
            'razorpay_webhook_secret' => self::WEBHOOK_SECRET,
        ]);
    }

    /** Fake Razorpay: records payloads, returns a plausible Payment Link entity. */
    private function fakeGateway(): object
    {
        $fake = new class extends RazorpayGateway {
            public array $calls = [];

            public function createPaymentLink(string $keyId, string $keySecret, array $payload): array
            {
                $this->calls[] = compact('keyId', 'keySecret', 'payload');

                return [
                    'id' => 'plink_' . count($this->calls) . 'Xyz',
                    'short_url' => 'https://rzp.io/i/test' . count($this->calls),
                    'status' => 'created',
                    'amount' => $payload['amount'],
                    'currency' => $payload['currency'],
                    'reference_id' => $payload['reference_id'],
                ];
            }
        };
        $this->app->instance(RazorpayGateway::class, $fake);

        return $fake;
    }

    private function webhookBody(InvoicePaymentLink $link, int $amountPaise, string $paymentId = 'pay_TEST123'): string
    {
        return json_encode([
            'entity' => 'event',
            'event' => 'payment_link.paid',
            'payload' => [
                'payment_link' => ['entity' => [
                    'id' => $link->provider_link_id,
                    'amount' => (int) round($link->amount * 100),
                    'amount_paid' => $amountPaise,
                    'currency' => 'INR',
                    'status' => 'paid',
                    'reference_id' => $link->reference_id,
                    'notes' => ['invoice_id' => (string) $link->invoice_id, 'shop_id' => (string) $link->parent_id],
                ]],
                'payment' => ['entity' => [
                    'id' => $paymentId,
                    'amount' => $amountPaise,
                    'currency' => 'INR',
                    'status' => 'captured',
                ]],
            ],
        ]);
    }

    private function postWebhook(int $shopId, string $body, ?string $secret)
    {
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($secret !== null) {
            $headers['HTTP_X_RAZORPAY_SIGNATURE'] = hash_hmac('sha256', $body, $secret);
        }

        return $this->call('POST', '/api/webhooks/razorpay/' . $shopId, [], [], [], $headers, $body);
    }

    // ------------------------------------------------------------------ UPI

    public function test_upi_requires_configured_upi_id_and_builds_correct_uri(): void
    {
        $customer = $this->makeCustomer($this->owner);
        $invoice = $this->makeInvoice($this->owner, $customer, 500, 2);
        InvoicePayment::forceCreate(['invoice_id' => $invoice->id, 'amount' => 200, 'payment_status' => 'Success', 'parent_id' => $this->owner->id, 'payment_type' => 'cash']);

        $this->actAs($this->owner);
        $this->getJson("/api/invoices/{$invoice->id}/upi")
            ->assertStatus(422)->assertJsonPath('code', 'upi_not_configured');

        $this->postJson('/api/settings/payments', ['upi_id' => 'not a vpa'])->assertStatus(422);
        $this->postJson('/api/settings/payments', ['upi_id' => 'shop.one@okhdfcbank', 'upi_payee_name' => 'Silai Ghar'])
            ->assertOk()->assertJsonPath('data.upi_configured', true);

        $response = $this->getJson("/api/invoices/{$invoice->id}/upi")->assertOk();
        $expected = 'upi://pay?pa=shop.one@okhdfcbank&pn=Silai%20Ghar&am=800.00&cu=INR'
            . '&tn=Invoice%20%23' . $invoice->invoice_id
            . '&tr=DD' . $this->owner->id . 'INV' . $invoice->id;
        $response->assertJsonPath('upi_uri', $expected)
            ->assertJsonPath('data.upi_uri', $expected)
            ->assertJsonPath('amount_due_value', 800)
            ->assertJsonPath('amount_due', '₹800.00');
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $response->json('qr_svg_data_uri'));
    }

    public function test_upi_and_payment_link_are_shop_scoped(): void
    {
        $invoice = $this->makeInvoice($this->owner, $this->makeCustomer($this->owner), 1000);
        ShopPaymentSetting::create(['parent_id' => $this->otherOwner->id, 'upi_id' => 'other@ybl']);
        $this->configureRazorpay($this->otherOwner);
        $this->fakeGateway();

        $this->actAs($this->otherOwner);
        $this->getJson("/api/invoices/{$invoice->id}/upi")->assertStatus(404);
        $this->postJson("/api/invoices/{$invoice->id}/payment-link")->assertStatus(404);
        $this->assertSame(0, InvoicePaymentLink::count());

        // Settings belong to the caller's shop only.
        $this->actAs($this->owner);
        $this->getJson('/api/settings/payments')->assertOk()->assertJsonPath('data.upi_id', null)
            ->assertJsonPath('data.razorpay_configured', false);

        // Staff that are not managers can't read or change payment settings.
        $staff = $this->makeStaff($this->owner, ['manage invoice']);
        $this->actAs($staff);
        $this->getJson('/api/settings/payments')->assertStatus(403);
        $this->postJson('/api/settings/payments', ['upi_id' => 'evil@ybl'])->assertStatus(403);
    }

    // ------------------------------------------------------------------ Razorpay settings + links

    public function test_payment_settings_store_secrets_encrypted_and_return_them_masked(): void
    {
        $this->actAs($this->owner);
        $this->postJson('/api/settings/payments', ['razorpay_key_id' => 'bad_key'])->assertStatus(422);

        $response = $this->postJson('/api/settings/payments', [
            'razorpay_key_id' => 'rzp_live_ABCDEFGH12345',
            'razorpay_key_secret' => 'super-secret-value-123',
            'razorpay_webhook_secret' => 'hook-secret-value-456',
        ])->assertOk();
        $this->assertStringNotContainsString('super-secret-value-123', $response->getContent());
        $this->assertStringNotContainsString('hook-secret-value-456', $response->getContent());
        $response->assertJsonPath('data.razorpay_configured', true)
            ->assertJsonPath('data.razorpay_key_secret_set', true)
            ->assertJsonPath('data.razorpay_webhook_url', url('/api/webhooks/razorpay/' . $this->owner->id));

        $raw = DB::table('shop_payment_settings')->where('parent_id', $this->owner->id)->first();
        $this->assertNotSame('super-secret-value-123', $raw->razorpay_key_secret);
        $this->assertStringNotContainsString('super-secret', (string) $raw->razorpay_key_secret);

        // Saving without secrets keeps the stored ones.
        $this->postJson('/api/settings/payments', ['upi_id' => 'shop@okaxis', 'razorpay_key_secret' => ''])->assertOk();
        $settings = ShopPaymentSetting::where('parent_id', $this->owner->id)->first();
        $this->assertSame('super-secret-value-123', $settings->razorpay_key_secret);
        $this->assertSame('hook-secret-value-456', $settings->razorpay_webhook_secret);

        $get = $this->getJson('/api/settings/payments')->assertOk();
        $this->assertStringNotContainsString('super-secret-value-123', $get->getContent());
        $this->assertStringContainsString('•', (string) $get->json('data.razorpay_key_secret'));
    }

    public function test_payment_link_requires_keys_and_is_created_for_amount_due(): void
    {
        $fake = $this->fakeGateway();
        $invoice = $this->makeInvoice($this->owner, $this->makeCustomer($this->owner), 750, 2);

        $this->actAs($this->owner);
        $this->postJson("/api/invoices/{$invoice->id}/payment-link")
            ->assertStatus(422)->assertJsonPath('code', 'razorpay_not_configured');

        $this->configureRazorpay($this->owner);
        $response = $this->postJson("/api/invoices/{$invoice->id}/payment-link")->assertOk()
            ->assertJsonPath('short_url', 'https://rzp.io/i/test1')
            ->assertJsonPath('status', 'created')
            ->assertJsonPath('amount_value', 1500)
            ->assertJsonPath('amount', '₹1,500.00');

        $this->assertCount(1, $fake->calls);
        $payload = $fake->calls[0]['payload'];
        $this->assertSame(150000, $payload['amount']);
        $this->assertSame('INR', $payload['currency']);
        $this->assertSame((string) $invoice->id, $payload['notes']['invoice_id']);
        $this->assertSame((string) $this->owner->id, $payload['notes']['shop_id']);
        $this->assertSame('secret_key_abcdefgh', $fake->calls[0]['keySecret']);
        $this->assertLessThanOrEqual(40, strlen($payload['reference_id']));

        $link = InvoicePaymentLink::first();
        $this->assertSame('plink_1Xyz', $link->provider_link_id);
        $this->assertEquals(1500, (float) $link->amount);
        $this->assertSame($this->owner->id, (int) $link->parent_id);

        // Same amount still open: the link is reused, not created twice.
        $this->postJson("/api/invoices/{$invoice->id}/payment-link")->assertOk()->assertJsonPath('data.reused', true);
        $this->assertCount(1, $fake->calls);
        // A forced new attempt gets a different reference id.
        $this->postJson("/api/invoices/{$invoice->id}/payment-link", ['force_new' => true])->assertOk();
        $this->assertCount(2, $fake->calls);
        $this->assertNotSame($payload['reference_id'], $fake->calls[1]['payload']['reference_id']);
    }

    // ------------------------------------------------------------------ webhook

    private function createdLink(): InvoicePaymentLink
    {
        $this->fakeGateway();
        $this->configureRazorpay($this->owner);
        $invoice = $this->makeInvoice($this->owner, $this->makeCustomer($this->owner), 1200);
        $this->actAs($this->owner);
        $this->postJson("/api/invoices/{$invoice->id}/payment-link")->assertOk();
        $this->app['auth']->forgetGuards();

        return InvoicePaymentLink::firstOrFail();
    }

    public function test_webhook_rejects_bad_signature(): void
    {
        $link = $this->createdLink();
        $body = $this->webhookBody($link, 120000);

        $this->postWebhook($this->owner->id, $body, null)->assertStatus(400);
        $this->postWebhook($this->owner->id, $body, 'wrong-secret')->assertStatus(400);
        // Signed with shop A's secret but sent to shop B's endpoint (no webhook secret there).
        $this->postWebhook($this->otherOwner->id, $body, self::WEBHOOK_SECRET)->assertStatus(404);

        $this->assertSame(0, InvoicePayment::count());
        $this->assertSame('created', $link->fresh()->status);
    }

    public function test_webhook_records_payment_once_and_ignores_replays(): void
    {
        $link = $this->createdLink();
        $body = $this->webhookBody($link, 120000);

        $this->postWebhook($this->owner->id, $body, self::WEBHOOK_SECRET)->assertOk()->assertJsonPath('status', 'recorded');
        $this->postWebhook($this->owner->id, $body, self::WEBHOOK_SECRET)->assertOk()->assertJsonPath('status', 'duplicate');

        $payments = InvoicePayment::where('invoice_id', $link->invoice_id)->get();
        $this->assertCount(1, $payments);
        $this->assertSame('pay_TEST123', $payments[0]->transaction_id);
        $this->assertEquals(1200, (float) $payments[0]->amount);
        $this->assertSame($this->owner->id, (int) $payments[0]->parent_id);

        $invoice = Invoice::withoutGlobalScopes()->find($link->invoice_id);
        $this->assertSame('paid', $invoice->status);
        $this->assertEquals(0, round($invoice->getInvoiceDueAmount(), 2));
        $this->assertSame('paid', $link->fresh()->status);
    }

    public function test_webhook_rejects_amount_mismatch(): void
    {
        $link = $this->createdLink();
        $body = $this->webhookBody($link, 100);

        $this->postWebhook($this->owner->id, $body, self::WEBHOOK_SECRET)->assertStatus(422);
        $this->assertSame(0, InvoicePayment::count());
        $this->assertSame('unpaid', Invoice::withoutGlobalScopes()->find($link->invoice_id)->status);
    }

    // ------------------------------------------------------------------ GST

    public function test_gstin_validation_and_state_derivation(): void
    {
        $this->assertTrue(GstCalculator::isValidGstin(self::SHOP_GSTIN));
        $this->assertTrue(GstCalculator::isValidGstin(strtolower(self::CUSTOMER_GSTIN)));
        $this->assertFalse(GstCalculator::isValidGstin('27AAPFU0939F1ZX'), 'bad checksum');
        $this->assertFalse(GstCalculator::isValidGstin('27AAPFU0939F1Z'), 'too short');
        $this->assertFalse(GstCalculator::isValidGstin('99AAPFU0939F1ZV'), 'unknown state');
        $this->assertSame('27', GstCalculator::stateFromGstin(self::SHOP_GSTIN));
        $this->assertSame('29', GstCalculator::stateFromGstin(self::CUSTOMER_GSTIN));

        $this->actAs($this->owner);
        $this->postJson('/api/settings/gst', ['gstin' => '27AAPFU0939F1ZX'])->assertStatus(422);
        $this->postJson('/api/settings/gst', ['gstin' => self::SHOP_GSTIN, 'state_code' => '29'])->assertOk()
            ->assertJsonPath('data.gstin', self::SHOP_GSTIN)
            ->assertJsonPath('data.state_code', '27')
            ->assertJsonPath('data.registered', true);

        // Customer GSTIN through the customer API.
        $this->postJson('/api/customers', [
            'name' => 'B2B Buyer', 'email' => 'b2b@example.com', 'phone_number' => '9000000000', 'gstin' => 'BADGSTIN',
        ])->assertStatus(422);
        $this->postJson('/api/customers', [
            'name' => 'B2B Buyer', 'email' => 'b2b@example.com', 'phone_number' => '9000000000', 'gstin' => self::CUSTOMER_GSTIN,
        ])->assertOk()->assertJsonPath('data.gstin', self::CUSTOMER_GSTIN)->assertJsonPath('data.state_code', '29');
    }

    public function test_intra_state_split_into_cgst_and_sgst_and_inter_state_into_igst(): void
    {
        $this->owner->forceFill(['gstin' => self::SHOP_GSTIN, 'state_code' => '27'])->save();
        $tax = $this->makeTax($this->owner, 18);
        $clothType = $this->makeClothType($this->owner, 1000, $tax);

        // Intra-state (unregistered local customer), created through the API invoice endpoint.
        $local = $this->makeCustomer($this->owner);
        $order = new Order();
        $order->forceFill([
            'order_id' => 1, 'customer_id' => $local->id, 'order_date' => now()->toDateString(),
            'deadline_date' => now()->toDateString(), 'quantity' => 1, 'cloth_type' => $clothType->id,
            'status' => 'pending', 'parent_id' => $this->owner->id,
        ])->save();
        $this->actAs($this->owner);
        $created = $this->postJson('/api/invoices', [
            'invoice_id' => 1, 'customer_id' => $local->id, 'invoice_date' => now()->toDateString(), 'due_date' => now()->toDateString(),
        ])->assertOk();
        $intra = Invoice::withoutGlobalScopes()->find($created->json('data.id'));
        $this->assertSame(self::SHOP_GSTIN, $intra->supplier_gstin);
        $this->assertSame('27', $intra->place_of_supply);
        $this->assertEquals(1000, (float) $intra->taxable_value);
        $this->assertEquals(90, (float) $intra->cgst);
        $this->assertEquals(90, (float) $intra->sgst);
        $this->assertEquals(0, (float) $intra->igst);
        $this->assertEquals(1180, round($intra->getTotal(), 2), 'totals are unchanged');
        $item = InvoiceItem::where('invoice_id', $intra->id)->first();
        $this->assertSame('998821', $item->hsn_sac);
        $this->assertEquals(18, (float) $item->gst_rate);

        $show = $this->getJson("/api/invoices/{$intra->id}")->assertOk();
        $show->assertJsonPath('data.gst.registered', true)
            ->assertJsonPath('data.gst.supply_type', 'intra_state')
            ->assertJsonPath('data.gst.document_title', 'Tax Invoice')
            ->assertJsonPath('data.gst.place_of_supply_label', '27-Maharashtra')
            ->assertJsonPath('data.gst.lines.0.hsn_sac', '998821')
            ->assertJsonPath('data.gst.amount_in_words', 'Indian Rupees One Thousand One Hundred Eighty Only');

        // Inter-state: registered customer in Karnataka.
        $b2b = $this->makeCustomer($this->owner, self::CUSTOMER_GSTIN);
        $inter = $this->makeInvoice($this->owner, $b2b, 1000, 1, $tax, null, $clothType);
        $this->assertSame(self::CUSTOMER_GSTIN, $inter->customer_gstin);
        $this->assertSame('29', $inter->place_of_supply);
        $this->assertEquals(0, (float) $inter->cgst);
        $this->assertEquals(0, (float) $inter->sgst);
        $this->assertEquals(180, (float) $inter->igst);

        // Unregistered customer with a different state on file is inter-state too.
        $outOfState = $this->makeCustomer($this->owner, null, '07');
        $delhi = $this->makeInvoice($this->owner, $outOfState, 500, 1, $tax);
        $this->assertSame('07', $delhi->place_of_supply);
        $this->assertEquals(90, (float) $delhi->igst);

        // Snapshot: changing the shop's GSTIN later does not rewrite historical invoices.
        $this->owner->forceFill(['gstin' => self::CUSTOMER_GSTIN, 'state_code' => '29'])->save();
        $this->assertSame(self::SHOP_GSTIN, Invoice::withoutGlobalScopes()->find($intra->id)->supplier_gstin);

        $this->assertSame(['cgst' => 0.03, 'sgst' => 0.02, 'igst' => 0.0], GstCalculator::split(0.05, false));
        $this->assertSame('Indian Rupees Twelve Lakh Thirty Four Thousand Five Hundred Sixty Seven and Eighty Nine Paise Only', AmountInWords::inr(1234567.89));
    }

    public function test_non_gst_shop_is_unaffected(): void
    {
        $tax = $this->makeTax($this->owner, 18);
        $invoice = $this->makeInvoice($this->owner, $this->makeCustomer($this->owner, self::CUSTOMER_GSTIN), 1000, 1, $tax);

        $this->assertNull($invoice->supplier_gstin);
        $this->assertNull($invoice->place_of_supply);
        $this->assertNull($invoice->cgst);
        $this->assertNull($invoice->igst);
        $this->assertNull(InvoiceItem::where('invoice_id', $invoice->id)->first()->gst_rate);

        $this->actAs($this->owner);
        $this->assertEquals(1180, round($invoice->getTotal(), 2));
        $this->getJson("/api/invoices/{$invoice->id}")->assertOk()
            ->assertJsonPath('data.summary.total_value', 1180)
            ->assertJsonPath('data.gst.registered', false)
            ->assertJsonPath('data.gst.document_title', 'Invoice');

        // The web invoice page renders without the GST block.
        $html = view('invoice.partials.gst_summary', ['invoice' => $invoice])->render();
        $this->assertStringNotContainsString('TAX INVOICE', $html);
    }

    public function test_gst_partial_renders_tax_invoice_fields(): void
    {
        $this->owner->forceFill(['gstin' => self::SHOP_GSTIN, 'state_code' => '27'])->save();
        $tax = $this->makeTax($this->owner, 12);
        $invoice = $this->makeInvoice($this->owner, $this->makeCustomer($this->owner, self::CUSTOMER_GSTIN), 1000, 1, $tax, null, $this->makeClothType($this->owner, 1000, $tax, '6203'));

        $this->actAs($this->owner);
        $html = view('invoice.partials.gst_summary', ['invoice' => $invoice, 'currency' => 'Rs. '])->render();
        foreach (['TAX INVOICE', self::SHOP_GSTIN, self::CUSTOMER_GSTIN, '29-Karnataka', '6203', 'IGST', 'Rs. 120.00', 'Indian Rupees One Thousand One Hundred Twenty Only'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
    }

    // ------------------------------------------------------------------ GSTR-1

    public function test_gstr1_csv_headers_and_aggregation(): void
    {
        $this->owner->forceFill(['gstin' => self::SHOP_GSTIN, 'state_code' => '27'])->save();
        $tax18 = $this->makeTax($this->owner, 18);
        $tax5 = $this->makeTax($this->owner, 5);
        $suit = $this->makeClothType($this->owner, 1000, $tax18, '998821');
        $fabric = $this->makeClothType($this->owner, 200, $tax5, '5208');
        $month = '2026-11';

        $this->makeInvoice($this->owner, $this->makeCustomer($this->owner, self::CUSTOMER_GSTIN), 1000, 1, $tax18, '2026-11-05', $suit);
        $this->makeInvoice($this->owner, $this->makeCustomer($this->owner), 1000, 2, $tax18, '2026-11-10', $suit);
        $this->makeInvoice($this->owner, $this->makeCustomer($this->owner), 500, 1, $tax18, '2026-11-20', $suit);
        $this->makeInvoice($this->owner, $this->makeCustomer($this->owner), 200, 3, $tax5, '2026-11-21', $fabric);
        $this->makeInvoice($this->owner, $this->makeCustomer($this->owner), 999, 1, $tax18, '2026-10-31', $suit); // other month
        // Another shop's invoice in the same month never shows up.
        $this->otherOwner->forceFill(['gstin' => self::CUSTOMER_GSTIN])->save();
        $this->makeInvoice($this->otherOwner, $this->makeCustomer($this->otherOwner), 7777, 1, null, '2026-11-15');

        $this->actAs($this->owner);

        $csv = $this->get("/api/reports/gstr1?month={$month}&section=b2b&format=csv")->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('Content-Type'));
        $lines = array_values(array_filter(explode("\n", $csv->getContent())));
        $this->assertSame('"GSTIN/UIN of Recipient","Receiver Name","Invoice Number","Invoice date","Invoice Value","Place Of Supply","Reverse Charge","Applicable % of Tax Rate","Invoice Type","E-Commerce GSTIN",Rate,"Taxable Value","Cess Amount"', $lines[0]);
        $this->assertCount(2, $lines);
        $row = str_getcsv($lines[1]);
        $this->assertSame(self::CUSTOMER_GSTIN, $row[0]);
        $this->assertSame('05-Nov-2026', $row[3]);
        $this->assertSame('1180.00', $row[4]);
        $this->assertSame('29-Karnataka', $row[5]);
        $this->assertSame('18', $row[10]);
        $this->assertSame('1000.00', $row[11]);

        $b2cs = $this->getJson("/api/reports/gstr1?month={$month}&section=b2cs")->assertOk();
        $this->assertSame(['Type', 'Place Of Supply', 'Applicable % of Tax Rate', 'Rate', 'Taxable Value', 'Cess Amount', 'E-Commerce GSTIN'], $b2cs->json('headers'));
        $rows = collect($b2cs->json('data'))->keyBy('Rate');
        $this->assertCount(2, $rows);
        $this->assertSame('2500.00', $rows['18']['Taxable Value']); // 2000 + 500 aggregated
        $this->assertSame('27-Maharashtra', $rows['18']['Place Of Supply']);
        $this->assertSame('OE', $rows['18']['Type']);
        $this->assertSame('600.00', $rows['5']['Taxable Value']);

        $hsn = $this->getJson("/api/reports/gstr1?month={$month}&section=hsn")->assertOk();
        $this->assertSame('HSN', $hsn->json('headers.0'));
        $byHsn = collect($hsn->json('data'))->keyBy('HSN');
        $this->assertSame('3500.00', $byHsn['998821']['Taxable Value']);
        $this->assertSame('4', $byHsn['998821']['Total Quantity']);
        $this->assertSame('180.00', $byHsn['998821']['Integrated Tax Amount']);    // B2B Karnataka
        $this->assertSame('225.00', $byHsn['998821']['Central Tax Amount']);       // 2500 x 9%
        $this->assertSame('225.00', $byHsn['998821']['State/UT Tax Amount']);
        $this->assertSame('NA', $byHsn['998821']['UQC']);
        $this->assertSame('3', $byHsn['5208']['Total Quantity']);
        $this->assertSame('15.00', $byHsn['5208']['Central Tax Amount']);

        $this->getJson('/api/reports/gstr1?month=2026-13&section=b2b')->assertStatus(422);
        $this->getJson("/api/reports/gstr1?month={$month}&section=xyz")->assertStatus(422);

        // Permission: staff need "manage income report".
        $this->actAs($this->makeStaff($this->owner, ['manage invoice']));
        $this->getJson("/api/reports/gstr1?month={$month}&section=b2b")->assertStatus(403);
        $this->actAs($this->makeStaff($this->owner, ['manage income report']));
        $this->getJson("/api/reports/gstr1?month={$month}&section=b2b")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_web_invoice_page_shows_upi_qr_and_tax_invoice_and_gstr1_download(): void
    {
        $this->seed(\Database\Seeders\DefaultDataUsersTableSeeder::class);
        $owner = User::where('email', 'owner@gmail.com')->firstOrFail();
        $owner->forceFill(['gstin' => self::SHOP_GSTIN, 'state_code' => '27'])->save();
        $tax = $this->makeTax($owner, 18);
        $invoice = $this->makeInvoice($owner, $this->makeCustomer($owner, self::CUSTOMER_GSTIN), 1000, 1, $tax, '2026-11-05', $this->makeClothType($owner, 1000, $tax));

        // No UPI id configured: no QR (and never a placeholder UPI id).
        $html = $this->actingAs($owner)->get(route('invoice.show', \Illuminate\Support\Facades\Crypt::encrypt($invoice->id)))
            ->assertOk()->getContent();
        $this->assertStringNotContainsString('alt="UPI QR Code"', $html);
        $this->assertStringNotContainsString('darzidesk@upi', $html);
        $this->assertStringContainsString('TAX INVOICE', $html);
        $this->assertStringContainsString(self::CUSTOMER_GSTIN, $html);
        $this->assertStringContainsString('29-Karnataka', $html);

        ShopPaymentSetting::create(['parent_id' => $owner->id, 'upi_id' => 'silaighar@okicici']);
        $html = $this->actingAs($owner)->get(route('invoice.show', \Illuminate\Support\Facades\Crypt::encrypt($invoice->id)))
            ->assertOk()->getContent();
        $this->assertStringContainsString('alt="UPI QR Code"', $html);
        $this->assertStringContainsString('silaighar@okicici', $html);

        $csv = $this->actingAs($owner)->get(route('report.gstr1', ['month' => '2026-11', 'section' => 'b2b']))->assertOk();
        $this->assertStringContainsString(self::CUSTOMER_GSTIN, $csv->getContent());
        $this->actingAs($owner)->get(route('income.data'))->assertOk()->assertSee('GSTR-1');

        // Web settings page: secrets are never echoed back.
        $this->actingAs($owner)->post(route('payment.collection.settings.update'), [
            'upi_id' => 'silaighar@okicici', 'gstin' => self::SHOP_GSTIN,
            'razorpay_key_id' => 'rzp_test_WEB12345', 'razorpay_key_secret' => 'web-secret-987654',
        ])->assertRedirect(route('payment.collection.settings'));
        $page = $this->actingAs($owner)->get(route('payment.collection.settings'))->assertOk()->getContent();
        $this->assertStringContainsString('rzp_test_WEB12345', $page);
        $this->assertStringNotContainsString('web-secret-987654', $page);
        $this->assertSame('web-secret-987654', ShopPaymentSetting::where('parent_id', $owner->id)->first()->razorpay_key_secret);
        $this->actingAs($owner)->post(route('payment.collection.settings.update'), ['gstin' => '27AAPFU0939F1ZX'])->assertRedirect();
        $this->assertSame(self::SHOP_GSTIN, $owner->fresh()->gstin);
    }

    public function test_invoice_pdf_renders_with_gst_block_and_upi_qr(): void
    {
        $this->owner->forceFill(['gstin' => self::SHOP_GSTIN, 'state_code' => '27'])->save();
        $tax = $this->makeTax($this->owner, 18);
        $clothType = $this->makeClothType($this->owner, 1000, $tax);
        $customer = $this->makeCustomer($this->owner);

        $this->actAs($this->owner);
        $this->postJson('/api/settings/payments', ['upi_id' => 'shop.one@okhdfcbank'])->assertOk();
        $invoice = $this->makeInvoice($this->owner, $customer, 1000, 1, $tax, null, $clothType);

        $html = view('pdf.documents.invoice', [
            'shop' => \App\Services\ShopDocuments::shop((int) $this->owner->id),
            'invoice' => $invoice->fresh(),
            'number' => 'INV-1', 'customer' => $customer, 'lines' => [], 'payments' => [], 'status' => 'Unpaid',
            'trackingUrl' => null, 'qrDataUri' => null,
            'summary' => ['sub_total' => '1', 'tax' => '1', 'total' => '1', 'paid' => '0', 'due' => '1'],
        ])->render();
        $this->assertStringContainsString('by UPI', $html);
        $this->assertStringContainsString('shop.one@okhdfcbank', $html);

        $response = $this->get("/api/invoices/{$invoice->id}/pdf");
        $response->assertOk();
        $this->assertStringStartsWith('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }
}
