<?php

namespace App\Jobs;

use App\Models\WebhookEvent;
use App\Services\Messaging\MessageSender;
use App\Services\Payments\MpesaService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Applies a stored webhook to the business data. Safe to run more than once (handlers are idempotent). */
class ProcessWebhookEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [10, 60, 300, 900];

    public function __construct(public string $eventId) {}

    public function handle(MpesaService $mpesa, MessageSender $messages): void
    {
        $event = WebhookEvent::find($this->eventId);
        if (! $event || $event->status === 'processed') {
            return;
        }

        $payload = $event->payload ?? [];
        $status  = 'processed';

        switch ("{$event->integration}:{$event->event}") {
            case 'daraja:stk':
                $mpesa->handleStkCallback($payload);
                break;

            case 'daraja:c2b-confirm':
                $mpesa->handleC2bConfirmation($payload);
                break;

            case 'sms:delivery':
                $messages->applyStatus('sms', $payload['id'] ?? null, $payload['status'] ?? null, $payload['failureReason'] ?? null);
                break;

            case 'whatsapp:':
                $inbound = false;
                foreach ($payload['entry'] ?? [] as $entry) {
                    foreach ($entry['changes'] ?? [] as $change) {
                        foreach ($change['value']['statuses'] ?? [] as $s) {
                            $messages->applyStatus('whatsapp', $s['id'] ?? null, $s['status'] ?? null, $s['errors'][0]['title'] ?? null);
                        }
                        $inbound = $inbound || ! empty($change['value']['messages']);
                    }
                }
                // Messages to an employee's own company number (coexistence) are captured against that employee;
                // the shared company number keeps the normal inbound flow (M016).
                $staff = app(\App\Services\Comms\WhatsAppCapture::class);
                $staff->handle($payload);
                if ($inbound) {
                    app(\App\Services\Crm\ThreadService::class)->ingestWhatsAppPayload($staff->withoutStaffNumbers($payload), $event->getKey());
                }
                break;

            case 'email:brevo':
                app(\App\Services\Messaging\BrevoEvents::class)->email($payload);
                break;

            case 'sms:brevo':
                app(\App\Services\Messaging\BrevoEvents::class)->sms($payload);
                break;

            case 'sms:inbound':
                // Africa's Talking incoming message callback: from, to, text, id, date.
                if (filled($payload['from'] ?? null)) {
                    app(\App\Services\Crm\ThreadService::class)->ingestInbound('sms', (string) $payload['from'], $payload['text'] ?? '', $payload['id'] ?? null, $event->getKey(),
                        isset($payload['date']) ? \Illuminate\Support\Carbon::parse($payload['date']) : null);
                }
                break;

            default:
                $status = 'stored';
        }

        $event->update(['status' => $status, 'attempts' => $event->attempts + 1, 'processed_at' => now(), 'error' => null]);
    }

    public function failed(Throwable $e): void
    {
        WebhookEvent::whereKey($this->eventId)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
    }
}
