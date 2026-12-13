<?php

namespace App\Console\Commands;

use App\Models\WebhookEvent;
use App\Services\Crm\ThreadService;
use Illuminate\Console\Command;

/** One-off after Patch 4: WhatsApp messages received before the thread existed (kept as "stored" webhooks) go into the threads. */
class ImportStoredMessages extends Command
{
    protected $signature = 'conversations:import-stored';

    protected $description = 'Put earlier inbound WhatsApp messages into customer threads';

    public function handle(ThreadService $thread): int
    {
        $n = 0;
        WebhookEvent::where('integration', 'whatsapp')->where('status', 'stored')->orderBy('received_at')->lazyById(200)
            ->each(function (WebhookEvent $e) use ($thread, &$n) {
                $n += $thread->ingestWhatsAppPayload($e->payload ?? [], $e->getKey());
                $e->update(['status' => 'processed', 'processed_at' => now()]);
            });
        $this->info("{$n} message(s) imported.");

        return self::SUCCESS;
    }
}
