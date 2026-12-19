<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Older versions created accounts with well-known passwords (auto-created tailors,
 * the shared POS walk-in customer, API-created customers, onboarded staff). Anyone
 * who knows the email can log in to them. This command finds those accounts and
 * replaces the password with a random one and signs them out everywhere.
 * Affected people can set a new password through "Forgot password".
 */
class RotateDefaultPasswords extends Command
{
    protected $signature = 'security:rotate-default-passwords {--dry-run : Only list the affected accounts}';

    protected $description = 'Replace well-known default passwords (secret123, customer123, Password@123, password) with random ones';

    private const DEFAULT_PASSWORDS = ['secret123', 'customer123', 'Password@123', 'password'];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $affected = 0;

        User::whereNotIn('type', ['super admin'])
            ->select(['id', 'email', 'type', 'password'])
            ->orderBy('id')
            ->chunkById(200, function ($users) use (&$affected, $dryRun) {
                foreach ($users as $user) {
                    if (empty($user->password) || !$this->usesDefaultPassword($user->password)) {
                        continue;
                    }
                    $affected++;
                    $this->line(sprintf('%s #%d %s (%s)', $dryRun ? '[dry-run]' : 'rotated', $user->id, $user->email, $user->type));

                    if (!$dryRun) {
                        $user->forceFill(['password' => Hash::make(Str::random(40))])->save();
                        if (method_exists($user, 'tokens')) {
                            $user->tokens()->delete();
                        }
                    }
                }
            });

        $this->info(($dryRun ? 'Accounts that would be changed: ' : 'Accounts changed: ') . $affected);
        return self::SUCCESS;
    }

    private function usesDefaultPassword(string $hash): bool
    {
        foreach (self::DEFAULT_PASSWORDS as $candidate) {
            if (Hash::check($candidate, $hash)) {
                return true;
            }
        }
        return false;
    }
}
