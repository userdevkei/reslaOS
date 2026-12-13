<?php

namespace App\Tenancy;

use App\Models\Central\Tenant;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/**
 * Queue integration: every job remembers the tenant it was dispatched for (payload "tenant_id");
 * the worker switches to that tenant before handling it and back afterwards.
 * Synchronous jobs (dispatchSync / sync driver) already run inside the right tenant and are left alone.
 */
class TenancyHooks
{
    public static function boot(): void
    {
        if (! config('tenancy.enabled')) {
            return;
        }
        app(TenantManager::class);   // capture the .env baseline (mail, cache, files) before anything reconfigures it

        Queue::createPayloadUsing(fn () => ['tenant_id' => app(TenantManager::class)->current()?->id]);

        Event::listen(JobProcessing::class, function (JobProcessing $e) {
            if ($e->connectionName === 'sync') {
                return;
            }
            $id = $e->job->payload()['tenant_id'] ?? null;
            $tm = app(TenantManager::class);
            if (! $id) {
                $tm->end();           // dispatched outside any tenant (e.g. central maintenance) → landlord/base DB

                return;
            }
            $tenant = Tenant::with('domains')->find($id);
            if (! $tenant || ! in_array($tenant->status, ['active', 'provisioning'], true)) {
                // Tenant removed or suspended: drop the job instead of running it against the wrong database.
                $e->job->delete();
                throw new \RuntimeException('Job skipped: tenant ' . $id . ' is ' . ($tenant?->status ?? 'missing') . '.');
            }
            $tm->initialize($tenant, true);
        });

        $end = function ($e) {
            if (($e->connectionName ?? null) !== 'sync') {
                app(TenantManager::class)->end();
            }
        };
        Event::listen(JobProcessed::class, $end);
        Event::listen(JobFailed::class, $end);
        Event::listen(JobExceptionOccurred::class, $end);
    }
}
