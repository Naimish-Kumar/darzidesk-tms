<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Regression tests for the critical security fixes (account takeover, privilege
 * escalation, free subscriptions, customer access to shop data, unsafe uploads).
 */
class SecurityHardeningTest extends TestCase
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

    public function test_public_registration_cannot_choose_admin_type(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Attacker',
            'email' => 'attacker@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'type' => 'super admin',
        ]);

        $response->assertOk();
        $this->assertSame('owner', User::where('email', 'attacker@example.com')->value('type'));
    }

    public function test_forgot_password_and_send_otp_never_return_the_code(): void
    {
        $user = $this->makeUser();

        $this->postJson('/api/forgot-password', ['email' => $user->email])
            ->assertOk()->assertJsonMissingPath('otp');

        $this->postJson('/api/send-otp', ['email' => $user->email, 'purpose' => 'forgot_password'])
            ->assertOk()->assertJsonMissingPath('otp');
    }

    public function test_reset_password_rejects_expired_otp_and_revokes_tokens_on_success(): void
    {
        $user = $this->makeUser();
        $user->createToken('old-device');

        DB::table('password_resets')->insert([
            'email' => $user->email, 'token' => Hash::make('123456'), 'created_at' => now()->subMinutes(30),
        ]);
        $this->postJson('/api/reset-password', [
            'email' => $user->email, 'otp' => '123456',
            'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertStatus(400);

        DB::table('password_resets')->where('email', $user->email)->update(['created_at' => now()]);
        $this->postJson('/api/reset-password', [
            'email' => $user->email, 'otp' => '123456',
            'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertOk();

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_social_login_requires_a_verified_provider_token(): void
    {
        $victim = $this->makeUser(['email' => 'victim@example.com']);

        // The old request shape (email + provider_id only) must not log anyone in.
        $this->postJson('/api/social-login', [
            'provider' => 'google', 'email' => $victim->email, 'provider_id' => '123',
        ])->assertStatus(422);

        // A token Google rejects must not log anyone in.
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_token'], 400)]);
        $this->postJson('/api/social-login', [
            'provider' => 'google', 'id_token' => 'forged', 'email' => $victim->email,
        ])->assertStatus(401)->assertJsonMissingPath('token');
    }

    public function test_social_login_uses_the_email_from_the_verified_token(): void
    {
        config(['services.google.client_ids' => 'test-client-id']);
        $this->makeUser(['email' => 'victim@example.com']);
        Http::fake(['oauth2.googleapis.com/*' => Http::response([
            'aud' => 'test-client-id', 'iss' => 'https://accounts.google.com', 'exp' => time() + 600,
            'email' => 'real.person@example.com', 'email_verified' => 'true', 'sub' => '42',
        ])]);

        $response = $this->postJson('/api/social-login', [
            'provider' => 'google', 'id_token' => 'valid', 'email' => 'victim@example.com',
        ]);

        $response->assertOk()->assertJsonPath('user.email', 'real.person@example.com');
    }

    public function test_customer_token_cannot_reach_shop_endpoints(): void
    {
        $owner = $this->makeUser();
        $owner->forceFill(['parent_id' => $owner->id])->save();
        $customer = $this->makeUser(['type' => 'customer', 'parent_id' => $owner->id]);
        $token = $customer->createToken('app')->plainTextToken;

        foreach ([
            ['GET', '/api/orders'], ['GET', '/api/customers'], ['GET', '/api/expenses'],
            ['POST', '/api/staff'], ['POST', '/api/settings'], ['GET', '/api/whatsapp/settings'],
            ['GET', '/api/tailor-ledger'],
        ] as [$method, $uri]) {
            $this->withToken($token)->json($method, $uri)->assertStatus(403);
        }

        // Customer-facing endpoints still work for customers.
        $this->withToken($token)->getJson('/api/profile')->assertOk();
        $this->withToken($token)->getJson('/api/settings')->assertOk();
    }

    public function test_employee_cannot_overwrite_shop_settings_and_owner_cannot_write_arbitrary_keys(): void
    {
        $owner = $this->makeUser();
        $owner->forceFill(['parent_id' => $owner->id])->save();
        $employee = $this->makeUser(['type' => 'employee', 'parent_id' => $owner->id]);

        $this->withToken($employee->createToken('app')->plainTextToken)
            ->postJson('/api/settings', ['company_name' => 'Hacked'])->assertStatus(403);

        $this->app['auth']->forgetGuards(); // the guard caches the last user between test requests

        $this->withToken($owner->createToken('app')->plainTextToken)
            ->postJson('/api/settings', ['company_name' => 'My Shop', 'razorpay_secret' => 'stolen'])->assertOk();

        $this->assertDatabaseHas('settings', ['name' => 'company_name', 'value' => 'My Shop']);
        $this->assertDatabaseMissing('settings', ['name' => 'razorpay_secret', 'value' => 'stolen']);
    }

    public function test_mock_subscription_activation_is_gone(): void
    {
        $owner = $this->makeUser();
        $this->withToken($owner->createToken('app')->plainTextToken)
            ->postJson('/api/subscriptions/1/activate-mock')->assertNotFound();
    }

    public function test_tailor_ledger_no_longer_creates_a_backdoor_account(): void
    {
        $owner = $this->makeUser();
        $owner->forceFill(['parent_id' => $owner->id])->save();

        $this->withToken($owner->createToken('app')->plainTextToken)->getJson('/api/tailor-ledger')->assertOk();

        $this->assertDatabaseMissing('users', ['email' => 'tailor_' . $owner->id . '@darzidesk.shop']);
    }

    public function test_profile_upload_rejects_php_files(): void
    {
        $owner = $this->makeUser();
        $file = UploadedFile::fake()->createWithContent('shell.php', '<?php echo "pwned";');

        $this->withToken($owner->createToken('app')->plainTextToken)
            ->postJson('/api/profile', ['profile' => $file])
            ->assertStatus(422);
    }
}
