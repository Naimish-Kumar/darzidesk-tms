<?php

namespace Tests\Feature;

use App\Models\ClothType;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Order;
use App\Models\Tax;
use App\Models\User;
use App\Services\DocumentNumber;
use App\Support\IndexInspector;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Pagination, search, N+1, document numbering, numeric money values and envelope aliases.
 */
class PerformanceQualityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        DocumentNumber::flushAllocations();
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

    private function makeCustomer(string $name = 'Customer', string $phone = '9000000000'): User
    {
        return $this->makeUser(['type' => 'customer', 'parent_id' => $this->owner->id, 'name' => $name, 'phone_number' => $phone]);
    }

    private function makeClothType(float $amount = 1000, ?string $taxes = null): ClothType
    {
        $clothType = new ClothType();
        $clothType->forceFill(['title' => 'Kurta', 'gender' => 'Male', 'amount' => $amount, 'taxes' => $taxes, 'parent_id' => $this->owner->id])->save();

        return $clothType;
    }

    private function makeOrder(User $customer, ClothType $clothType, int $number, array $attributes = []): Order
    {
        $order = new Order();
        $order->forceFill(array_merge([
            'order_id' => $number,
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'deadline_date' => now()->toDateString(),
            'quantity' => 1,
            'cloth_type' => $clothType->id,
            'status' => 'pending',
            'parent_id' => $this->owner->id,
        ], $attributes))->save();

        return $order;
    }

    /** An invoice with two taxed items and a payment, linked to a new order. */
    private function makeBilledOrder(int $number, Tax $tax, ClothType $clothType): Order
    {
        $customer = $this->makeCustomer('Billed ' . $number, '98' . str_pad((string) $number, 8, '0', STR_PAD_LEFT));
        $invoice = new Invoice();
        $invoice->forceFill(['invoice_id' => $number, 'customer_id' => $customer->id, 'status' => 'partial_paid', 'parent_id' => $this->owner->id])->save();
        foreach ([$clothType->id, 0] as $clothTypeId) {
            $item = new InvoiceItem();
            $item->forceFill(['invoice_id' => $invoice->id, 'cloth_type_id' => $clothTypeId, 'quantity' => 1, 'amount' => 100, 'tax' => (string) $tax->id, 'parent_id' => $this->owner->id])->save();
        }
        $payment = new InvoicePayment();
        $payment->forceFill(['invoice_id' => $invoice->id, 'transaction_id' => uniqid(), 'payment_type' => 'cash', 'amount' => 50, 'payment_date' => now()->toDateString(), 'payment_status' => 'Success', 'parent_id' => $this->owner->id])->save();

        return $this->makeOrder($customer, $clothType, $number, ['invoice' => $invoice->id]);
    }

    private function makeTax(): Tax
    {
        $tax = new Tax();
        $tax->forceFill(['tax' => 'GST', 'rate' => 10, 'parent_id' => $this->owner->id])->save();

        return $tax;
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    // ---------------------------------------------------------------- pagination & search

    public function test_orders_paginate_only_when_page_is_given(): void
    {
        $customer = $this->makeCustomer();
        $clothType = $this->makeClothType();
        foreach (range(1, 5) as $n) {
            $this->makeOrder($customer, $clothType, $n);
        }
        Sanctum::actingAs($this->owner);

        $all = $this->getJson('/api/orders')->assertOk()->assertJsonPath('success', true);
        $this->assertCount(5, $all->json('data'));
        $this->assertArrayNotHasKey('meta', $all->json());

        $page = $this->getJson('/api/orders?page=2&per_page=2')->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 5);
        $this->assertCount(2, $page->json('data'));
        $this->assertSame([3, 2], array_column($page->json('data'), 'order_id'));

        $this->getJson('/api/orders?page=1&per_page=500')->assertJsonPath('meta.per_page', 100);
        $this->getJson('/api/orders?page=1')->assertJsonPath('meta.per_page', 20);
    }

    public function test_order_and_customer_search(): void
    {
        $asha = $this->makeCustomer('Asha Verma', '9811111111');
        $ravi = $this->makeCustomer('Ravi Kumar', '9822222222');
        $clothType = $this->makeClothType();
        $this->makeOrder($asha, $clothType, 7);
        $this->makeOrder($ravi, $clothType, 8);
        Sanctum::actingAs($this->owner);

        $this->assertSame([7], array_column($this->getJson('/api/orders?search=asha')->json('data'), 'order_id'));
        $this->assertSame([8], array_column($this->getJson('/api/orders?search=98222')->json('data'), 'order_id'));
        $this->assertSame([8], array_column($this->getJson('/api/orders?search=%238')->json('data'), 'order_id'));

        $byName = $this->getJson('/api/customers?search=ravi&page=1')->assertOk();
        $this->assertSame([$ravi->id], array_column($byName->json('data'), 'id'));
        $byName->assertJsonPath('meta.total', 1);
        $this->assertCount(2, $this->getJson('/api/customers')->json('data'));
    }

    public function test_other_list_endpoints_support_pagination_meta(): void
    {
        $customer = $this->makeCustomer();
        foreach (range(1, 3) as $n) {
            $expense = new Expense();
            $expense->forceFill(['title' => 'Rent ' . $n, 'expense_id' => $n, 'date' => now()->toDateString(), 'amount' => 100 * $n, 'parent_id' => $this->owner->id])->save();
            $invoice = new Invoice();
            $invoice->forceFill(['invoice_id' => $n, 'customer_id' => $customer->id, 'status' => 'unpaid', 'parent_id' => $this->owner->id])->save();
        }
        Sanctum::actingAs($this->owner);

        foreach (['/api/expenses', '/api/invoices', '/api/customers', '/api/measurements', '/api/materials', '/api/suppliers',
                  '/api/appointments', '/api/support-tickets', '/api/pos/history', '/api/notifications'] as $url) {
            $response = $this->getJson($url . '?page=1&per_page=2')->assertOk();
            $response->assertJsonPath('success', true);
            $this->assertSame(['current_page', 'last_page', 'per_page', 'total'], array_keys($response->json('meta')), $url);
            $this->assertArrayNotHasKey('meta', $this->getJson($url)->json(), $url);
        }

        $this->getJson('/api/expenses?page=2&per_page=2')->assertJsonPath('meta.total', 3)->assertJsonCount(1, 'data');
    }

    // ---------------------------------------------------------------- N+1

    public function test_order_and_invoice_lists_do_not_scale_queries_with_rows(): void
    {
        $tax = $this->makeTax();
        $clothType = $this->makeClothType(100, (string) $tax->id);
        $this->makeBilledOrder(1, $tax, $clothType);
        $this->makeBilledOrder(2, $tax, $clothType);
        Sanctum::actingAs($this->owner);
        // Warm the per-request caches (settings, tax rates) so only list queries are counted.
        $this->getJson('/api/orders')->assertOk();
        $this->getJson('/api/invoices')->assertOk();

        $ordersSmall = $this->countQueries(fn () => $this->getJson('/api/orders')->assertOk());
        $invoicesSmall = $this->countQueries(fn () => $this->getJson('/api/invoices')->assertOk());

        foreach (range(3, 12) as $n) {
            $this->makeBilledOrder($n, $tax, $clothType);
        }

        $ordersLarge = $this->countQueries(function () {
            $response = $this->getJson('/api/orders')->assertOk();
            $this->assertCount(12, $response->json('data'));
            // Line of the order on its invoice: 100 + 10% tax.
            $this->assertEquals(110, $response->json('data.0.amount_value'));
        });
        $invoicesLarge = $this->countQueries(function () {
            $response = $this->getJson('/api/invoices')->assertOk();
            $this->assertCount(12, $response->json('data'));
            $this->assertEquals(220, $response->json('data.0.total_amount_value'));
            $this->assertEquals(170, $response->json('data.0.due_amount_value'));
        });

        $this->assertSame($ordersSmall, $ordersLarge, 'orders index query count grows with rows');
        $this->assertSame($invoicesSmall, $invoicesLarge, 'invoices index query count grows with rows');
    }

    // ---------------------------------------------------------------- document numbers

    public function test_unique_indexes_exist_and_reject_duplicates(): void
    {
        $this->assertTrue(IndexInspector::hasIndex('orders', 'orders_parent_id_order_id_unique'));
        $this->assertTrue(IndexInspector::hasIndex('invoices', 'invoices_parent_id_invoice_id_unique'));
        $this->assertTrue(IndexInspector::isCovered('orders', ['parent_id']));
        $this->assertTrue(IndexInspector::isCovered('invoice_items', ['invoice_id']));

        $customer = $this->makeCustomer();
        $clothType = $this->makeClothType();
        $this->makeOrder($customer, $clothType, 5);

        $this->expectException(QueryException::class);
        $this->makeOrder($customer, $clothType, 5);
    }

    public function test_document_number_allocates_unique_sequential_numbers(): void
    {
        $customer = $this->makeCustomer();
        $clothType = $this->makeClothType();
        $numbers = [];
        foreach (range(1, 5) as $i) {
            $order = DocumentNumber::createOrder($this->owner->id, function (int $number) use ($customer, $clothType) {
                return $this->makeOrder($customer, $clothType, $number);
            }, 1); // preferred number 1 is only free the first time
            $numbers[] = (int) $order->order_id;
        }
        $this->assertSame([1, 2, 3, 4, 5], $numbers);

        // Another shop has its own sequence.
        $otherShop = $this->makeUser(['type' => 'owner']);
        $this->assertSame(1, DocumentNumber::next(DocumentNumber::ORDER, $otherShop->id));
        $this->assertSame(1001, DocumentNumber::next(DocumentNumber::INVOICE, $otherShop->id, 1001));

        // A unique violation inside the callback is retried once with a fresh number.
        $calls = 0;
        $order = DocumentNumber::createOrder($this->owner->id, function (int $number) use (&$calls, $customer, $clothType) {
            $calls++;
            if ($calls === 1) {
                $this->makeOrder($customer, $clothType, $number); // somebody else took it
                return $this->makeOrder($customer, $clothType, $number);
            }
            return $this->makeOrder($customer, $clothType, $number);
        });
        $this->assertSame(2, $calls);
        $this->assertSame(6, (int) $order->order_id); // the first attempt was rolled back
    }

    public function test_api_creators_allocate_through_document_number(): void
    {
        $customer = $this->makeCustomer();
        $clothType = $this->makeClothType(300);
        $existing = $this->makeOrder($customer, $clothType, 1);
        Sanctum::actingAs($this->owner);

        // Duplicate number from the app: the next free number is used instead of failing.
        $this->postJson('/api/orders', [
            'order_id' => 1, 'customer_id' => $customer->id, 'order_date' => now()->toDateString(),
            'deadline_date' => now()->toDateString(), 'quantity' => 1, 'febric' => 'Cotton', 'febric_color' => 'Blue',
            'cloth_type' => $clothType->id, 'measurements' => ['chest' => 40],
        ])->assertOk()->assertJsonPath('data.order_id', 2);

        // Changing an order to a number another order has is refused.
        $this->putJson("/api/orders/{$existing->id}", [
            'order_id' => 2, 'customer_id' => $customer->id, 'order_date' => now()->toDateString(),
            'deadline_date' => now()->toDateString(), 'quantity' => 1, 'febric' => 'Cotton',
            'cloth_type' => $clothType->id, 'measurements' => ['chest' => 40],
        ])->assertStatus(422);

        $this->postJson('/api/invoices', [
            'invoice_id' => 'INV-x', 'customer_id' => $customer->id, 'invoice_date' => now()->toDateString(),
            'due_date' => now()->toDateString(), 'order_ids' => [$existing->id],
        ])->assertOk()->assertJsonPath('data.invoice_id', 1);

        $pos = $this->postJson('/api/pos/store', [
            'items' => [['title' => 'Kurta', 'cloth_type_id' => $clothType->id, 'quantity' => 1, 'amount' => 300]],
        ])->assertOk();
        $this->assertSame(2, (int) $pos->json('transaction.invoice_id'));

        $this->assertSame([
            [DocumentNumber::ORDER, $this->owner->id, 2],
            [DocumentNumber::INVOICE, $this->owner->id, 1],
            [DocumentNumber::INVOICE, $this->owner->id, 2],
        ], DocumentNumber::allocations());
    }

    public function test_customer_portal_order_request_uses_document_number(): void
    {
        $customer = $this->makeCustomer();
        $clothType = $this->makeClothType();
        $this->makeOrder($customer, $clothType, 9);
        Sanctum::actingAs($customer);

        $this->postJson('/api/customer/orders/request', [
            'shop_id' => $this->owner->id, 'cloth_title' => 'Sherwani', 'deadline_date' => now()->addWeek()->toDateString(),
        ])->assertOk()->assertJsonPath('data.order.order_id', 10);
        $this->assertSame([[DocumentNumber::ORDER, $this->owner->id, 10]], DocumentNumber::allocations());
    }

    // ---------------------------------------------------------------- money values & envelopes

    public function test_money_strings_have_numeric_siblings(): void
    {
        $tax = $this->makeTax();
        $clothType = $this->makeClothType(100, (string) $tax->id);
        $order = $this->makeBilledOrder(1, $tax, $clothType);
        $expense = new Expense();
        $expense->forceFill(['title' => 'Thread', 'expense_id' => 1, 'date' => now()->toDateString(), 'amount' => 1234.5, 'parent_id' => $this->owner->id])->save();
        Sanctum::actingAs($this->owner);

        $orders = $this->getJson('/api/orders')->assertOk()->assertJsonPath('currency_symbol', '₹');
        $this->assertSame('₹110.00', $orders->json('data.0.amount'));
        $this->assertEquals(110, $orders->json('data.0.amount_value'));

        $show = $this->getJson("/api/orders/{$order->id}")->assertOk();
        $this->assertEquals(110, $show->json('data.total_value'));

        $invoiceId = $order->invoice;
        $invoice = $this->getJson("/api/invoices/{$invoiceId}")->assertOk();
        $this->assertEquals(200, $invoice->json('data.summary.sub_total_value'));
        $this->assertEquals(20, $invoice->json('data.summary.tax_value'));
        $this->assertEquals(100, $invoice->json('data.items.0.rate_value'));
        $this->assertEquals(50, $invoice->json('data.payments.0.amount_value'));

        $expenses = $this->getJson('/api/expenses')->assertOk();
        $this->assertSame('₹1,234.50', $expenses->json('data.0.amount'));
        $this->assertEquals(1234.5, $expenses->json('data.0.amount_value'));

        $dashboard = $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('currency_symbol', '₹');
        $this->assertEquals(1, $dashboard->json('data.stats.total_orders.raw_value'));
        $this->assertEquals(110, $dashboard->json('data.recent_orders.0.total_amount_value'));

        $this->getJson('/api/financials/analytics')->assertOk()->assertJsonPath('currency_symbol', '₹');
        $this->getJson('/api/reports/yearly-profit-loss')->assertOk()->assertJsonStructure(['data' => ['report' => [['income_value', 'expense_value', 'profit_value']]]]);
    }

    public function test_custom_list_keys_are_also_returned_under_data(): void
    {
        Sanctum::actingAs($this->owner);

        $map = [
            '/api/appointments' => 'appointments',
            '/api/branches' => 'branches',
            '/api/pos/queue' => 'queue',
            '/api/pos/history' => 'history',
            '/api/pos/catalog' => 'catalog',
            '/api/user-management/roles' => 'roles',
            '/api/settings' => 'settings',
            '/api/notifications' => 'notifications',
            '/api/tailor-ledger' => 'tailor_summaries',
            '/api/materials' => 'materials',
            '/api/suppliers' => 'suppliers',
            '/api/support-tickets' => 'tickets',
        ];

        foreach ($map as $url => $key) {
            $json = $this->getJson($url)->assertOk()->json();
            $this->assertTrue($json['success'] ?? false, $url);
            $this->assertArrayHasKey($key, $json, $url);
            $this->assertArrayHasKey('data', $json, $url);
            $this->assertEquals($json[$key], $json['data'], $url);
        }
    }

    public function test_tax_rate_lookups_are_cached_per_request(): void
    {
        $tax = $this->makeTax();
        $this->actingAs($this->owner);

        $queries = $this->countQueries(function () use ($tax) {
            foreach (range(1, 5) as $i) {
                $this->assertEquals(10, getTaxRate((string) $tax->id));
            }
        });
        $this->assertSame(1, $queries);

        $tax->forceFill(['rate' => 18])->save();
        $this->assertEquals(18, getTaxRate((string) $tax->id));
    }
}
