<?php

namespace App\Events\Handlers;

use App\Models\OutboxEvent;
use Illuminate\Support\Facades\Log;

/** Writes every business event to the "events" log channel (structured JSON) — the audit trail of the event bus. */
class LogEvent implements OutboxHandler
{
    public function handle(OutboxEvent $event): void
    {
        Log::channel(config('events.log_channel', 'stack'))->info('event.' . $event->event, [
            'event_id'  => $event->id,
            'aggregate' => $event->aggregate_type ? class_basename($event->aggregate_type) . ':' . $event->aggregate_id : null,
            'payload'   => $event->payload,
            'actor_id'  => $event->actor_id,
            'occurred'  => $event->created_at?->toIso8601String(),
        ]);
    }
}
