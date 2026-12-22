<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => 'Test User',
            'email' => 'user_' . uniqid() . '@example.com',
            'password' => Hash::make('secret123'),
            'type' => 'customer',
            'is_active' => 1,
            'parent_id' => 1,
        ], $overrides));
    }

    public function test_user_can_delete_account_with_delete_confirmation_without_password(): void
    {
        $user = $this->createUser();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/account/delete', [
            'confirmation' => 'DELETE',
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        $user->refresh();
        $this->assertEquals(0, $user->is_active);
        $this->assertEquals('Deleted user', $user->name);
        $this->assertStringStartsWith('deleted+' . $user->id . '@', $user->email);
    }

    public function test_user_can_still_delete_account_with_legacy_password(): void
    {
        $user = $this->createUser();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/account/delete', [
            'password' => 'secret123',
        ]);

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertEquals(0, $user->fresh()->is_active);
    }

    public function test_delete_fails_without_confirmation_or_password(): void
    {
        $user = $this->createUser();
        Sanctum::actingAs($user);

        $this->postJson('/api/account/delete', [])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_super_admin_cannot_delete_account_from_app(): void
    {
        $admin = $this->createUser(['type' => 'super admin']);
        Sanctum::actingAs($admin);

        $this->postJson('/api/account/delete', [
            'confirmation' => 'DELETE',
        ])->assertStatus(403)->assertJson(['success' => false]);

        $this->assertEquals(1, $admin->fresh()->is_active);
    }
}
