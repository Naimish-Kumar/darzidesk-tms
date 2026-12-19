<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Middleware\EnsureApiPermission;

/**
 * Controller-level permission gate for web pages, with the same rules as the API `perm:` middleware:
 * owner / super admin always pass, customers never do, staff need one of $abilities
 * (permission names or "type=<user type>").
 */
trait GuardsWebPermission
{
    protected function guardWith(array $abilities, ?array $only = null): void
    {
        $middleware = $this->middleware(function ($request, $next) use ($abilities) {
            $user = $request->user();
            if (!$user || $user->type === 'customer' || !EnsureApiPermission::allows($user, $abilities)) {
                if ($request->expectsJson()) {
                    return EnsureApiPermission::forbidden(__('Permission Denied.'));
                }

                return redirect()->route('dashboard')->with('error', __('Permission Denied.'));
            }

            return $next($request);
        });

        if ($only !== null) {
            $middleware->only($only);
        }
    }
}
