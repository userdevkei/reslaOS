<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Customer portal: only customer logins with portal access, and only while their customer account exists. */
class PortalOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || blank($user->customer_id)) {
            return redirect()->route('dashboard');   // staff: back office
        }
        $customer = Customer::find($user->customer_id);
        if (! $customer || ! $user->can('portal.access')) {
            abort(403, 'Your portal access is not active. Please contact us.');
        }
        $request->attributes->set('portal_customer', $customer);
        view()->share('portalCustomer', $customer);

        // Branch scope (BR22) is for staff. Portal isolation is by customer: every portal query filters customer_id
        // (PortalService), so a customer sees all of their own records whichever branch raised them — and nothing else.
        return app(\App\Support\Scope\BranchContext::class)->withoutScope(fn () => $next($request));
    }
}
