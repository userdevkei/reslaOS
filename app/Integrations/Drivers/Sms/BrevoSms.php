<?php

namespace App\Integrations\Drivers\Sms;

use App\Integrations\Contracts\SmsGateway;
use App\Integrations\Drivers\Driver;
use App\Integrations\Support\Brevo;
use App\Integrations\Support\Phone;
use App\Integrations\Support\Result;

/** Brevo transactional SMS: POST /v3/transactionalSMS/send. Delivery events come back on the "brevo" webhook. */
class BrevoSms extends Driver implements SmsGateway
{
    /** GSM 03.38 basic set + extension; anything else needs unicode (70 chars a part instead of 160). */
    private const GSM = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà^{}\\[~]|€";

    public function send(string $to, string $message): Result
    {
        if ($problem = Brevo::keyProblem((string) $this->integration->setting('api_key'))) {
            return Result::fail($problem);
        }
        $payload = array_filter([
            'sender'             => mb_substr((string) $this->integration->setting('sender'), 0, 15),
            'recipient'          => ltrim($to, '+'),
            'content'            => $message,
            'type'               => 'transactional',   // never put STOP text in it: Brevo would switch it to marketing
            'tag'                => 'resla',
            'unicodeEnabled'     => $this->needsUnicode($message) ?: null,
            'organisationPrefix' => $this->integration->setting('organisation_prefix') ?: null,
            'webUrl'             => $this->callbackUrl(),
        ], fn ($v) => $v !== null && $v !== '');

        $r = $this->http->send($this->integration, 'sms.send', 'POST', Brevo::BASE . '/transactionalSMS/send', [
            'json' => $payload, 'headers' => Brevo::headers((string) $this->integration->setting('api_key')),
        ]);

        if ($r->successful() && $r->json('messageId')) {
            return Result::ok('Sent', (string) $r->json('messageId'));
        }

        return Result::fail(Brevo::error($r->json(), $r->status(), $r->body()));
    }

    public function test(array $input = []): Result
    {
        if ($problem = Brevo::keyProblem((string) $this->integration->setting('api_key'))) {
            return Result::fail($problem);
        }
        $account = Brevo::account($this->integration, $this->http);
        if (! $account->ok) {
            return $account;
        }
        $to = Phone::normalize($input['phone'] ?? null);
        if (! $to) {
            return Result::ok('API key works (' . $account->message . '). Enter a phone number to send a test SMS.');
        }
        if ((float) ($account->data['sms_credits'] ?? 0) <= 0) {
            return Result::fail('API key works, but the Brevo account has no SMS credits. Buy SMS credits in Brevo first.');
        }
        $sent = $this->send($to, 'Test message from ' . config('app.name') . '. SMS is configured correctly.');

        return $sent->ok ? Result::ok('Test SMS sent to +' . $to . ' (Brevo id ' . $sent->id . '). ' . $account->message, $sent->id) : $sent;
    }

    private function needsUnicode(string $text): bool
    {
        foreach (mb_str_split($text) as $ch) {
            if (! str_contains(self::GSM, $ch)) {
                return true;
            }
        }

        return false;
    }

    /** Only a public HTTPS URL is useful to Brevo; on a local copy delivery reports are skipped. */
    private function callbackUrl(): ?string
    {
        $url = $this->integration->webhookUrl('brevo');
        $host = (string) parse_url($url, PHP_URL_HOST);

        return str_starts_with($url, 'https://') && ! preg_match('/(localhost|\.test|\.local|^127\.|^10\.|^192\.168\.)/', $host) ? $url : null;
    }
}
