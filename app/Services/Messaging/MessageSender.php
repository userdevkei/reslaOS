<?php

namespace App\Services\Messaging;

use App\Integrations\IntegrationManager;
use App\Integrations\Support\Phone;
use App\Integrations\Support\Result;
use App\Models\ApiClient;
use App\Models\OutboundMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Sends SMS / WhatsApp through the configured connector and records every message
 * (outbound_messages) so delivery reports can update it and M016 can show it in the customer thread.
 */
class MessageSender
{
    public function __construct(private IntegrationManager $integrations) {}

    public function sms(string $to, string $body, ?Model $related = null, ?User $by = null, ?ApiClient $client = null): OutboundMessage
    {
        return $this->dispatch('sms', $to, $body, null, $related, $by, $client,
            fn (string $msisdn) => $this->integrations->sms()->send($msisdn, $body));
    }

    /** $fromPhoneNumberId: send from an employee's own company number (coexistence) instead of the default number. */
    public function whatsappText(string $to, string $body, ?Model $related = null, ?User $by = null, ?ApiClient $client = null, ?string $fromPhoneNumberId = null): OutboundMessage
    {
        return $this->dispatch('whatsapp', $to, $body, null, $related, $by, $client, function (string $msisdn) use ($body, $fromPhoneNumberId) {
            $wa = $this->integrations->whatsapp();
            if ($fromPhoneNumberId && method_exists($wa, 'fromNumber')) {
                $wa = $wa->fromNumber($fromPhoneNumberId);
            }

            return $wa->sendText($msisdn, $body);
        });
    }

    public function whatsappTemplate(string $to, string $template, string $language = 'en', array $components = [], ?Model $related = null, ?User $by = null, ?ApiClient $client = null): OutboundMessage
    {
        return $this->dispatch('whatsapp', $to, null, $template, $related, $by, $client,
            fn (string $msisdn) => $this->integrations->whatsapp()->sendTemplate($msisdn, $template, $language, $components));
    }

    /** Delivery/read receipts from webhooks. Never moves a message backwards (read → delivered). */
    public function applyStatus(string $channel, ?string $providerId, ?string $providerStatus, ?string $error = null): void
    {
        if (! $providerId || ! $providerStatus) {
            return;
        }

        $status = match (strtolower($providerStatus)) {
            'success', 'delivered'                         => 'delivered',
            'read', 'replied'                              => 'read',
            'sent', 'submitted', 'buffered', 'accepted'    => 'sent',
            'failed', 'rejected', 'undelivered', 'expired',
            'hard_bounce', 'rej', 'bl', 'blacklisted', 'skip' => 'failed',   // Brevo msg_status values
            default                                        => null,          // soft_bounce: Brevo retries, keep "sent"
        };
        if (! $status) {
            return;
        }

        $rank    = ['sending' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];
        $message = OutboundMessage::where('channel', $channel)->where('provider_message_id', $providerId)->first();

        if ($message && ($rank[$status] ?? 0) > ($rank[$message->status] ?? 0)) {
            $message->update(['status' => $status, 'error' => $error ? mb_substr($error, 0, 1000) : $message->error]);
        }
    }

    private function dispatch(string $channel, string $to, ?string $body, ?string $template, ?Model $related, ?User $by, ?ApiClient $client, callable $send): OutboundMessage
    {
        $msisdn = Phone::normalize($to);
        if (! $msisdn) {
            throw ValidationException::withMessages(['to' => 'Enter a valid phone number (07… or +country code).']);
        }

        $integration = $this->integrations->get($channel);

        $message = OutboundMessage::create([
            'channel'       => $channel,
            'recipient'     => $msisdn,
            'body'          => $body,
            'template'      => $template,
            'status'        => 'sending',
            'driver'        => $integration->driver,
            'environment'   => $integration->isMock() ? 'mock' : $integration->environment,
            'related_type'  => $related?->getMorphClass(),
            'related_id'    => $related?->getKey(),
            'sent_by'       => $by?->getKey(),
            'api_client_id' => $client?->getKey(),
        ]);
        app(\App\Services\Crm\ThreadService::class)->recordOutbound($message);   // M016: every message shows in the customer thread

        try {
            /** @var Result $result */
            $result = $send($msisdn);
        } catch (Throwable $e) {
            $message->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
            throw $e;
        }

        $message->update($result->ok
            ? ['status' => 'sent', 'provider_message_id' => $result->id]
            : ['status' => 'failed', 'error' => mb_substr($result->message, 0, 1000)]);

        return $message;
    }
}
