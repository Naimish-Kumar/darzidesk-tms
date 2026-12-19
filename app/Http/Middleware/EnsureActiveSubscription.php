<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Read-only mode for shops whose plan has expired.
 *
 * - Super admins and customers are never affected.
 * - GET/HEAD/OPTIONS always pass, so the shop can still see (and export) its data.
 * - Writes needed to get back into good standing (logout, profile, password, account deletion,
 *   buying/renewing a plan, notifications) are allowed.
 * - Every other write is blocked: API → 402 {code: subscription_expired}; web → redirect to plans.
 */
class EnsureActiveSubscription
{
    /** API paths (relative to /api) that stay writable while expired. */
    protected array $apiAllow = [
        'api/logout',
        'api/profile',
        'api/change-password',
        'api/account/delete',
        'api/save-fcm-token',
        'api/subscriptions',
        'api/subscriptions/*',
        'api/subscription-transactions',
        'api/notifications/*',
        'api/broadcasting/auth',
    ];

    /** Web route names that stay writable while expired. */
    protected array $webAllow = [
        'logout',
        'setting.account',
        'setting.password',
        'setting.account.delete',
        'setting.twofa.enable',
        'theme.settings',
        'language.change',
        'profile.update',
        'subscriptions.*',
        'subscription.*',
        'coupons.apply',
        'notification.*',
        'impersonate',
        'impersonate.*',
        'verification.*',
        'onboarding.*',
        'customer.profile.update',
    ];

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (!$user || in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        if (!method_exists($user, 'hasExpiredSubscription') || !$user->hasExpiredSubscription()) {
            return $next($request);
        }

        if ($this->isAllowed($request)) {
            return $next($request);
        }

        $message = $user->type === 'owner'
            ? __('Your subscription has expired. Renew your plan to add or change records; your data is still available to view.')
            : __('The shop subscription has expired. Ask the shop owner to renew the plan to add or change records.');

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'success' => false,
                'code' => 'subscription_expired',
                'message' => $message,
            ], 402);
        }

        if ($user->type === 'owner' && \Route::has('subscriptions.index')) {
            return redirect()->route('subscriptions.index')->with('error', $message);
        }

        return redirect()->back()->with('error', $message);
    }

    protected function isAllowed(Request $request): bool
    {
        foreach ($this->apiAllow as $pattern) {
            if ($request->is($pattern)) {
                return true;
            }
        }

        $route = $request->route();
        if ($route && $route->getName()) {
            return $route->named(...$this->webAllow);
        }

        return false;
    }
}
