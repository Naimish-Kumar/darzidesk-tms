<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClothType;
use App\Models\Notification;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Permission checks on the shop API and tenant scoping of the models that have no global
 * shop scope (Branch, Notification, users picked as tailors).
 */
class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $otherOwner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->owner = $this->makeUser(['type' => 'owner']);
        $this->owner->forceFill(['parent_id' => $this->owner->id])->save();
        $this->otherOwner = $this->makeUser(['type' => 'owner']);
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

    /** A staff member of $shop whose role grants exactly $permissions. */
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

    private function makeClothType(User $shop): ClothType
    {
        $clothType = new ClothType();
        $clothType->forceFill(['title' => 'Kurta', 'gender' => 'Male', 'amount' => 500, 'parent_id' => $shop->id])->save();
        return $clothType;
    }

    private function makeOrder(User $shop, array $attributes = []): Order
    {
        $customer = $this->makeUser(['type' => 'customer', 'parent_id' => $shop->id]);
        $order = new Order();
        $order->forceFill(array_merge([
            'order_id' => random_int(1, 99999),
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'deadline_date' => now()->toDateString(),
            'quantity' => 1,
            'cloth_type' => $this->makeClothType($shop)->id,
            'status' => 'pending',
            'parent_id' => $shop->id,
        ], $attributes))->save();
        return $order;
    }

    public function test_staff_without_permission_get_403_on_shop_endpoints(): void
    {
        $order = $this->makeOrder($this->owner);
        $staff = $this->makeStaff($this->owner, ['manage note']);
        $this->actAs($staff);

        $this->postJson('/api/orders', [])->assertStatus(403)
            ->assertJsonPath('success', false)->assertJsonPath('code', 'forbidden');
        $this->deleteJson("/api/orders/{$order->id}")->assertStatus(403)->assertJsonPath('code', 'forbidden');
        $this->getJson('/api/customers')->assertStatus(403)->assertJsonPath('code', 'forbidden');
        $this->getJson('/api/invoices')->assertStatus(403);
        $this->postJson('/api/pos/store', ['items' => [['amount' => 10]]])->assertStatus(403);
        $this->getJson('/api/tailor-ledger')->assertStatus(403);
        $this->postJson('/api/branches', ['name' => 'X'])->assertStatus(403);

        $this->assertNotNull(Order::withoutGlobalScopes()->find($order->id));

        // Endpoints every staff member needs stay open.
        $this->getJson('/api/profile')->assertOk();
        $this->getJson('/api/notifications')->assertOk();
        $this->getJson('/api/cloth-types')->assertOk();
        $this->getJson('/api/production/assignments')->assertOk();
    }

    public function test_staff_with_permission_succeed(): void
    {
        $order = $this->makeOrder($this->owner);
        $staff = $this->makeStaff($this->owner, ['manage customer', 'manage order', 'delete order']);
        $this->actAs($staff);

        $this->getJson('/api/customers')->assertOk();
        $this->getJson('/api/orders')->assertOk();
        $this->deleteJson("/api/orders/{$order->id}")->assertOk();
        $this->assertNull(Order::withoutGlobalScopes()->find($order->id));

        // Holding "delete order" does not grant "create order".
        $this->postJson('/api/orders', [])->assertStatus(403);
    }

    public function test_owner_passes_without_any_role(): void
    {
        $this->actAs($this->owner);
        $this->getJson('/api/customers')->assertOk();
        $this->getJson('/api/orders')->assertOk();
        $this->getJson('/api/tailor-ledger')->assertOk();
    }

    public function test_switching_to_another_shops_branch_is_404(): void
    {
        $foreign = Branch::create(['name' => 'Other', 'code' => 'O-1', 'parent_id' => $this->otherOwner->id]);
        $own = Branch::create(['name' => 'Mine', 'code' => 'M-1', 'parent_id' => $this->owner->id]);

        $this->actAs($this->owner);
        $this->postJson('/api/branches/switch', ['branch_id' => $foreign->id])->assertStatus(404);
        $this->putJson("/api/branches/{$foreign->id}", ['name' => 'Hijacked'])->assertStatus(404);
        $this->deleteJson("/api/branches/{$foreign->id}")->assertStatus(404);
        $this->postJson('/api/branches/switch', ['branch_id' => $own->id])->assertOk();

        $this->assertSame('Other', $foreign->fresh()->name);
        $this->assertSame(['Mine'], collect($this->getJson('/api/branches')->json('branches'))->pluck('name')->all());

        // Web branch list and delete are shop-scoped too.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner)->delete("/branches/{$foreign->id}")->assertStatus(404);
        $this->assertNotNull($foreign->fresh());
    }

    public function test_notifications_of_other_users_and_shops_cannot_be_read_or_changed(): void
    {
        $staff = $this->makeStaff($this->owner, []);
        $colleague = $this->makeStaff($this->owner, []);
        $outsider = $this->makeUser(['type' => 'employee', 'parent_id' => $this->otherOwner->id]);

        $mine = Notification::create(['user_id' => $staff->id, 'type' => 'order', 'module' => 'order',
            'subject' => 'Mine', 'message' => 'm', 'is_read' => false, 'parent_id' => $this->owner->id]);
        $colleagues = Notification::create(['user_id' => $colleague->id, 'type' => 'order', 'module' => 'order',
            'subject' => 'Colleague', 'message' => 'c', 'is_read' => false, 'parent_id' => $this->owner->id]);
        $foreign = Notification::create(['user_id' => $outsider->id, 'type' => 'order', 'module' => 'order',
            'subject' => 'Foreign', 'message' => 'f', 'is_read' => false, 'parent_id' => $this->otherOwner->id]);
        $template = Notification::create(['user_id' => 0, 'module' => 'order_create', 'name' => 'Order Create',
            'subject' => 'Template', 'message' => '<p>{customer_name}</p>', 'short_code' => ['{customer_name}'],
            'parent_id' => $this->owner->id]);

        $this->actAs($staff);
        $subjects = collect($this->getJson('/api/notifications')->assertOk()->json('notifications'))->pluck('subject')->all();
        $this->assertSame(['Mine'], $subjects);

        foreach ([$colleagues, $foreign, $template] as $row) {
            $this->postJson("/api/notifications/{$row->id}/read")->assertStatus(404);
            $this->deleteJson("/api/notifications/{$row->id}")->assertStatus(404);
        }
        $this->postJson('/api/notifications/read-all')->assertOk();
        $this->postJson('/api/notifications/clear-all')->assertOk();

        $this->assertNull(Notification::find($mine->id));
        $this->assertFalse((bool) $colleagues->fresh()->is_read);
        $this->assertFalse((bool) $foreign->fresh()->is_read);
        $this->assertNotNull($template->fresh());

        // Template editing on the web is owner-only and limited to the owner's shop.
        $this->app['auth']->forgetGuards();
        $this->actingAs($staff)->put('/notification/' . encrypt($template->id), ['subject' => 'x', 'message' => 'y']);
        $this->assertSame('Template', $template->fresh()->subject);

        $this->app['auth']->forgetGuards();
        $other = Permission::findOrCreate('edit notification', 'web');
        $this->otherOwner->givePermissionTo($other);
        $this->actingAs($this->otherOwner)->put('/notification/' . encrypt($template->id), ['subject' => 'x', 'message' => 'y'])
            ->assertStatus(404);
        $this->assertSame('Template', $template->fresh()->subject);
    }

    public function test_production_assign_rejects_a_tailor_from_another_shop(): void
    {
        $order = $this->makeOrder($this->owner);
        $ownTailor = $this->makeUser(['type' => 'employee', 'parent_id' => $this->owner->id]);
        $foreignTailor = $this->makeUser(['type' => 'employee', 'parent_id' => $this->otherOwner->id]);

        $this->actAs($this->owner);
        $this->postJson('/api/production/assign', ['order_id' => $order->id, 'staff_id' => $foreignTailor->id])
            ->assertStatus(422);
        $this->postJson('/api/tailor-ledger/advance', ['tailor_id' => $foreignTailor->id, 'amount' => 100])
            ->assertStatus(422);
        $this->postJson('/api/production/assign', ['order_id' => $order->id, 'staff_id' => $ownTailor->id])
            ->assertOk()->assertJsonPath('data.worker_id', $ownTailor->id);

        // A worker without "manage order" only sees their own tasks.
        $other = $this->makeStaff($this->owner, ['manage note'], 'tailor');
        $this->actAs($other);
        $this->assertSame([], $this->getJson('/api/production/assignments')->assertOk()->json('assignments'));
    }

    public function test_orders_can_be_filtered_by_status(): void
    {
        $this->makeOrder($this->owner, ['status' => 'pending']);
        $this->makeOrder($this->owner, ['status' => 'in_progress']);
        $this->makeOrder($this->owner, ['status' => 'delivered']);
        $this->makeOrder($this->otherOwner, ['status' => 'pending']);

        $this->actAs($this->owner);
        $this->assertSame(['pending'], collect($this->getJson('/api/orders?status=pending')->assertOk()->json('data'))->pluck('status')->all());

        $statuses = collect($this->getJson('/api/orders?status=pending,in_progress')->json('data'))->pluck('status')->sort()->values()->all();
        $this->assertSame(['in_progress', 'pending'], $statuses);

        $this->getJson('/api/orders?status=pending,in_progress&page=1&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data');

        $this->getJson('/api/orders')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/orders?status=bogus')->assertStatus(422);
    }

    public function test_email_placeholders_are_escaped_but_template_html_is_kept(): void
    {
        $customer = $this->makeUser(['type' => 'customer', 'parent_id' => $this->owner->id, 'name' => '<script>alert(1)</script>']);
        $template = new Notification();
        $template->forceFill(['module' => 'customer_create', 'subject' => 'Hi {customer_name}',
            'message' => '<p><b>Dear {customer_name}</b></p>', 'parent_id' => $this->owner->id]);

        $this->actingAs($this->owner);
        $result = MessageReplace($template, $customer->id);

        $this->assertStringContainsString('<p><b>Dear &lt;script&gt;alert(1)&lt;/script&gt;</b></p>', $result['message']);
        $this->assertStringNotContainsString('<script>', $result['message']);
    }

    public function test_web_cloth_type_store_without_subscription_does_not_crash(): void
    {
        $this->owner->forceFill(['subscription' => null])->save();
        $this->owner->givePermissionTo(Permission::findOrCreate('create cloth type', 'web'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($this->owner->fresh())
            ->post('/cloth-type', ['title' => 'Sherwani', 'gender' => 'Male', 'amount' => 900])
            ->assertStatus(302);

        $this->assertTrue(ClothType::withoutGlobalScopes()->where('title', 'Sherwani')->where('parent_id', $this->owner->id)->exists());
    }

    public function test_web_customer_store_without_subscription_does_not_crash(): void
    {
        $this->owner->forceFill(['subscription' => null])->save();
        $this->owner->givePermissionTo(Permission::findOrCreate('create customer', 'web'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $clothType = $this->makeClothType($this->owner);

        $this->actingAs($this->owner->fresh())->post('/customer', [
            'name' => 'Asha', 'email' => 'asha@example.com', 'phone_number' => '98765', 'address' => 'Main road',
            'password' => 'secret123', 'responsible' => $this->owner->id, 'date' => now()->toDateString(),
            'cloth_type' => $clothType->id, 'measurement_id' => 1,
            'type' => ['Chest'], 'measurement' => ['40'], 'unit' => ['Inches'],
        ])->assertStatus(302);

        $this->assertTrue(User::where('email', 'asha@example.com')->where('parent_id', $this->owner->id)->where('type', 'customer')->exists());
    }

    public function test_orders_keep_the_shop_global_scope_and_get_a_tracking_token(): void
    {
        $mine = $this->makeOrder($this->owner);
        $theirs = $this->makeOrder($this->otherOwner);

        $this->actAs($this->owner);
        $this->assertNotNull(Order::find($mine->id));
        $this->assertNull(Order::find($theirs->id), 'Order must not leak across shops');
        $this->assertNotEmpty($mine->fresh()->tracking_token);

        $this->getJson('/api/orders/' . $theirs->id)->assertNotFound();
    }
}
