<?php

namespace Tests\Feature;

use App\Models\ClothType;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Order;
use App\Models\ProductionAssignment;
use App\Models\ProductionStage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Regression tests for the broken REST API endpoints the Flutter app relies on.
 */
class ApiFunctionalityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->owner = $this->makeUser(['type' => 'owner']);
        $this->owner->forceFill(['parent_id' => $this->owner->id])->save();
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

    private function makeClothType(User $shop, float $amount = 1000): ClothType
    {
        $clothType = new ClothType();
        $clothType->forceFill(['title' => 'Kurta', 'gender' => 'Male', 'amount' => $amount, 'parent_id' => $shop->id])->save();
        return $clothType;
    }

    private function makeOrder(User $shop, User $customer, ClothType $clothType, array $attributes = []): Order
    {
        $order = new Order();
        $order->forceFill(array_merge([
            'order_id' => 1,
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'deadline_date' => now()->toDateString(),
            'quantity' => 2,
            'cloth_type' => $clothType->id,
            'status' => 'pending',
            'parent_id' => $shop->id,
        ], $attributes))->save();
        return $order;
    }

    public function test_owner_dashboard_loads_with_real_order_amounts(): void
    {
        $customer = $this->makeUser(['type' => 'customer', 'parent_id' => $this->owner->id]);
        $this->makeOrder($this->owner, $customer, $this->makeClothType($this->owner, 750));

        Sanctum::actingAs($this->owner);
        $response = $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('success', true);

        $this->assertSame('1 scheduled today', $response->json('data.stats.active_fittings.subtext'));
        $this->assertEquals(1500, $response->json('data.recent_orders.0.amount_value'));
    }

    public function test_order_index_and_show_expose_amount_and_normalised_fields(): void
    {
        $customer = $this->makeUser(['type' => 'customer', 'parent_id' => $this->owner->id, 'phone_number' => '999']);
        $order = $this->makeOrder($this->owner, $customer, $this->makeClothType($this->owner, 500));

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/orders')->assertOk()
            ->assertJsonPath('data.0.total_amount', 1000)
            ->assertJsonPath('data.0.customer_phone', '999')
            ->assertJsonPath('data.0.cloth_type_name', 'Kurta')
            ->assertJsonPath('data.0.delivery_date', now()->toDateString());
        $this->getJson('/api/orders/' . $order->id)->assertOk()
            ->assertJsonPath('data.total_amount', 1000)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.status_label', 'Pending');
    }

    public function test_order_store_starts_on_first_production_stage(): void
    {
        $customer = $this->makeUser(['type' => 'customer', 'parent_id' => $this->owner->id]);
        $clothType = $this->makeClothType($this->owner);
        $stage = new ProductionStage();
        $stage->forceFill(['name' => 'New', 'slug' => 'new', 'order_index' => 1, 'color_code' => '#000', 'parent_id' => $this->owner->id])->save();

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/orders', [
            'order_id' => 'ORD-7', 'customer_id' => $customer->id, 'order_date' => now()->toDateString(),
            'deadline_date' => now()->addWeek()->toDateString(), 'quantity' => 1, 'febric' => 'Cotton',
            'febric_color' => 'Blue', 'cloth_type' => $clothType->id, 'measurements' => ['chest' => 40],
        ])->assertOk();

        $order = Order::withoutGlobalScopes()->latest('id')->first();
        $this->assertSame($stage->id, (int) $order->production_stage_id);
        $this->assertSame(1, (int) $order->order_id);
    }

    public function test_pos_store_creates_invoice_items_and_payment_with_amounts(): void
    {
        $clothType = $this->makeClothType($this->owner, 2000);
        $existing = new Invoice();
        $existing->forceFill(['invoice_id' => 41, 'customer_id' => 0, 'status' => 'paid', 'parent_id' => $this->owner->id])->save();

        Sanctum::actingAs($this->owner);
        $response = $this->postJson('/api/pos/store', [
            'customer_id' => 1, // walk-in from the app
            'items' => [
                ['title' => 'Kurta', 'cloth_type_id' => $clothType->id, 'quantity' => 2, 'amount' => 2000],
                ['title' => 'Silk', 'cloth_type_id' => 99, 'quantity' => 1, 'amount' => 500],
            ],
            'discount' => 500,
            'advance_payment' => 9999, // more than the total: capped
            'payment_method' => 'UPI',
        ])->assertOk()->assertJsonPath('success', true);

        $invoice = Invoice::withoutGlobalScopes()->find($response->json('invoice_id'));
        $this->assertSame(42, (int) $invoice->invoice_id);
        $this->assertSame(0, (int) $invoice->customer_id);
        $this->assertSame('paid', $invoice->status);
        $this->assertEquals(4000, $invoice->getInvoiceTotalAmount());

        $items = InvoiceItem::where('invoice_id', $invoice->id)->orderBy('id')->get();
        $this->assertEquals(2000, $items[0]->amount);
        $this->assertSame($clothType->id, (int) $items[0]->cloth_type_id);
        $this->assertSame(0, (int) $items[1]->cloth_type_id); // not this shop's cloth type
        $this->assertEquals(-500, $items[2]->amount);

        $payment = InvoicePayment::where('invoice_id', $invoice->id)->first();
        $this->assertEquals(4000, $payment->amount);
        $this->assertSame($this->owner->id, (int) $payment->parent_id);

        $this->getJson('/api/pos/history')->assertOk()
            ->assertJsonPath('history.0.total_amount', 4000)
            ->assertJsonPath('history.0.paid_amount', 4000);
    }

    public function test_invoice_payment_marks_invoice_paid(): void
    {
        $customer = $this->makeUser(['type' => 'customer', 'parent_id' => $this->owner->id]);
        $invoice = new Invoice();
        $invoice->forceFill(['invoice_id' => 1, 'customer_id' => $customer->id, 'status' => 'unpaid', 'parent_id' => $this->owner->id])->save();
        $item = new InvoiceItem();
        $item->forceFill(['invoice_id' => $invoice->id, 'cloth_type_id' => 0, 'quantity' => 1, 'amount' => 800, 'parent_id' => $this->owner->id])->save();

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/invoices/{$invoice->id}/payments", [
            'payment_date' => now()->toDateString(), 'amount' => 300, 'payment_type' => 'cash',
        ])->assertOk()->assertJsonPath('status', 'partial_paid');
        $this->postJson("/api/invoices/{$invoice->id}/payments", [
            'payment_date' => now()->toDateString(), 'amount' => 500, 'payment_type' => 'cash',
        ])->assertOk()->assertJsonPath('status', 'paid');

        $this->assertSame('paid', Invoice::withoutGlobalScopes()->find($invoice->id)->status);
        $this->getJson("/api/invoices/{$invoice->id}")->assertOk()->assertJsonPath('data.summary.due_value', 0);
    }

    public function test_invoice_store_links_orders_without_marking_them_delivered(): void
    {
        $customer = $this->makeUser(['type' => 'customer', 'parent_id' => $this->owner->id]);
        $clothType = $this->makeClothType($this->owner, 300);
        $order = $this->makeOrder($this->owner, $customer, $clothType, ['notes' => 'Slim fit']);
        $other = $this->makeOrder($this->owner, $customer, $clothType, ['order_id' => 2]);

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/invoices', [
            'invoice_id' => 5, 'customer_id' => $customer->id, 'invoice_date' => now()->toDateString(),
            'due_date' => now()->toDateString(), 'order_ids' => [$order->id],
        ])->assertOk();

        $order->refresh();
        $this->assertSame('pending', $order->status);
        $this->assertNotNull($order->invoice);
        $this->assertNull($other->fresh()->invoice);
        $this->assertSame('Slim fit', InvoiceItem::where('invoice_id', $order->invoice)->value('note'));
    }

    public function test_branch_switch_route_reaches_switch_branch(): void
    {
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/branches')->assertOk()->assertJsonCount(0, 'branches');

        $branchId = $this->postJson('/api/branches', ['name' => 'Main'])->assertOk()->json('branch.id');
        $this->postJson('/api/branches/switch', ['branch_id' => $branchId])
            ->assertOk()->assertJsonPath('active_branch.id', $branchId);
        $this->getJson('/api/branches')->assertOk()
            ->assertJsonCount(1, 'branches')
            ->assertJsonPath('branches.0.is_current', true)
            ->assertJsonPath('branches.0.manager_name', '');
    }

    public function test_production_assign_creates_assignment_for_shop_order_and_worker(): void
    {
        $customer = $this->makeUser(['type' => 'customer', 'parent_id' => $this->owner->id]);
        $worker = $this->makeUser(['type' => 'employee', 'parent_id' => $this->owner->id]);
        $order = $this->makeOrder($this->owner, $customer, $this->makeClothType($this->owner));

        $otherShop = $this->makeUser();
        $otherShop->forceFill(['parent_id' => $otherShop->id])->save();
        $outsider = $this->makeUser(['type' => 'employee', 'parent_id' => $otherShop->id]);

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/production/assign', ['order_id' => $order->id, 'staff_id' => $worker->id])
            ->assertOk()->assertJsonPath('success', true)->assertJsonPath('data.worker_id', $worker->id);
        $this->postJson('/api/production/assign', ['order_id' => $order->id, 'worker_id' => $worker->id, 'piece_rate_pay' => 150])
            ->assertOk()->assertJsonPath('data.piece_rate_pay', 150);
        $this->postJson('/api/production/assign', ['order_id' => $order->id, 'staff_id' => $outsider->id])->assertStatus(422);
        $this->postJson('/api/production/assign', ['order_id' => 999999, 'staff_id' => $worker->id])->assertStatus(404);

        $this->assertSame(2, ProductionAssignment::withoutGlobalScopes()->where('order_id', $order->id)->count());
    }

    public function test_cloth_type_show_is_scoped_to_the_shop(): void
    {
        $clothType = $this->makeClothType($this->owner, 450);
        $otherShop = $this->makeUser();
        $otherShop->forceFill(['parent_id' => $otherShop->id])->save();
        $foreign = $this->makeClothType($otherShop);

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/cloth-types/' . $clothType->id)->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.title', 'Kurta')
            ->assertJsonPath('data.amount', 450);
        $this->getJson('/api/cloth-types/' . $foreign->id)->assertStatus(404);
    }

    public function test_account_delete_anonymises_customer_and_revokes_tokens(): void
    {
        $customer = $this->makeUser(['type' => 'customer', 'parent_id' => $this->owner->id, 'phone_number' => '12345']);
        $token = $customer->createToken('app')->plainTextToken;

        $this->withToken($token)->postJson('/api/account/delete', ['password' => 'wrong'])->assertStatus(422);
        $this->withToken($token)->postJson('/api/account/delete', ['password' => 'correct-password'])
            ->assertOk()->assertJsonPath('success', true);

        $customer->refresh();
        $this->assertSame('Deleted user', $customer->name);
        $this->assertSame('deleted+' . $customer->id . '@darzidesk.invalid', $customer->email);
        $this->assertSame(0, (int) $customer->is_active);
        $this->assertNull($customer->phone_number);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $customer->id)->count());
    }

    public function test_owner_account_delete_deactivates_staff(): void
    {
        $staff = $this->makeUser(['type' => 'employee', 'parent_id' => $this->owner->id]);

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/account/delete', ['password' => 'correct-password'])->assertOk();

        $this->assertSame(0, (int) $staff->fresh()->is_active);
        $this->assertSame(0, (int) $this->owner->fresh()->is_active);
    }

    public function test_customer_portal_dashboard_booking_and_custom_order(): void
    {
        $customer = $this->makeUser(['type' => 'customer', 'parent_id' => $this->owner->id]);
        $this->makeOrder($this->owner, $customer, $this->makeClothType($this->owner), ['status' => 'delivered']);

        Sanctum::actingAs($customer);
        $this->getJson('/api/customer/dashboard')->assertOk()->assertJsonPath('data.active_orders_count', 0);

        $this->postJson('/api/customer/appointments', [
            'shop_id' => $this->owner->id, 'appointment_date' => now()->addDay()->toDateString(),
            'time_slot' => '11:30 AM', 'service_type' => 'Consultation & Fitting',
        ])->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.type', 'consultation');
        $this->getJson('/api/customer/appointments')->assertOk()
            ->assertJsonPath('data.0.time_slot', '11:30 AM')
            ->assertJsonPath('data.0.tailor.id', $this->owner->id);

        $this->postJson('/api/customer/orders/request', [
            'shop_id' => $this->owner->id, 'cloth_title' => 'Sherwani', 'deadline_date' => now()->addMonth()->toDateString(),
        ])->assertOk();
        $order = Order::withoutGlobalScopes()->latest('id')->first();
        $this->assertSame('pending', $order->status);
        $this->assertSame(2, (int) $order->order_id);

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/appointments')->assertOk()->assertJsonPath('appointments.0.customer_id', $customer->id)
            ->assertJsonPath('appointments.0.customer_name', 'Test User');
    }

    public function test_support_tickets_round_trip_and_stay_in_the_shop(): void
    {
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/support-tickets')->assertOk()->assertJsonCount(0, 'tickets');
        $id = $this->postJson('/api/support-tickets', ['subject' => 'Printer', 'priority' => 'low', 'description' => 'Help'])
            ->assertOk()->json('ticket.id');
        $this->postJson("/api/support-tickets/{$id}/reply", ['description' => 'More info'])->assertOk();
        $this->getJson("/api/support-tickets/{$id}")->assertOk()->assertJsonCount(1, 'replies');

        $otherShop = $this->makeUser();
        $otherShop->forceFill(['parent_id' => $otherShop->id])->save();
        Sanctum::actingAs($otherShop);
        $this->getJson("/api/support-tickets/{$id}")->assertStatus(404);
        $this->postJson("/api/support-tickets/{$id}/reply", ['description' => 'x'])->assertStatus(404);
    }

    public function test_reports_and_analytics_load(): void
    {
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/financials/analytics')->assertOk()->assertJsonPath('success', true);
        $this->getJson('/api/user-management/roles')->assertOk()->assertJsonPath('success', true);
    }

    public function test_profit_and_loss_export_is_a_real_pdf(): void
    {
        Sanctum::actingAs($this->owner);
        $response = $this->get('/api/reports/export-pdf?year=' . now()->year);

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }
}
