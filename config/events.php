<?php

/*
 | FND-03 event bus (transactional outbox). Events are written in the same DB transaction as the change and
 | delivered by `php artisan outbox:work` (scheduled every minute). Keys may use wildcards: "purchase_order.*", "*".
 | Handlers implement App\Events\Handlers\OutboxHandler. Add channel integrations (webhooks to partners, SMS to
 | customers, accounting postings…) here as new handlers — the business code that raises the event never changes.
 |
 | Events raised so far:
 |   purchase_order.submitted|approved|returned|cancelled|closed|partially_received|received
 |   stock_document.posted|returned|cancelled   transfer.dispatched|received|received_short
 |   stock.reserved|released|reservation_expired|issued   supersession.verified
 |   workflow.<definition>.<transition> (or the definition's "event" prefix), workflow.<definition>.level_approved
 */
return [

    'handlers' => [
        '*' => [App\Events\Handlers\LogEvent::class],
    ],

    'max_attempts' => 8,          // then the event becomes a dead letter (Administration → Event queue)
    'batch'        => 100,        // events per worker run
    'log_channel'  => env('EVENTS_LOG_CHANNEL', 'stack'),
];
