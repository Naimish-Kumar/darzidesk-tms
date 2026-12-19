<?php

namespace App\Http\Middleware;

use App\Models\Subscription;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;

/**
 * Applies the plan's resource limits to API create endpoints, mirroring the web store() checks:
 *  - customer   → CustomerController@store   (customer_limit,   0 = unlimited)
 *  - cloth_type → ClothTypeController@store  (cloth_type_limit, 0 = unlimited)
 *  - staff      → UserController@store       (user_limit when the super admin's "pricing_feature"
 *                                             setting is on, and employee_limit; 0 = unlimited)
 * Usage: ->middleware('plan.limit:customer')
 */
class EnforcePlanLimit
{
    public function handle(Request $request, Closure $next, string $resource)
    {
        $user = $request->user();
        if (!$user || in_array($user->type, ['super admin', 'customer'], true)) {
            return $next($request);
        }

        $owner = in_array($user->type, ['owner'], true) ? $user : User::find($user->parent_id);
        if (!$owner) {
            return $next($request);
        }

        $subscription = Subscription::find($owner->subscription);
        if (!$subscription) {
            return $next($request);
        }

        $message = $this->overLimitMessage($resource, $owner, $subscription);
        if ($message === null) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'code' => 'plan_limit_reached',
            'message' => $message,
        ], 403);
    }

    protected function overLimitMessage(string $resource, User $owner, Subscription $subscription): ?string
    {
        switch ($resource) {
            case 'customer':
                if ($subscription->customer_limit != 0 && $owner->totalCustomer() >= $subscription->customer_limit) {
                    return __('Your customer limit is over, please upgrade your subscription.');
                }
                return null;

            case 'cloth_type':
                if ($subscription->cloth_type_limit != 0 && $owner->totalClothType() >= $subscription->cloth_type_limit) {
                    return __('Your cloth type limit is over, please upgrade your subscription.');
                }
                return null;

            case 'staff':
                $pricingFeature = function_exists('getSettingsValByIdName') ? getSettingsValByIdName(1, 'pricing_feature') : null;
                if ($pricingFeature == 'on' && $subscription->user_limit != 0 && $owner->totalUser() >= $subscription->user_limit) {
                    return __('Your user limit is over, please upgrade your subscription.');
                }
                if (!empty($subscription->employee_limit) && $owner->totalEmployee() >= $subscription->employee_limit) {
                    return __('Your employee limit is over, please upgrade your subscription.');
                }
                return null;
        }

        return null;
    }
}
