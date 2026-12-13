<?php

namespace App\Integrations\Drivers\Sms;

use App\Integrations\Contracts\SmsGateway;
use App\Integrations\Drivers\Driver;
use App\Integrations\Support\Phone;
use App\Integrations\Support\Result;

class AfricasTalkingSms extends Driver implements SmsGateway
{
    private const OK_CODES = [100, 101, 102]; // Processed, Sent, Queued

    public function send(string $to, string $message): Result
    {
        $payload = [
            'username' => $this->integration->setting('username'),
            'to'       => '+' . ltrim($to, '+'),
            'message'  => $message,
        ];
        if ($from = $this->integration->setting('sender_id')) {
            $payload['from'] = $from;
        }

        $response  = $this->http->send($this->integration, 'sms.send', 'POST', $this->base() . '/version1/messaging', [
            'form'    => $payload,
            'headers' => ['apiKey' => (string) $this->integration->setting('api_key')],
        ]);
        $recipient = $response->json('SMSMessageData.Recipients.0');

        if ($response->successful() && $recipient && in_array((int) ($recipient['statusCode'] ?? 0), self::OK_CODES, true)) {
            return Result::ok($recipient['status'] ?? 'Sent', $recipient['messageId'] ?? null, ['cost' => $recipient['cost'] ?? null]);
        }

        return Result::fail($recipient['status'] ?? $response->json('SMSMessageData.Message') ?? ('HTTP ' . $response->status() . ' ' . $response->body()));
    }

    public function test(array $input = []): Result
    {
        $to = Phone::normalize($input['phone'] ?? null);
        if (! $to) {
            return Result::fail('Enter a valid phone number to receive the test SMS.');
        }

        return $this->send($to, 'Test message from ' . config('app.name') . '. SMS is configured correctly.');
    }

    private function base(): string
    {
        return $this->integration->isLive() ? 'https://api.africastalking.com' : 'https://api.sandbox.africastalking.com';
    }
}
