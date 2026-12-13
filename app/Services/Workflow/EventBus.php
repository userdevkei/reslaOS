<?php

namespace App\Services\Workflow;

use App\Models\OutboxDelivery;
use App\Models\OutboxEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Transactional outbox (FND-03).
 *   record()  — call inside the same DB transaction as the business change: the event exists if and only if the change does.
 *   process() — worker (scheduled every minute): delivers each event to its handlers (config/events.php).
 *               Each event × handler is tracked, so a retry never repeats a handler that already succeeded.
 *               Failures back off exponentially; after max_attempts the event becomes a dead letter (Admin → Event queue).
 */
class EventBus
{
    public function record(string $event, ?Model $aggregate = null, array $payload = []): OutboxEvent
    {
        return OutboxEvent::create([
            'event'          => $event,
            'aggregate_type' => $aggregate?->getMorphClass(),
            'aggregate_id'   => $aggregate?->getKey(),
            'payload'        => $payload + ['label' => $aggregate && method_exists($aggregate, 'getAuditLabel') ? $aggregate->getAuditLabel() : null],
            'status'         => 'pending',
            'available_at'   => now(),
            'actor_id'       => auth()->id(),
        ]);
    }

    /** @return array{processed:int, done:int, failed:int, dead:int} */
    public function process(int $batch = 50): array
    {
        $stats = ['processed' => 0, 'done' => 0, 'failed' => 0, 'dead' => 0];

        // Claim a batch (reserved_until protects against a second worker and lets crashed claims expire).
        $ids = DB::transaction(function () use ($batch) {
            $ids = OutboxEvent::whereIn('status', ['pending', 'failed'])->where('available_at', '<=', now())
                ->where(fn ($q) => $q->whereNull('reserved_until')->orWhere('reserved_until', '<', now()))
                ->orderBy('created_at')->limit($batch)->lockForUpdate()->pluck('id');
            OutboxEvent::whereIn('id', $ids)->update(['status' => 'processing', 'reserved_until' => now()->addMinutes(5)]);

            return $ids;
        });

        foreach (OutboxEvent::whereIn('id', $ids)->orderBy('created_at')->get() as $event) {
            $stats['processed']++;
            $result = $this->deliver($event);
            $stats[$result]++;
        }

        return $stats;
    }

    /** Run every handler not yet delivered. Returns done | failed | dead. */
    public function deliver(OutboxEvent $event): string
    {
        $handlers = $this->handlersFor($event->event);
        $errors   = [];

        foreach ($handlers as $class) {
            $delivery = OutboxDelivery::firstOrCreate(['event_id' => $event->id, 'handler' => $class], ['status' => 'failed', 'attempts' => 0]);
            if ($delivery->status === 'done') {
                continue;
            }
            try {
                app($class)->handle($event);
                $delivery->forceFill(['status' => 'done', 'attempts' => $delivery->attempts + 1, 'last_error' => null, 'processed_at' => now()])->save();
            } catch (\Throwable $e) {
                report($e);
                $errors[] = class_basename($class) . ': ' . $e->getMessage();
                $delivery->forceFill(['status' => 'failed', 'attempts' => $delivery->attempts + 1, 'last_error' => mb_substr($e->getMessage(), 0, 2000)])->save();
            }
        }

        $attempts = $event->attempts + 1;
        if (! $errors) {
            $event->forceFill(['status' => 'done', 'attempts' => $attempts, 'processed_at' => now(), 'reserved_until' => null, 'last_error' => null])->save();

            return 'done';
        }

        $max  = (int) config('events.max_attempts', 8);
        $dead = $attempts >= $max;
        $event->forceFill([
            'status'         => $dead ? 'dead' : 'failed',
            'attempts'       => $attempts,
            'available_at'   => now()->addSeconds(min(3600, 30 * (2 ** ($attempts - 1)))),  // 30s, 1m, 2m, 4m … max 1h
            'reserved_until' => null,
            'last_error'     => mb_substr(implode("\n", $errors), 0, 4000),
        ])->save();

        if ($dead) {
            app(Notifier::class)->send(app(\App\Services\Access\AccessService::class)->usersWithPermission('events.manage'),
                "Event delivery failed: {$event->event}", "Gave up after {$attempts} attempts. " . implode(' ', $errors),
                route('events.index', ['status' => 'dead']), 'danger', true, 'system');
        }

        return $dead ? 'dead' : 'failed';
    }

    /** Put a dead/failed event back in the queue (Admin → Event queue → Retry). */
    public function retry(OutboxEvent $event): void
    {
        $event->forceFill(['status' => 'pending', 'available_at' => now(), 'reserved_until' => null, 'attempts' => 0])->save();
    }

    /** Handlers for an event name; supports wildcards like "purchase_order.*" and "*". */
    public function handlersFor(string $name): array
    {
        $handlers = [];
        foreach (config('events.handlers', []) as $pattern => $list) {
            if (\Illuminate\Support\Str::is($pattern, $name)) {
                array_push($handlers, ...(array) $list);
            }
        }

        return array_values(array_unique($handlers));
    }
}
