<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Spatie permission gate for shop API routes.
 *
 * Usage: ->middleware('perm:create order')                 one permission
 *        ->middleware('perm:manage invoice,show invoice')  any of these permissions
 *        ->middleware('perm:type=manager')                 shop owner or a manager only
 *
 * - The shop owner and the super admin pass every check.
 * - Customers are not checked here: RestrictCustomerApiAccess already limits them to the
 *   customer endpoints, and a few read-only catalog routes are shared with them.
 * - Every other staff account needs at least one of the listed permissions (or one of the
 *   listed `type=` user types), otherwise 403 {success:false, code:'forbidden', message}.
 */
class EnsureApiPermission
{
    public const BYPASS_TYPES = ['owner', 'super admin'];

    public function handle(Request $request, Closure $next, string ...$abilities)
    {
        $user = $request->user();

        // Customers are gated by RestrictCustomerApiAccess (customer.restrict) instead.
        if (!$user || $user->type === 'customer' || self::allows($user, $abilities)) {
            return $next($request);
        }

        return self::forbidden();
    }

    /**
     * True when a shop user holds any of $abilities (owner and super admin always do).
     * Customers are not special-cased here: they only pass if their role grants the permission.
     */
    public static function allows($user, array $abilities): bool
    {
        if (in_array($user->type, self::BYPASS_TYPES, true)) {
            return true;
        }

        foreach ($abilities as $ability) {
            $ability = trim($ability);
            if ($ability === '') {
                continue;
            }
            if (str_starts_with($ability, 'type=')) {
                if ($user->type === substr($ability, 5)) {
                    return true;
                }
                continue;
            }
            if ($user->can($ability)) {
                return true;
            }
        }

        return false;
    }

    public static function forbidden(?string $message = null)
    {
        return response()->json([
            'success' => false,
            'code' => 'forbidden',
            'message' => $message ?? __('You do not have permission to perform this action.'),
        ], 403);
    }
}
