<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Customer accounts share their shop's parent_id, so without this gate a
 * customer token could read and modify the whole shop through the API.
 * Customers may only reach the endpoints listed below; everything else is
 * reserved for shop accounts (owner, manager, employees).
 */
class RestrictCustomerApiAccess
{
    /** Paths a customer may call with any HTTP method. */
    private const CUSTOMER_PATHS = [
        'api/logout',
        'api/profile',
        'api/change-password',
        'api/account/delete',
        'api/save-fcm-token',
        'api/user',
        'api/customer/*',
        'api/shop-reviews',
        'api/notifications',
        'api/notifications/*',
        'api/broadcasting/*',
    ];

    /** Read-only catalog paths a customer may GET. */
    private const CUSTOMER_READ_PATHS = [
        'api/settings',
        'api/cloth-types',
        'api/measurement-units',
        'api/tailor-services',
        'api/materials',
        'api/qr/*',
    ];

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (!$user || $user->type !== 'customer') {
            return $next($request);
        }

        if ($request->is(...self::CUSTOMER_PATHS)) {
            return $next($request);
        }

        if ($request->isMethod('GET') && $request->is(...self::CUSTOMER_READ_PATHS)) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => 'This action is not available for customer accounts.',
        ], 403);
    }
}
