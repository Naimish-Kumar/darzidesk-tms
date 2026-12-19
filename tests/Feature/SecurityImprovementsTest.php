<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Token expiry, logout push-token cleanup, tracking-token-only lookups, signed WhatsApp
 * webhooks, colour swatch escaping, read-only mode for expired plans, API plan limits
 * and role/permission payloads for custom roles.
 */
class SecurityImprovementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function makeUser(array $attributes = []): User
    {
        $user = new User();
        $user->forceFill(array_merge([
            'name' => 'Test User',
            'email' => uniqid('user') . '@example.com',
            'password' => Hash::make('correct-password'),
            'type' => 'owner',
            'lang' => 'en',
            'parent_id' => 1,
            'is_active' => 1,
            'email_verified_at' => now(),
        ], $attributes))->save();

        return $user;
    }

    private function makeOrder(User $owner, array $attributes = []): int
    {
        return DB::table('orders')->insertGetId(array_merge([
            'order_id' => 1001,
            'tracking_token' => (string) Str::uuid(),
            'customer_id' => 0,
            'status' => 'pending',
            'parent_id' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    private function makePlan(array $attributes = []): Subscription
    {
        $plan = new Subscription();
        $plan->forceFill(array_merge([
            'title' => 'Plan ' . uniqid(),
            'package_amount' => 0,
            'interval' => 'Monthly',
            'user_limit' => 0,
            'customer_limit' => 0,
            'cloth_type_limit' => 0,
            'employee_limit' => 0,
            'enabled_logged_history' => 0,
        ], $attributes))->save();

        return $plan;
    }

    public function test_api_tokens_expire(): void
    {
        $this->assertSame(60 * 24 * 60, config('sanctum.expiration'));
    }

    public function test_logout_clears_fcm_token_and_revokes_the_token(): void
    {
        $user = $this->makeUser(['fcm_token' => 'device-a']);
        $plain = $user->createToken('app')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $plain)
            ->postJson('/api/logout')
            ->assertOk();

        $this->assertNull($user->fresh()->fcm_token);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_logout_keeps_fcm_token_registered_by_another_device(): void
    {
        $user = $this->makeUser(['fcm_token' => 'device-b']);
        Sanctum::actingAs($user);

        $this->postJson('/api/logout', ['fcm_token' => 'device-a'])->assertOk();

        $this->assertSame('device-b', $user->fresh()->fcm_token);
    }

    public function test_tracking_only_accepts_the_tracking_token(): void
    {
        $owner = $this->makeUser();
        $token = (string) Str::uuid();
        $id = $this->makeOrder($owner, ['order_id' => 1001, 'tracking_token' => $token]);

        $this->getJson('/api/orders/track/1001')->assertNotFound();
        $this->getJson('/api/orders/track/' . $id)->assertNotFound();
        $this->getJson('/api/orders/track/' . $token)->assertOk()->assertJsonPath('order.order_id', 1001);

        $this->get('/track-order/1001')->assertOk()->assertSee('No tailoring order found');
        $this->get('/order/qr-receipt/' . $id)->assertNotFound();
    }

    public function test_whatsapp_webhook_verification_handshake(): void
    {
        config(['services.whatsapp.verify_token' => 'my-verify-token']);

        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=my-verify-token&hub.challenge=12345')
            ->assertOk()
            ->assertSeeText('12345');

        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=12345')
            ->assertForbidden();
    }

    public function test_whatsapp_webhook_requires_a_valid_signature(): void
    {
        config(['services.whatsapp.app_secret' => 'app-secret']);
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => []]);

        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=' . hash_hmac('sha256', $body, 'app-secret'),
        ], $body)->assertOk();

        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=' . hash_hmac('sha256', $body, 'wrong-secret'),
        ], $body)->assertForbidden();

        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)
            ->assertForbidden();
    }

    public function test_material_swatch_escapes_a_malicious_colour_code(): void
    {
        $material = new Material();
        $material->color_code = 'red;"></span><script>alert(1)</script>';
        $material->color_name = '<b>x</b>';

        $html = $material->getColorSwatchHtml();

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('background:#00796B', $html);

        $material->color_code = '#AbC123';
        $this->assertStringContainsString('background:#AbC123', $material->getColorSwatchHtml());
    }

    public function test_expired_subscription_makes_the_api_read_only(): void
    {
        $plan = $this->makePlan();
        $owner = $this->makeUser([
            'subscription' => $plan->id,
            'subscription_expire_date' => now()->subDays(2)->toDateString(),
        ]);
        Sanctum::actingAs($owner);

        $this->postJson('/api/notes', ['title' => 'x', 'description' => 'y'])
            ->assertStatus(402)
            ->assertJsonPath('code', 'subscription_expired')
            ->assertJsonPath('success', false);

        $this->getJson('/api/notes')->assertOk();
        $this->getJson('/api/profile')->assertOk();

        // Renewal routes stay open.
        $this->assertNotSame(402, $this->postJson('/api/subscriptions/create-razorpay-order', [])->status());
        $this->postJson('/api/profile', ['name' => 'Renamed'])->assertOk();
    }

    public function test_staff_of_an_expired_shop_are_read_only_but_active_shops_are_not(): void
    {
        $owner = $this->makeUser(['subscription_expire_date' => now()->subDay()->toDateString()]);
        $staff = $this->makeUser(['type' => 'manager', 'parent_id' => $owner->id]);
        Sanctum::actingAs($staff);
        $this->postJson('/api/notes', ['title' => 'x', 'description' => 'y'])->assertStatus(402);

        $active = $this->makeUser(['subscription_expire_date' => now()->addMonth()->toDateString()]);
        Sanctum::actingAs($active);
        $this->assertNotSame(402, $this->postJson('/api/notes', ['title' => 'x', 'description' => 'y'])->status());
    }

    public function test_plan_limit_blocks_creating_customers_over_the_limit(): void
    {
        $plan = $this->makePlan(['customer_limit' => 1, 'cloth_type_limit' => 1]);
        $owner = $this->makeUser([
            'subscription' => $plan->id,
            'subscription_expire_date' => now()->addMonth()->toDateString(),
        ]);
        $this->makeUser(['type' => 'customer', 'parent_id' => $owner->id]);
        DB::table('cloth_types')->insert(['title' => 'Shirt', 'parent_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
        Sanctum::actingAs($owner);

        $this->postJson('/api/customers', [
            'name' => 'Second', 'email' => 'second@example.com', 'phone_number' => '999',
        ])->assertStatus(403)->assertJsonPath('code', 'plan_limit_reached');

        $this->postJson('/api/cloth-types', ['title' => 'Kurta'])
            ->assertStatus(403)->assertJsonPath('code', 'plan_limit_reached');
    }

    public function test_login_and_profile_include_role_and_permissions(): void
    {
        $owner = $this->makeUser(['email' => 'boss@example.com']);
        $staff = $this->makeUser(['email' => 'cutter@example.com', 'type' => 'cutter', 'parent_id' => $owner->id]);

        $permission = Permission::create(['name' => 'manage order', 'guard_name' => 'web']);
        $role = new Role();
        $role->forceFill(['name' => 'cutter', 'guard_name' => 'web', 'parent_id' => $owner->id])->save();
        $role->givePermissionTo($permission);
        $staff->assignRole($role);

        $this->postJson('/api/login', ['email' => 'cutter@example.com', 'password' => 'correct-password'])
            ->assertOk()
            ->assertJsonPath('user.role', 'cutter')
            ->assertJsonPath('user.permissions', ['manage order'])
            ->assertJsonPath('user.type', 'cutter');

        Sanctum::actingAs($staff->fresh());
        $this->getJson('/api/profile')->assertOk()->assertJsonPath('data.permissions', ['manage order']);
        $this->getJson('/api/user')->assertOk()->assertJsonPath('role', 'cutter')->assertJsonPath('email', 'cutter@example.com');
    }

    public function test_unsigned_whatsapp_webhook_is_rejected_in_production(): void
    {
        config(['services.whatsapp.app_secret' => null]);
        $this->app['env'] = 'production';

        $this->postJson('/api/webhooks/whatsapp', ['object' => 'x'])->assertForbidden();
    }

    public function test_expired_subscription_redirects_web_writes_to_plans(): void
    {
        $owner = $this->makeUser(['subscription_expire_date' => now()->subDay()->toDateString()]);

        $this->actingAs($owner)
            ->post('/note', ['title' => 'x', 'description' => 'y'])
            ->assertRedirect(route('subscriptions.index'));
    }

    public function test_web_login_does_not_reset_expired_owner_to_starter_plan(): void
    {
        $starter = $this->makePlan(['title' => 'Starter']);
        $paid = $this->makePlan(['title' => 'Pro', 'interval' => 'Monthly']);
        $expiredDate = now()->subDays(3)->toDateString();

        $owner = $this->makeUser([
            'email' => 'expired-owner@example.com',
            'email_verified_at' => now(),
            'shop_name' => 'Royal Tailors',
            'subscription' => $paid->id,
            'subscription_expire_date' => $expiredDate,
        ]);

        $this->post('/login', [
            'email' => 'expired-owner@example.com',
            'password' => 'correct-password',
        ])->assertRedirect();

        $owner->refresh();
        $this->assertNotSame($starter->id, (int) $owner->subscription);
        $this->assertSame($paid->id, (int) $owner->subscription);
        $this->assertSame($expiredDate, $owner->subscription_expire_date);
        $this->assertTrue($owner->hasExpiredSubscription());

        $this->post('/note', ['title' => 'x', 'description' => 'y'])
            ->assertRedirect(route('subscriptions.index'));
    }
}
