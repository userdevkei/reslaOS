<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Back office is for staff. A customer-portal login (users.customer_id set) is sent to the portal and can never
 * reach a back-office route, whatever permissions a role may carry (AT14 access isolation).
 */
class StaffOnly
{
    /** Routes a portal user may still use from the shared group. */
    private const ALLOWED = ['logout', 'profile.password', 'profile.update'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && filled($user->customer_id) && ! in_array($request->route()?->getName(), self::ALLOWED, true)) {
            return $request->isMethod('GET') && ! $request->expectsJson()
                ? redirect()->route('portal.dashboard')
                : abort(403, 'Customer portal accounts cannot use the back office.');
        }

        return $next($request);
    }
}
