<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Integrations\Contracts\WhatsAppChannel;
use App\Integrations\IntegrationManager;
use App\Integrations\Support\IntegrationHttp;
use App\Integrations\Support\Redactor;
use App\Jobs\ProcessWebhookEvent;
use App\Models\Integration;
use App\Models\WebhookEvent;
use App\Services\Payments\MpesaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Inbound provider callbacks: /webhooks/{integration}/{token}/{event?}
 *
 * Session-less (routes/webhooks.php), no CSRF. Protection:
 *  - secret token in the path (per connector, rotatable)  — all providers
 *  - HMAC signature (X-Hub-Signature-256)                 — WhatsApp
 *  - unique (integration, external_id)                    — replays/duplicates are acknowledged but not re-applied
 * Events are stored first, then processed by a queued job, so the provider gets a fast 200.
 */
class WebhookController extends Controller
{
    public function __construct(private IntegrationManager $integrations, private IntegrationHttp $http) {}

    /** Meta's one-time subscription check (GET with hub.mode/hub.verify_token/hub.challenge). */
    public function verify(Request $request, string $integration, string $token): Response
    {
        $connector = $this->connector($integration, $token);

        // PHP turns "hub.mode" into "hub_mode" when parsing query strings.
        if ($integration === 'whatsapp'
            && $request->query('hub_mode') === 'subscribe'
            && hash_equals((string) $connector->setting('verify_token'), (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        abort(403);
    }

    public function receive(Request $request, string $integration, string $token, ?string $event = null): JsonResponse|Response
    {
        $connector = $this->connector($integration, $token);
        $raw       = $request->getContent();
        $payload   = $request->isJson() ? ($request->json()->all() ?: []) : $request->post();

        $signatureValid = null;
        if ($integration === 'whatsapp') {
            /** @var WhatsAppChannel $channel */
            $channel        = $this->integrations->instantiate($connector);
            $signatureValid = $channel->verifySignature($raw, $request->header('X-Hub-Signature-256'));
            if (! $signatureValid) {
                $this->logInbound($connector, $event, 'failed', 401, $raw, 'Invalid signature');
                abort(401, 'Invalid signature');
            }
        }

        $stored = WebhookEvent::createOrFirst(
            ['integration' => $integration, 'external_id' => $this->externalId($integration, $event, $payload, $raw)],
            [
                'event'           => $event,
                'payload'         => $payload,
                'raw_body'        => mb_substr($raw, 0, 200000),
                'headers'         => collect($request->headers->all())->only(['content-type', 'user-agent', 'x-forwarded-for'])->all(),
                'signature_valid' => $signatureValid,
                'status'          => 'received',
                'ip_address'      => $request->ip(),
                'received_at'     => now(),
            ],
        );

        $duplicate = ! $stored->wasRecentlyCreated;
        $this->logInbound($connector, $event, 'success', 200, $raw, $duplicate ? 'Duplicate delivery (ignored)' : null);

        // Daraja validation must be answered synchronously (accept/reject the payment).
        if ($integration === 'daraja' && $event === 'c2b-validate') {
            $answer = app(MpesaService::class)->validateC2b($payload);
            $stored->update(['status' => 'processed', 'processed_at' => now()]);

            return response()->json($answer);
        }

        // Voice callbacks must be answered synchronously with call-control XML (who to dial).
        if ($integration === 'voice') {
            $xml = app(\App\Services\Comms\CallService::class)->callback($payload);
            $stored->update(['status' => 'processed', 'processed_at' => now()]);

            return $xml !== '' ? response($xml, 200, ['Content-Type' => 'application/xml']) : response('', 200);
        }

        if (! $duplicate) {
            ProcessWebhookEvent::dispatch($stored->getKey());
        }

        return match ($integration) {
            'daraja'   => response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']),
            'whatsapp' => response('EVENT_RECEIVED', 200),
            default    => response()->json(['received' => true]),
        };
    }

    /* ------------------------------------------------------------------ */

    private function connector(string $integration, string $token): Integration
    {
        abort_unless(in_array($integration, $this->integrations->keys(), true), 404);

        $connector = $this->integrations->get($integration);
        abort_unless(hash_equals($connector->webhook_token, $token), 404);  // don't reveal that the connector exists
        abort_unless($connector->enabled, 503, 'Integration disabled');

        return $connector;
    }

    /** Provider id when there is one, otherwise a hash of the exact body (identical redelivery = same id). */
    private function externalId(string $integration, ?string $event, array $payload, string $raw): string
    {
        $id = match ("{$integration}:{$event}") {
            'daraja:stk'          => $payload['Body']['stkCallback']['CheckoutRequestID'] ?? null,
            'daraja:c2b-confirm'  => isset($payload['TransID']) ? 'c:' . $payload['TransID'] : null,
            'daraja:c2b-validate' => isset($payload['TransID']) ? 'v:' . $payload['TransID'] : null,
            'sms:delivery'        => isset($payload['id']) ? $payload['id'] . ':' . ($payload['status'] ?? '') : null,
            // Brevo: one event per (message, event type); a batch (JSON list) falls back to the body hash.
            'email:brevo'         => isset($payload['event']) ? 'b:' . trim((string) ($payload['message-id'] ?? $payload['id'] ?? ''), '<>') . ':' . $payload['event'] . ':' . ($payload['email'] ?? '') . ':' . ($payload['ts_event'] ?? $payload['ts'] ?? '') : null,
            'sms:brevo'           => isset($payload['msg_status']) ? 'b:' . ($payload['messageId'] ?? '') . ':' . $payload['msg_status'] . ':' . ($payload['ts_event'] ?? '') : null,
            default               => null,
        };

        return mb_substr((string) ($id ?: 'h:' . hash('sha256', $raw)), 0, 191);
    }

    private function logInbound(Integration $connector, ?string $event, string $status, int $http, string $raw, ?string $note): void
    {
        $this->http->log($connector, 'webhook.' . ($event ?: 'default'), [
            'direction'   => 'inbound',
            'status'      => $status,
            'http_status' => $http,
            'method'      => 'POST',
            'request'     => Redactor::text($raw),
            'error'       => $note,
        ]);
    }
}
