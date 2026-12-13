<?php

namespace App\Integrations\Drivers\Voice;

use App\Integrations\Contracts\VoiceCalls;
use App\Integrations\Drivers\Driver;
use App\Integrations\Support\Result;
use App\Integrations\Support\Phone;

/**
 * Africa's Talking Voice. Click-to-call: POST /call rings the employee from the voice number; when they answer, AT
 * POSTs the callback (isActive=1) and the XML we return <Dial>s the customer. The final callback (isActive=0)
 * carries duration, cost and recording URL.
 */
class AfricasTalkingVoice extends Driver implements VoiceCalls
{
    public function call(string $agentPhone, string $clientRequestId): array
    {
        $r = $this->http->send($this->integration, 'voice.call', 'POST', $this->base() . '/call', [
            'headers' => ['apiKey' => (string) $this->integration->setting('api_key'), 'Accept' => 'application/json'],
            'form' => ['username' => (string) $this->integration->setting('username'), 'from' => $this->virtualNumber(),
                'to' => self::e164($agentPhone) ?? $agentPhone, 'clientRequestId' => $clientRequestId],
            'retries' => 0,
        ]);
        $entry = $r->json('entries.0', []);
        $ok = $r->successful() && in_array(strtolower((string) ($entry['status'] ?? '')), ['queued', 'success'], true);

        return ['ok' => $ok, 'session_id' => $entry['sessionId'] ?? null,
            'error' => $ok ? null : ($entry['status'] ?? $r->json('errorMessage') ?? 'HTTP ' . $r->status())];
    }

    public function dialXml(array $phones, bool $record): string
    {
        $list = implode(',', array_filter(array_map(fn ($p) => self::e164($p), $phones)));

        return '<?xml version="1.0" encoding="UTF-8"?><Response>'
            . ($list === '' ? '<Say>Sorry, we cannot connect your call right now.</Say>'
                : '<Dial phoneNumbers="' . e($list) . '" record="' . ($record ? 'true' : 'false') . '" sequential="true" callerId="' . e($this->virtualNumber()) . '"/>')
            . '</Response>';
    }

    public function virtualNumber(): string
    {
        return (string) (self::e164((string) $this->integration->setting('virtual_number')) ?? $this->integration->setting('virtual_number'));
    }

    public function test(array $input = []): Result
    {
        return filled($this->integration->setting('api_key')) && filled($this->integration->setting('virtual_number'))
            ? Result::ok("Ready: calls go out from {$this->virtualNumber()}. Set the callback URL shown here on that number in the Africa's Talking dashboard, then try Call on a thread.")
            : Result::fail('Enter the username, API key and voice number.');
    }

    public static function e164(?string $phone): ?string
    {
        $n = Phone::normalize($phone);

        return $n ? '+' . $n : null;
    }

    private function base(): string
    {
        return $this->integration->isLive() ? 'https://voice.africastalking.com' : 'https://voice.sandbox.africastalking.com';
    }
}
