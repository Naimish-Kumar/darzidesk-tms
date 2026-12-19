<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppMessage;
use App\Models\Appointment;
use App\Models\ClothType;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderReminder;
use App\Models\User;
use App\Services\ShopDocuments;
use App\Support\CommunicationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Wave 2A: invoice / receipt / ready-slip PDFs, signed share links, WhatsApp auto-send,
 * scheduled reminders, and the web communication / permission leftovers.
 */
class DocumentsRemindersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $otherOwner;

    /** HTTP status the faked WhatsApp Cloud API answers with. */
    private int $graphStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        // No real FCM / WhatsApp / Twilio calls from tests.
        Http::fake(function ($request) {
            return str_contains($request->url(), 'graph.facebook.com')
                ? Http::response(['ok' => $this->graphStatus < 400], $this->graphStatus)
                : Http::response([], 200);
        });
        config(['services.whatsapp.driver' => 'none']);

        $this->owner = $this->makeUser(['type' => 'owner', 'name' => 'Owner One']);
        $this->owner->forceFill(['parent_id' => $this->owner->id])->save();
        $this->otherOwner = $this->makeUser(['type' => 'owner', 'name' => 'Owner Two']);
        $this->otherOwner->forceFill(['parent_id' => $this->otherOwner->id])->save();
    }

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

    private function makeCustomer(User $shop, string $phone = '9876543210'): User
    {
        return $this->makeUser(['type' => 'customer', 'parent_id' => $shop->id, 'name' => 'Ravi Kumar', 'phone_number' => $phone]);
    }

    private function makeOrder(User $shop, array $attributes = [], ?User $customer = null): Order
    {
        $customer = $customer ?? $this->makeCustomer($shop);
        $clothType = new ClothType();
        $clothType->forceFill(['title' => 'Kurta', 'gender' => 'Male', 'amount' => 500, 'parent_id' => $shop->id])->save();

        $order = new Order();
        $order->forceFill(array_merge([
            'order_id' => random_int(1, 99999),
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'deadline_date' => now()->addDays(10)->toDateString(),
            'quantity' => 1,
            'cloth_type' => $clothType->id,
            'status' => 'pending',
            'parent_id' => $shop->id,
        ], $attributes))->save();

        return $order;
    }

    /** Invoice for $order with one item (2 x 500) and one 300 payment. */
    private function makeInvoice(Order $order): array
    {
        $invoice = new Invoice();
        $invoice->forceFill([
            'invoice_id' => random_int(1, 99999),
            'customer_id' => $order->customer_id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'partial_paid',
            'parent_id' => $order->parent_id,
        ])->save();

        $item = new InvoiceItem();
        $item->forceFill([
            'invoice_id' => $invoice->id, 'cloth_type_id' => $order->cloth_type, 'quantity' => 2,
            'amount' => 500, 'parent_id' => $order->parent_id,
        ])->save();

        $payment = new InvoicePayment();
        $payment->forceFill([
            'invoice_id' => $invoice->id, 'payment_type' => 'cash', 'amount' => 300,
            'payment_date' => now()->toDateString(), 'parent_id' => $order->parent_id, 'payment_status' => 'Success',
        ])->save();

        $order->forceFill(['invoice' => $invoice->id])->saveQuietly();

        return [$invoice, $payment];
    }

    private function enableAutoSend(User $shop, array $extra = []): void
    {
        CommunicationSettings::save($shop->id, array_merge(['whatsapp_auto_send' => 'on'], $extra));
    }

    // ---------------------------------------------------------------- PDFs

    public function test_pdfs_are_returned_as_pdf_and_scoped_to_the_shop(): void
    {
        $order = $this->makeOrder($this->owner);
        [$invoice, $payment] = $this->makeInvoice($order);
        $this->actAs($this->owner);

        $this->get("/api/invoices/{$invoice->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/api/invoices/{$invoice->id}/payments/{$payment->id}/receipt-pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/api/orders/{$order->id}/ready-slip-pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/api/invoices/{$invoice->id}/pdf?download=1")->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=Invoice-' . $invoice->invoice_id . '.pdf');

        // Another shop gets 404 for all of them.
        $this->actAs($this->otherOwner);
        $this->getJson("/api/invoices/{$invoice->id}/pdf")->assertNotFound();
        $this->getJson("/api/invoices/{$invoice->id}/payments/{$payment->id}/receipt-pdf")->assertNotFound();
        $this->getJson("/api/orders/{$order->id}/ready-slip-pdf")->assertNotFound();
        $this->getJson("/api/orders/{$order->id}/share-links")->assertNotFound();
    }

    public function test_receipt_pdf_rejects_a_payment_of_another_invoice(): void
    {
        $order = $this->makeOrder($this->owner);
        [$invoice] = $this->makeInvoice($order);
        [, $otherPayment] = $this->makeInvoice($this->makeOrder($this->owner));
        $this->actAs($this->owner);

        $this->getJson("/api/invoices/{$invoice->id}/payments/{$otherPayment->id}/receipt-pdf")->assertNotFound();
    }

    public function test_pdf_routes_require_invoice_or_order_permission(): void
    {
        $order = $this->makeOrder($this->owner);
        [$invoice] = $this->makeInvoice($order);

        $this->actAs($this->makeStaff($this->owner, ['manage customer']));
        $this->getJson("/api/invoices/{$invoice->id}/pdf")->assertForbidden();
        $this->getJson("/api/orders/{$order->id}/share-links")->assertForbidden();

        $this->actAs($this->makeStaff($this->owner, ['show invoice']));
        $this->get("/api/invoices/{$invoice->id}/pdf")->assertOk();
    }

    // ---------------------------------------------------------------- Share links & signed URLs

    public function test_share_links_normalise_the_phone_and_sign_pdf_links(): void
    {
        $customer = $this->makeCustomer($this->owner, '098765-43210');
        $order = $this->makeOrder($this->owner, [], $customer);
        $this->makeInvoice($order);
        $this->actAs($this->owner);

        $response = $this->getJson("/api/orders/{$order->id}/share-links")->assertOk()
            ->assertJsonPath('data.phone_normalized', '919876543210')
            ->assertJsonPath('data.wa_url', 'https://wa.me/919876543210')
            ->assertJsonStructure(['data' => [
                'messages' => ['confirmation' => ['text', 'wa_url'], 'status' => ['text', 'wa_url'], 'ready' => ['text', 'wa_url']],
                'documents' => ['invoice_pdf', 'receipt_pdf', 'ready_slip_pdf'],
                'tracking_url', 'links_expire_at',
            ]]);

        $this->assertStringStartsWith('https://wa.me/919876543210?text=', $response->json('data.messages.ready.wa_url'));
        foreach (['invoice_pdf', 'receipt_pdf', 'ready_slip_pdf'] as $key) {
            $this->assertStringContainsString('signature=', $response->json("data.documents.$key"));
        }
    }

    public function test_phone_normalisation(): void
    {
        $this->assertSame('919876543210', ShopDocuments::normalizePhone('9876543210'));
        $this->assertSame('919876543210', ShopDocuments::normalizePhone('+91 98765 43210'));
        $this->assertSame('919876543210', ShopDocuments::normalizePhone('09876543210'));
        $this->assertSame('919876543210', ShopDocuments::normalizePhone('0091-98765-43210'));
        $this->assertSame('919876543210', ShopDocuments::normalizePhone('919876543210'));
        $this->assertSame('447911123456', ShopDocuments::normalizePhone('+44 7911 123456'));
        $this->assertNull(ShopDocuments::normalizePhone(''));
        $this->assertNull(ShopDocuments::normalizePhone('12345'));
        $this->assertNull(ShopDocuments::normalizePhone('1234567890')); // not a valid Indian mobile
    }

    public function test_signed_pdf_url_works_without_login_and_fails_when_tampered(): void
    {
        $order = $this->makeOrder($this->owner);
        [$invoice, $payment] = $this->makeInvoice($order);
        [$otherInvoice] = $this->makeInvoice($this->makeOrder($this->otherOwner));

        $this->app['auth']->forgetGuards();

        $url = ShopDocuments::signedInvoiceUrl($invoice);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(ShopDocuments::signedReceiptUrl($invoice, $payment))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(ShopDocuments::signedReadySlipUrl($order))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Pointing the signed link at another invoice, or dropping the signature, is refused.
        $tampered = str_replace("/invoice/{$invoice->id}?", "/invoice/{$otherInvoice->id}?", $url);
        $this->assertNotSame($url, $tampered);
        $this->get($tampered)->assertForbidden();
        $this->get(strtok($url, '?'))->assertForbidden();

        // Expired links are refused too.
        $this->travel(ShopDocuments::LINK_TTL_DAYS + 1)->days();
        $this->get($url)->assertForbidden();
    }

    // ---------------------------------------------------------------- Auto-send

    public function test_auto_send_dispatches_only_when_enabled_and_configured(): void
    {
        Bus::fake([SendWhatsAppMessage::class]);

        // Sender not configured: nothing, even with the shop setting on.
        $this->enableAutoSend($this->owner);
        $this->makeOrder($this->owner);
        Bus::assertNotDispatched(SendWhatsAppMessage::class);

        // Configured but the shop has auto-send off.
        config(['services.whatsapp.driver' => 'log']);
        CommunicationSettings::save($this->owner->id, ['whatsapp_auto_send' => 'off']);
        $this->makeOrder($this->owner);
        Bus::assertNotDispatched(SendWhatsAppMessage::class);

        // Configured and on: order confirmation goes out once.
        $this->enableAutoSend($this->owner);
        $order = $this->makeOrder($this->owner);
        Bus::assertDispatchedTimes(SendWhatsAppMessage::class, 1);
        Bus::assertDispatched(SendWhatsAppMessage::class, function ($job) use ($order) {
            return $job->orderId === $order->id && $job->reminderType === 'order_confirmed' && $job->phone === '9876543210';
        });

        // Ready: status change dispatches once with the signed ready-slip PDF; repeating does not resend.
        $order->status = 'ready_for_delivery';
        $order->save();
        Bus::assertDispatched(SendWhatsAppMessage::class, function ($job) {
            return $job->reminderType === 'order_ready' && str_contains((string) $job->documentUrl, 'signature=');
        });
        $order->status = 'completed';
        $order->save();
        $order->status = 'ready_for_delivery';
        $order->save();
        Bus::assertDispatchedTimes(SendWhatsAppMessage::class, 2);

        // Payment received (event toggle on by default).
        $this->makeInvoice($order);
        Bus::assertDispatchedTimes(SendWhatsAppMessage::class, 3);

        // Per-event toggle off: no payment message.
        CommunicationSettings::save($this->owner->id, ['whatsapp_auto_payment_received' => 'off']);
        $this->makeInvoice($order);
        Bus::assertDispatchedTimes(SendWhatsAppMessage::class, 3);

        // Another shop without auto-send: nothing.
        $this->makeOrder($this->otherOwner);
        Bus::assertDispatchedTimes(SendWhatsAppMessage::class, 3);
    }

    public function test_auto_send_failure_never_breaks_the_request(): void
    {
        config([
            'services.whatsapp.driver' => 'cloud',
            'services.whatsapp.token' => 'test-token',
            'services.whatsapp.phone_number_id' => '12345',
        ]);
        $this->graphStatus = 500;
        $this->enableAutoSend($this->owner);
        $customer = $this->makeCustomer($this->owner);
        $this->actAs($this->owner);

        $clothType = new ClothType();
        $clothType->forceFill(['title' => 'Shirt', 'gender' => 'Male', 'amount' => 400, 'parent_id' => $this->owner->id])->save();

        $this->postJson('/api/orders', [
            'order_id' => 501, 'customer_id' => $customer->id, 'order_date' => now()->toDateString(),
            'deadline_date' => now()->addDays(5)->toDateString(), 'quantity' => 1, 'febric' => 'Cotton',
            'febric_color' => 'White', 'cloth_type' => $clothType->id, 'measurements' => ['chest' => 40],
        ])->assertOk()->assertJsonPath('success', true);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'graph.facebook.com'));
        // The failed send released its slot so a later event can retry.
        $this->assertSame(0, OrderReminder::where('type', 'order_confirmed')->count());
    }

    // ---------------------------------------------------------------- Reminders

    public function test_reminders_send_once_per_order_type_and_channel(): void
    {
        $customer = $this->makeCustomer($this->owner);
        $dueSoon = $this->makeOrder($this->owner, ['deadline_date' => now()->addDay()->toDateString()], $customer);
        $farAway = $this->makeOrder($this->owner, ['deadline_date' => now()->addDays(20)->toDateString()], $customer);
        $overdue = $this->makeOrder($this->owner, ['deadline_date' => now()->subDays(2)->toDateString()], $customer);
        $delivered = $this->makeOrder($this->owner, ['deadline_date' => now()->subDays(2)->toDateString(), 'status' => 'delivered'], $customer);

        $trialAt = now()->addHours(5);
        $appointment = new Appointment();
        $appointment->forceFill([
            'customer_id' => $customer->id, 'order_id' => $dueSoon->id, 'appointment_date' => $trialAt->toDateString(),
            'appointment_time' => $trialAt->format('H:i'), 'type' => 'trial', 'status' => 'scheduled', 'parent_id' => $this->owner->id,
        ])->save();

        // Make sure the delivery window covers "tomorrow 10:00" whatever time the test runs.
        CommunicationSettings::save($this->owner->id, ['delivery_reminder_hours' => 48]);

        $this->artisan('reminders:send')->assertExitCode(0);

        $this->assertTrue(OrderReminder::alreadySent($dueSoon->id, 'delivery', 'push'));
        $this->assertFalse(OrderReminder::alreadySent($farAway->id, 'delivery', 'push'));
        $this->assertTrue(OrderReminder::alreadySent($dueSoon->id, 'trial', 'push', $appointment->id));
        $this->assertTrue(OrderReminder::alreadySent($overdue->id, 'overdue', 'in_app'));
        $this->assertFalse(OrderReminder::alreadySent($delivered->id, 'overdue', 'in_app'));

        // Customer got in-app reminders; the owner got the overdue alert.
        $this->assertSame(2, Notification::where('user_id', $customer->id)->where('type', 'order_reminder')->count());
        $this->assertSame(1, Notification::where('user_id', $this->owner->id)->where('type', 'order_overdue')->count());

        $remindersBefore = OrderReminder::count();
        $notificationsBefore = Notification::count();

        // Second run sends nothing.
        $this->artisan('reminders:send')->assertExitCode(0);
        $this->assertSame($remindersBefore, OrderReminder::count());
        $this->assertSame($notificationsBefore, Notification::count());
    }

    public function test_reminders_respect_the_disabled_setting(): void
    {
        $this->makeOrder($this->owner, ['deadline_date' => now()->subDays(3)->toDateString()]);
        CommunicationSettings::save($this->owner->id, ['reminders_enabled' => 'off']);

        $this->artisan('reminders:send')->assertExitCode(0);

        $this->assertSame(0, OrderReminder::where('parent_id', $this->owner->id)->count());
        $this->assertSame(0, Notification::where('user_id', $this->owner->id)->count());
    }

    public function test_reminders_whatsapp_channel_uses_the_sender_when_configured(): void
    {
        config(['services.whatsapp.driver' => 'log']);
        $order = $this->makeOrder($this->owner, ['deadline_date' => now()->addDay()->toDateString()]);
        CommunicationSettings::save($this->owner->id, [
            'delivery_reminder_hours' => 48, 'reminder_channel_whatsapp' => 'on', 'reminder_channel_push' => 'off',
        ]);

        $this->artisan('reminders:send')->assertExitCode(0);

        $this->assertTrue(OrderReminder::alreadySent($order->id, 'delivery', 'whatsapp'));
        $this->assertFalse(OrderReminder::alreadySent($order->id, 'delivery', 'push'));
    }

    public function test_reminder_settings_api(): void
    {
        $this->actAs($this->owner);
        $this->getJson('/api/settings/reminders')->assertOk()
            ->assertJsonPath('data.reminders_enabled', true)
            ->assertJsonPath('data.trial_reminder_hours', 24)
            ->assertJsonPath('data.whatsapp_auto_send', false);

        $this->postJson('/api/settings/reminders', [
            'reminders_enabled' => false, 'trial_reminder_hours' => 6, 'whatsapp_auto_send' => 'on',
        ])->assertOk()
            ->assertJsonPath('data.reminders_enabled', false)
            ->assertJsonPath('data.trial_reminder_hours', 6)
            ->assertJsonPath('data.whatsapp_auto_send', true);

        $this->postJson('/api/settings/reminders', ['trial_reminder_hours' => 0])->assertStatus(422);

        // Other shop is unaffected; plain staff are refused.
        $this->actAs($this->otherOwner);
        $this->getJson('/api/settings/reminders')->assertJsonPath('data.reminders_enabled', true);
        $this->actAs($this->makeStaff($this->owner, ['manage order']));
        $this->getJson('/api/settings/reminders')->assertForbidden();
    }

    // ---------------------------------------------------------------- Web leftovers

    public function test_send_alert_reaches_the_order_customers_inbox(): void
    {
        $customer = $this->makeCustomer($this->owner);
        $order = $this->makeOrder($this->owner, [], $customer);
        $foreign = $this->makeOrder($this->otherOwner);

        $this->actingAs($this->owner)
            ->post(route('communication.sendAlert'), ['order_id' => $order->id, 'channel' => 'whatsapp', 'message' => 'Your trial is tomorrow'])
            ->assertRedirect()->assertSessionHas('success');

        $notification = Notification::where('user_id', $customer->id)->first();
        $this->assertNotNull($notification);
        $this->assertSame('Your trial is tomorrow', $notification->message);
        $this->assertSame($this->owner->id, (int) $notification->parent_id);
        $this->assertTrue(Notification::inboxOf($customer, $this->owner->id)->where('id', $notification->id)->exists());

        // Another shop's order is not reachable.
        $this->actingAs($this->owner)
            ->post(route('communication.sendAlert'), ['order_id' => $foreign->id, 'channel' => 'sms', 'message' => 'x'])
            ->assertSessionHas('error');
        $this->assertSame(0, Notification::where('user_id', $foreign->customer_id)->count());
    }

    public function test_web_pages_require_permissions(): void
    {
        $plain = $this->makeStaff($this->owner, ['manage customer']);
        foreach (['production.kanban', 'production.index', 'inventory.index', 'roles.index', 'communication.index', 'staff.index'] as $route) {
            $this->actingAs($plain)->get(route($route))->assertRedirect();
        }

        $this->actingAs($this->owner)->get(route('roles.index'))->assertOk();
        $this->actingAs($this->owner)->get(route('inventory.index'))->assertOk();

        $orderManager = $this->makeStaff($this->owner, ['manage order']);
        $this->actingAs($orderManager)->get(route('production.index'))->assertOk();
    }

    public function test_owner_notification_permissions_migration_is_idempotent(): void
    {
        $role = Role::firstOrCreate(['name' => 'owner', 'guard_name' => 'web']);
        $migration = require database_path('migrations/2026_12_20_100002_grant_owner_notification_permissions.php');
        $migration->up();
        $migration->up();

        $role = $role->fresh();
        $this->assertTrue($role->hasPermissionTo('create notification'));
        $this->assertTrue($role->hasPermissionTo('delete notification'));
        $this->assertSame(1, Permission::where('name', 'create notification')->count());
    }
}
