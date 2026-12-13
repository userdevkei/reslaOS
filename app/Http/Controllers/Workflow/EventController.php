<?php

namespace App\Http\Controllers\Workflow;

use App\Http\Controllers\Controller;
use App\Models\OutboxEvent;
use App\Services\Workflow\EventBus;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Administration → Event queue: outbox events, their deliveries, dead letters, retry. */
class EventController extends Controller
{
    public function index(): View
    {
        return view('events.index', [
            'counts' => OutboxEvent::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = OutboxEvent::query()->withCount('deliveries')
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('event'), fn ($q, $e) => $q->where('event', 'like', $e . '%'));
        $canManage = Gate::allows('events.manage');

        return DataTable::respond($request, $query, [
            'event'    => ['search' => ['event', 'aggregate_id', 'id'], 'order' => 'event'],
            'subject'  => [],
            'created'  => ['order' => 'created_at'],
            'attempts' => ['order' => 'attempts'],
            'status'   => ['order' => 'status'],
        ], fn (OutboxEvent $e) => [
            'event'    => '<a href="' . route('events.show', $e) . '" class="mono strong">' . e($e->event) . '</a><div class="muted small mono">' . e($e->id) . '</div>',
            'subject'  => e($e->payload['label'] ?? ($e->aggregate_type ? class_basename($e->aggregate_type) . ' ' . $e->aggregate_id : '—')),
            'created'  => e(local_datetime($e->created_at)) . ($e->processed_at ? '<div class="muted small">delivered ' . e(local_datetime($e->processed_at)) . '</div>' : ''),
            'attempts' => e($e->attempts),
            'status'   => $e->statusBadge() . ($e->last_error ? '<div class="small text-danger">' . e(\Illuminate\Support\Str::limit($e->last_error, 120)) . '</div>' : ''),
            'actions'  => '<div class="actions">'
                . ($canManage && in_array($e->status, ['failed', 'dead'], true)
                    ? '<form method="POST" action="' . route('events.retry', $e) . '">' . csrf_field() . '<button type="submit" class="btn btn-secondary btn-sm">Retry</button></form>' : '')
                . '<a href="' . route('events.show', $e) . '" class="btn btn-ghost btn-sm">View</a></div>',
        ], fn (Builder $q) => $q->orderByDesc('created_at'));
    }

    public function show(OutboxEvent $event, EventBus $bus): View
    {
        return view('events.show', ['event' => $event->load('deliveries'), 'handlers' => $bus->handlersFor($event->event)]);
    }

    public function retry(OutboxEvent $event, EventBus $bus): RedirectResponse
    {
        $bus->retry($event);
        audit('updated', "Event {$event->event} ({$event->id}) queued for retry", null, [], [], ['event_id' => $event->id]);

        return back()->with('status', 'Queued for retry — the worker picks it up within a minute.');
    }

    public function retryDead(EventBus $bus): RedirectResponse
    {
        $n = 0;
        OutboxEvent::where('status', 'dead')->limit(1000)->get()->each(function ($e) use ($bus, &$n) { $bus->retry($e); $n++; });
        audit('updated', "Re-queued {$n} dead-letter events", null);

        return back()->with('status', "{$n} dead-letter events queued for retry.");
    }
}
