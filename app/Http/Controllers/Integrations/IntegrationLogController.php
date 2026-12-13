<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Integrations\IntegrationManager;
use App\Jobs\ProcessWebhookEvent;
use App\Models\IntegrationLog;
use App\Models\WebhookEvent;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IntegrationLogController extends Controller
{
    public function __construct(private IntegrationManager $integrations) {}

    public function index(): View
    {
        return view('integrations.logs', ['connectors' => $this->connectorOptions()]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = IntegrationLog::query()
            ->when($request->input('integration'), fn (Builder $q, $v) => $q->where('integration', $v))
            ->when($request->input('status'), fn (Builder $q, $v) => $q->where('status', $v))
            ->when($request->input('direction'), fn (Builder $q, $v) => $q->where('direction', $v));

        return DataTable::respond($request, $query, [
            'when'        => ['order' => 'created_at'],
            'integration' => ['search' => ['integration'], 'order' => 'integration'],
            'operation'   => ['search' => ['operation', 'correlation_id'], 'order' => 'operation'],
            'status'      => ['order' => 'status'],
            'http'        => ['order' => 'http_status'],
            'duration'    => ['order' => 'duration_ms'],
            'error'       => ['search' => ['error']],
        ], fn (IntegrationLog $log) => [
            'when'        => e(local_datetime($log->created_at)),
            'integration' => e(config("integrations.connectors.{$log->integration}.label", $log->integration)),
            'operation'   => '<span class="mono">' . e($log->operation) . '</span> <span class="badge">' . e($log->direction) . '</span>' . ($log->environment ? ' <span class="badge">' . e($log->environment) . '</span>' : ''),
            'status'      => '<span class="badge badge-' . ($log->status === 'success' ? 'success' : 'danger') . '">' . e(ucfirst($log->status)) . '</span>',
            'http'        => e($log->http_status ?? '—'),
            'duration'    => $log->duration_ms !== null ? e($log->duration_ms . ' ms') : '—',
            'error'       => e(\Illuminate\Support\Str::limit($log->error ?? '', 90)),
            'actions'     => '<a href="' . e(route('integrations.logs.show', $log)) . '" class="btn btn-secondary btn-sm">View</a>',
        ], fn (Builder $q) => $q->orderByDesc('created_at'));
    }

    public function show(IntegrationLog $log): View
    {
        return view('integrations.log-show', ['log' => $log]);
    }

    public function webhooks(): View
    {
        return view('integrations.webhooks', ['connectors' => $this->connectorOptions()]);
    }

    public function webhookData(Request $request): JsonResponse
    {
        $query = WebhookEvent::query()
            ->when($request->input('integration'), fn (Builder $q, $v) => $q->where('integration', $v))
            ->when($request->input('status'), fn (Builder $q, $v) => $q->where('status', $v));

        $tones = ['processed' => 'success', 'failed' => 'danger', 'received' => 'warning', 'stored' => 'info'];

        return DataTable::respond($request, $query, [
            'when'        => ['order' => 'received_at'],
            'integration' => ['search' => ['integration'], 'order' => 'integration'],
            'event'       => ['search' => ['event', 'external_id'], 'order' => 'event'],
            'status'      => ['order' => 'status'],
            'attempts'    => ['order' => 'attempts'],
        ], fn (WebhookEvent $e) => [
            'when'        => e(local_datetime($e->received_at)),
            'integration' => e(config("integrations.connectors.{$e->integration}.label", $e->integration)),
            'event'       => '<span class="mono">' . e($e->event ?: 'default') . '</span><div class="muted small mono">' . e(\Illuminate\Support\Str::limit($e->external_id, 40)) . '</div>',
            'status'      => '<span class="badge badge-' . ($tones[$e->status] ?? 'neutral') . '">' . e(ucfirst($e->status)) . '</span>'
                . ($e->error ? '<div class="muted small">' . e(\Illuminate\Support\Str::limit($e->error, 80)) . '</div>' : ''),
            'attempts'    => e($e->attempts),
            'actions'     => view('integrations.partials.webhook-actions', ['event' => $e])->render(),
        ], fn (Builder $q) => $q->orderByDesc('received_at'));
    }

    public function showWebhook(WebhookEvent $event): View
    {
        return view('integrations.webhook-show', ['event' => $event]);
    }

    public function reprocess(WebhookEvent $event): RedirectResponse
    {
        abort_if($event->status === 'processed', 422, 'Already processed.');

        $event->update(['status' => 'received', 'error' => null]);
        ProcessWebhookEvent::dispatch($event->getKey());
        audit('integration.webhook_reprocessed', "Re-queued {$event->integration} webhook {$event->external_id}", ['type' => 'webhook_event', 'id' => $event->getKey(), 'label' => $event->integration]);

        return back()->with('status', 'Webhook queued for processing.');
    }

    private function connectorOptions(): array
    {
        return collect(config('integrations.connectors'))->map(fn ($c) => $c['label'])->put('api', 'REST API (inbound)')->all();
    }
}
