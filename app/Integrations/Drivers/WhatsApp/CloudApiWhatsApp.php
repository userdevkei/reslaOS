<?php

namespace App\Integrations\Drivers\WhatsApp;

use App\Integrations\Contracts\WhatsAppChannel;
use App\Integrations\Drivers\Driver;
use App\Integrations\Support\Result;

class CloudApiWhatsApp extends Driver implements WhatsAppChannel
{
    private ?string $phoneNumberId = null;

    /** Same app/token, another number on the WhatsApp Business Account (an employee's coexistence number). */
    public function fromNumber(string $phoneNumberId): static
    {
        $clone = clone $this;
        $clone->phoneNumberId = $phoneNumberId;

        return $clone;
    }

    public function sendText(string $to, string $body): Result
    {
        return $this->message('whatsapp.send_text', $to, ['type' => 'text', 'text' => ['preview_url' => false, 'body' => $body]]);
    }

    public function sendTemplate(string $to, string $template, string $language = 'en', array $components = []): Result
    {
        $tpl = ['name' => $template, 'language' => ['code' => $language]];
        if ($components !== []) {
            $tpl['components'] = $components;
        }

        return $this->message('whatsapp.send_template', $to, ['type' => 'template', 'template' => $tpl]);
    }

    /** Meta signs the raw body: X-Hub-Signature-256: sha256=<hmac(app_secret, body)> */
    public function verifySignature(string $rawBody, ?string $signatureHeader): bool
    {
        $secret = (string) $this->integration->setting('app_secret');
        if ($secret === '' || ! $signatureHeader) {
            return false;
        }

        return hash_equals('sha256=' . hash_hmac('sha256', $rawBody, $secret), $signatureHeader);
    }

    /** Reads the phone number record: proves the token and phone number ID without sending anything. */
    public function test(array $input = []): Result
    {
        $response = $this->http->send($this->integration, 'whatsapp.test', 'GET', $this->base() . '/' . $this->integration->setting('phone_number_id'), [
            'token' => (string) $this->integration->setting('access_token'),
            'query' => ['fields' => 'display_phone_number,verified_name,quality_rating'],
        ]);

        return $response->successful()
            ? Result::ok('Connected to ' . $response->json('verified_name') . ' (' . $response->json('display_phone_number') . '), quality ' . $response->json('quality_rating', 'n/a') . '.')
            : Result::fail($response->json('error.message') ?? 'HTTP ' . $response->status());
    }

    private function message(string $operation, string $to, array $content): Result
    {
        $response = $this->http->send($this->integration, $operation, 'POST', $this->base() . '/' . ($this->phoneNumberId ?? $this->integration->setting('phone_number_id')) . '/messages', [
            'token' => (string) $this->integration->setting('access_token'),
            'json'  => ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => ltrim($to, '+')] + $content,
        ]);

        return $response->successful()
            ? Result::ok('Accepted by WhatsApp', $response->json('messages.0.id'))
            : Result::fail($response->json('error.message') ?? 'HTTP ' . $response->status());
    }

    private function base(): string
    {
        return 'https://graph.facebook.com/' . trim((string) $this->integration->setting('graph_version', 'v21.0'), '/');
    }
}
