<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PhoneAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.msg91.test_mode' => true]);
        Role::firstOrCreate(['name' => 'owner', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'web']);
    }

    public function test_send_otp_succeeds_in_test_mode(): void
    {
        $this->postJson('/api/auth/phone/send-otp', ['phone_number' => '9876543210'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('phone_number', '919876543210')
            ->assertJsonPath('test_mode', true);
    }

    public function test_verify_otp_rejects_invalid_code(): void
    {
        $this->postJson('/api/auth/phone/send-otp', ['phone_number' => '9876543210'])->assertOk();

        $this->postJson('/api/auth/phone/verify-otp', [
            'phone_number' => '9876543210',
            'otp' => '000000',
        ])->assertStatus(422)->assertJsonPath('success', false);
    }

    public function test_existing_user_logs_in_directly_via_phone_otp(): void
    {
        $user = new User();
        $user->name = 'Existing Tailor';
        $user->email = 'existing@example.com';
        $user->phone_number = '+919876543210';
        $user->password = Hash::make('secret123');
        $user->type = 'owner';
        $user->is_active = 1;
        $user->save();

        $this->postJson('/api/auth/phone/send-otp', ['phone_number' => '9876543210'])->assertOk();

        $this->postJson('/api/auth/phone/verify-otp', [
            'phone_number' => '9876543210',
            'otp' => '123456',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('is_new_user', false)
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonStructure(['token', 'user']);
    }

    public function test_new_user_verifies_otp_then_completes_registration(): void
    {
        $this->postJson('/api/auth/phone/send-otp', ['phone_number' => '9988776655'])->assertOk();

        $verify = $this->postJson('/api/auth/phone/verify-otp', [
            'phone_number' => '9988776655',
            'otp' => '123456',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('is_new_user', true)
            ->assertJsonStructure(['registration_token', 'phone_number']);

        $regToken = $verify->json('registration_token');

        $this->postJson('/api/auth/phone/complete-registration', [
            'registration_token' => $regToken,
            'name' => 'Ramesh Master',
            'account_type' => 'owner',
            'shop_name' => 'Ramesh Tailors',
            'city' => 'Jaipur',
        ])
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('user.name', 'Ramesh Master')
            ->assertJsonPath('user.type', 'owner')
            ->assertJsonPath('user.shop_name', 'Ramesh Tailors')
            ->assertJsonStructure(['token', 'user']);

        $this->assertDatabaseHas('users', [
            'phone_number' => '+919988776655',
            'name' => 'Ramesh Master',
            'type' => 'owner',
        ]);

        // Token must be single-use.
        $this->postJson('/api/auth/phone/complete-registration', [
            'registration_token' => $regToken,
            'name' => 'Replay Attempt',
        ])->assertStatus(422);
    }

    public function test_complete_registration_blocks_privileged_account_types(): void
    {
        $this->postJson('/api/auth/phone/send-otp', ['phone_number' => '9123456789'])->assertOk();
        $regToken = $this->postJson('/api/auth/phone/verify-otp', [
            'phone_number' => '9123456789',
            'otp' => '123456',
        ])->assertOk()->json('registration_token');

        foreach (['admin', 'super admin', 'manager', 'staff'] as $badType) {
            $this->postJson('/api/auth/phone/complete-registration', [
                'registration_token' => $regToken,
                'name' => 'Attacker',
                'account_type' => $badType,
            ])->assertStatus(422);
        }
    }

    public function test_inactive_user_cannot_login_via_phone_otp(): void
    {
        $user = new User();
        $user->name = 'Inactive User';
        $user->email = 'inactive@example.com';
        $user->phone_number = '9112233445';
        $user->password = Hash::make('secret123');
        $user->type = 'owner';
        $user->is_active = 0;
        $user->save();

        $this->postJson('/api/auth/phone/send-otp', ['phone_number' => '9112233445'])->assertOk();

        $this->postJson('/api/auth/phone/verify-otp', [
            'phone_number' => '9112233445',
            'otp' => '123456',
        ])->assertStatus(403)->assertJsonPath('success', false);
    }
}
