<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Global (runs before routing, for web, API, webhooks and files alike): the request's domain decides the tenant.
 * Unknown domain → 404 "site not found"; suspended tenant → 503 page (webhooks get a plain 503, so providers retry later).
 * Before `php artisan tenancy:install` the central database does not exist and the app runs single-company as before.
 */
class IdentifyTenant
{
    public function __construct(private TenantManager $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->tenancy->installed()) {
            return $next($request);
        }
        $tenant = $this->tenancy->findByDomain($request->getHost());

        if (! $tenant) {
            abort(response()->view('tenancy.unknown', ['host' => $request->getHost()], 404));
        }
        if ($tenant->status !== 'active') {
            if ($request->is('webhooks/*', 'api/*')) {
                abort(503, 'Site not available');
            }
            abort(response()->view('tenancy.suspended', ['tenant' => $tenant], 503));
        }
        $this->tenancy->initialize($tenant);

        return $next($request);
    }
}
