<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owners were never given the "create notification" / "delete notification" permissions.
 * Creates them when missing and grants them to every existing "owner" role. Idempotent.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['create notification', 'delete notification'];

    public function up(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('roles') || !Schema::hasTable('role_has_permissions')) {
            return;
        }

        $now = now();
        $permissionIds = [];
        foreach (self::PERMISSIONS as $name) {
            $id = DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id');
            if (!$id) {
                $id = DB::table('permissions')->insertGetId([
                    'name' => $name,
                    'guard_name' => 'web',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            $permissionIds[] = (int) $id;
        }

        $ownerRoleIds = DB::table('roles')->where('name', 'owner')->where('guard_name', 'web')->pluck('id');
        foreach ($ownerRoleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                $exists = DB::table('role_has_permissions')
                    ->where('role_id', $roleId)
                    ->where('permission_id', $permissionId)
                    ->exists();
                if (!$exists) {
                    DB::table('role_has_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
                }
            }
        }

        $this->forgetPermissionCache();
    }

    public function down(): void
    {
        // Keep the permissions: removing them could take access away from roles that relied on them.
    }

    private function forgetPermissionCache(): void
    {
        try {
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        } catch (\Throwable $e) {
            // Cache store unavailable during migrate: the cache expires on its own.
        }
    }
};
