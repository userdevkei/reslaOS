<?php

namespace App\Events\Handlers;

use App\Models\OutboxEvent;

/**
 * A consumer of outbox events (registered in config/events.php).
 * Each handler is tracked per event and never re-run once it succeeded, but it IS retried after its own
 * failure — write it so a half-finished earlier attempt does no harm (idempotent).
 */
interface OutboxHandler
{
    public function handle(OutboxEvent $event): void;
}
