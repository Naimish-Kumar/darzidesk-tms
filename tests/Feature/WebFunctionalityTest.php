<?php

namespace Tests\Feature;

use App\Models\ClothType;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Order;
use App\Models\ProductionStage;
use App\Models\RegisterReconciliation;
use App\Models\User;
use Database\Seeders\DefaultDataUsersTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Regression tests for broken web (non-API) functionality.
 */
class WebFunctionalityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DefaultDataUsersTableSeeder::class);
        $this->owner = User::where('email', 'owner@gmail.com')->firstOrFail();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    }

    private function makeUser(array $attributes = []): User
    {
        $user = new User();
        $user->forceFill(array_merge([
            'name' => 'Test User',
            'email' => uniqid('user') . '@example.com',
            'password' => Hash::make('password'),
            'type' => 'customer',
            'lang' => 'en',
            'parent_id' => $this->owner->id,
            'is_active' => 1,
            'email_verified_at' => now(),
        ], $attributes))->save();
        return $user;
    }

    private function makeOwner(): User
    {
        $owner = $this->makeUser(['type' => 'owner', 'parent_id' => 1]);
        $owner->assignRole('owner');
        return $owner;
    }

    private function makeOrder(User $shop, User $customer, array $attributes = []): Order
    {
        $order = new Order();
        $order->forceFill(array_merge([
            'order_id' => rand(1000, 9999),
            'customer_id' => $customer->id,
            'order_date' => now()->format('Y-m-d'),
            'deadline_date' => now()->addWeek()->format('Y-m-d'),
            'quantity' => 1,
            'febric' => 'Cotton',
            'febric_color' => 'White',
            'gender' => 'male',
            'responsible' => $shop->id,
            'cloth_type' => 0,
            'status' => 'pending',
            'parent_id' => $shop->id,
        ], $attributes))->save();
        return $order;
    }

    private function makeClothType(User $shop): ClothType
    {
        $clothType = new ClothType();
        $clothType->forceFill([
            'title' => 'Shirt', 'gender' => 'male', 'amount' => 500, 'taxes' => null, 'parent_id' => $shop->id,
        ])->save();
        return $clothType;
    }

    public function test_order_store_keeps_measurements(): void
    {
        $customer = $this->makeUser();
        $clothType = $this->makeClothType($this->owner);

        $this->actingAs($this->owner)->post('/order', [
            'order_id' => 501,
            'customer_id' => $customer->id,
            'order_date' => now()->format('Y-m-d'),
            'deadline_date' => now()->addWeek()->format('Y-m-d'),
            'quantity' => 1,
            'febric' => 'Linen',
            'febric_color' => 'Blue',
            'gender' => 'male',
            'responsible' => $this->owner->id,
            'cloth_type' => $clothType->id,
            'status' => 'delivered', // not allowed on create
            'type' => ['Chest', 'Waist'],
            'measurement' => ['40', '32'],
            'unit' => ['Inches', 'Inches'],
        ])->assertRedirect(route('order.index'));

        $order = Order::withoutGlobalScopes()->where('order_id', 501)->firstOrFail();
        $this->assertSame([
            ['type' => 'Chest', 'measurement' => '40', 'unit' => 'Inches'],
            ['type' => 'Waist', 'measurement' => '32', 'unit' => 'Inches'],
        ], $order->measurement);
        $this->assertSame('pending', $order->status);
    }

    public function test_invoice_store_only_links_selected_orders_and_does_not_mark_them_delivered(): void
    {
        $customer = $this->makeUser();
        $otherCustomer = $this->makeUser();
        $clothType = $this->makeClothType($this->owner);

        $selected = $this->makeOrder($this->owner, $customer, ['cloth_type' => $clothType->id, 'status' => 'in_progress']);
        $notSelected = $this->makeOrder($this->owner, $customer, ['cloth_type' => $clothType->id]);
        $unrelated = $this->makeOrder($this->owner, $otherCustomer, ['cloth_type' => $clothType->id]);

        $this->actingAs($this->owner)->post('/invoice', [
            'invoice_id' => 77,
            'customer_id' => $customer->id,
            'invoice_date' => now()->format('Y-m-d'),
            'due_date' => now()->addWeek()->format('Y-m-d'),
            'order_selection' => 1,
            'order_ids' => [$selected->id],
        ])->assertRedirect();

        $invoice = Invoice::withoutGlobalScopes()->where('invoice_id', 77)->firstOrFail();
        $this->assertSame(1, $invoice->items()->count());

        $selected->refresh();
        $this->assertEquals($invoice->id, $selected->invoice);
        $this->assertSame('in_progress', $selected->status);

        $this->assertEmpty($notSelected->fresh()->invoice);
        $this->assertSame('pending', $notSelected->fresh()->status);
        $this->assertEmpty($unrelated->fresh()->invoice);
        $this->assertSame('pending', $unrelated->fresh()->status);
    }

    public function test_reconciliation_is_scoped_per_shop(): void
    {
        $otherShop = $this->makeOwner();
        $date = now()->format('Y-m-d');

        foreach ([[$this->owner, 300], [$otherShop, 9000]] as [$shop, $amount]) {
            $customer = $this->makeUser(['parent_id' => $shop->id]);
            $invoice = new Invoice();
            $invoice->forceFill([
                'invoice_id' => 1, 'customer_id' => $customer->id, 'invoice_date' => $date,
                'due_date' => $date, 'status' => 'paid', 'parent_id' => $shop->id,
            ])->save();
            $payment = new InvoicePayment();
            $payment->forceFill([
                'invoice_id' => $invoice->id, 'transaction_id' => uniqid(), 'payment_type' => 'cash',
                'amount' => $amount, 'payment_date' => $date, 'payment_status' => 'Success',
                'parent_id' => $shop->id,
            ])->save();
        }

        $response = $this->actingAs($this->owner)->get('/reconciliation?date=' . $date);
        $response->assertOk();
        $this->assertEquals(300, $response->viewData('cashSales'));
        $this->assertEquals(300, $response->viewData('netSales'));

        $this->actingAs($this->owner)->post('/reconciliation/store', [
            'reconciliation_date' => $date, 'actual_cash' => 300,
            // Client-sent totals are ignored and recomputed server-side.
            'expected_cash' => 1, 'net_sales' => 1,
        ])->assertRedirect();
        $this->actingAs($otherShop)->post('/reconciliation/store', [
            'reconciliation_date' => $date, 'actual_cash' => 8000,
        ])->assertRedirect();

        $this->assertSame(2, RegisterReconciliation::count());
        $mine = RegisterReconciliation::where('parent_id', $this->owner->id)->firstOrFail();
        $theirs = RegisterReconciliation::where('parent_id', $otherShop->id)->firstOrFail();
        $this->assertEquals(300, (float) $mine->expected_cash);
        $this->assertSame('balanced', $mine->status);
        $this->assertEquals(9000, (float) $theirs->expected_cash);
        $this->assertSame('flagged', $theirs->status);
    }

    public function test_production_stage_moves_never_mark_orders_delivered(): void
    {
        $customer = $this->makeUser();
        $order = $this->makeOrder($this->owner, $customer, ['status' => 'in_progress']);
        $stage = new ProductionStage();
        $stage->forceFill([
            'name' => 'Ready', 'slug' => 'ready-for-delivery', 'order_index' => 5, 'parent_id' => $this->owner->id,
        ])->save();

        $this->actingAs($this->owner)->postJson('/production/stage-update', [
            'order_id' => $order->id, 'stage_id' => $stage->id,
        ])->assertOk();
        $this->assertSame('ready_for_delivery', $order->fresh()->status);
        $this->assertEquals($stage->id, $order->fresh()->production_stage_id);

        $this->actingAs($this->owner)->postJson('/production/update-stage', [
            'order_id' => $order->id, 'stage_id' => $stage->id,
        ])->assertOk();
        $this->assertSame('ready_for_delivery', $order->fresh()->status);
    }

    public function test_order_status_update_rejects_unknown_status(): void
    {
        $customer = $this->makeUser();
        $order = $this->makeOrder($this->owner, $customer);

        $this->actingAs($this->owner)->postJson('/order-status-update', [
            'orderId' => $order->id, 'status' => 'cutting',
        ])->assertStatus(422);
        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_dashboard_pages_render_with_real_data(): void
    {
        $customer = $this->makeUser();
        $clothType = $this->makeClothType($this->owner);
        $order = $this->makeOrder($this->owner, $customer, ['cloth_type' => $clothType->id]);

        $this->actingAs($this->owner);
        $this->get('/production-pipeline')->assertOk();
        $this->get('/financials')->assertOk();
        $this->get('/checkout')->assertOk()->assertDontSee('Alexander Hamilton');
        $this->get('/customer-directory/' . $customer->id)->assertOk()->assertSee($customer->name);

        $executive = $this->get('/executive-overview')->assertOk();
        $this->assertEquals(0, $executive->viewData('totalRevenue'));
        $this->assertEquals(0.0, $executive->viewData('profitMargin'));

        // Another shop's customer profile is not reachable.
        $otherShop = $this->makeOwner();
        $foreignCustomer = $this->makeUser(['parent_id' => $otherShop->id]);
        $this->get('/customer-directory/' . $foreignCustomer->id)->assertNotFound();
    }

    public function test_checkout_records_a_real_payment(): void
    {
        $customer = $this->makeUser();
        $invoice = new Invoice();
        $invoice->forceFill([
            'invoice_id' => 9, 'customer_id' => $customer->id, 'invoice_date' => now()->format('Y-m-d'),
            'due_date' => now()->format('Y-m-d'), 'status' => 'unpaid', 'parent_id' => $this->owner->id,
        ])->save();
        $item = new \App\Models\InvoiceItem();
        $item->forceFill([
            'invoice_id' => $invoice->id, 'cloth_type_id' => 0, 'quantity' => 2, 'amount' => 250, 'parent_id' => $this->owner->id,
        ])->save();

        $this->actingAs($this->owner)->post('/checkout/process', [
            'invoice_id' => $invoice->id, 'payment_method' => 'cash', 'amount_received' => 600,
        ])->assertRedirect();

        $payment = InvoicePayment::where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertEquals(500, (float) $payment->amount);
        $this->assertSame('cash', $payment->payment_type);
        $this->assertEquals($this->owner->id, $payment->parent_id);
        $this->assertSame('paid', $invoice->fresh()->status);
    }
}
