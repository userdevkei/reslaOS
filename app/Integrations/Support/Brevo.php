<?php

namespace App\Integrations\Support;

use App\Models\Integration;

/** Shared Brevo bits: base URL, auth header, account check (plan + credits). */
final class Brevo
{
    public const BASE = 'https://api.brevo.com/v3';

    public static function headers(string $apiKey): array
    {
        return ['api-key' => self::cleanKey($apiKey), 'accept' => 'application/json'];
    }

    /** Pasted keys often carry spaces, line breaks or quotes from the copy. */
    public static function cleanKey(string $apiKey): string
    {
        return trim(preg_replace('/\s+/', '', $apiKey), "\"'");
    }

    /** Null when the key looks like a Brevo v3 API key; otherwise what was pasted instead. */
    public static function keyProblem(string $apiKey): ?string
    {
        $k = self::cleanKey($apiKey);

        return match (true) {
            $k === ''                        => 'Brevo: no API key saved.',
            str_starts_with($k, 'xsmtpsib-') => 'Brevo: the saved key is an SMTP key (xsmtpsib-…). Paste the API key from SMTP & API → API keys (starts with xkeysib-).',
            ! str_starts_with($k, 'xkeysib-') => 'Brevo: the saved key does not start with xkeysib- (' . mb_strlen($k) . ' characters) — it may be the MCP key or a partial copy. Paste the API key itself.',
            default                          => null,
        };
    }

    /** GET /account — proves the key works; returns "company · plan · N SMS credits" for the test message. */
    public static function account(Integration $integration, IntegrationHttp $http): Result
    {
        $r = $http->send($integration, 'brevo.account', 'GET', self::BASE . '/account', [
            'headers' => self::headers((string) $integration->setting('api_key')), 'retries' => 1, 'timeout' => 15,
        ]);
        if (! $r->successful()) {
            return Result::fail(self::error($r->json(), $r->status(), $r->body()));
        }
        $plans = collect($r->json('plan', []));
        $sms   = $plans->firstWhere('type', 'sms');
        $email = $plans->first(fn ($p) => ($p['type'] ?? '') !== 'sms');

        return Result::ok(trim(($r->json('companyName') ?: $r->json('email')) . ' · ' . ($email['type'] ?? 'plan')
            . ($email && isset($email['credits']) ? ' · ' . number_format((float) $email['credits']) . ' email credits' : '')
            . ($sms ? ' · ' . number_format((float) ($sms['credits'] ?? 0), 1) . ' SMS credits' : ' · no SMS credits')), null, ['sms_credits' => $sms['credits'] ?? 0]);
    }

    /** Brevo errors are {"code":"unauthorized","message":"Key not found"}. */
    public static function error(?array $json, int $status, string $body = ''): string
    {
        $msg = $json['message'] ?? null;
        $hint = match (true) {
            $status === 401                                      => ' — check the API key (an SMTP key will not work here).',
            $status === 403 && str_contains((string) $msg, 'IP') => ' — Brevo is blocking this server\'s IP: Security → Authorised IPs, or turn the IP restriction off.',
            $status === 402                                      => ' — not enough credits in the Brevo account.',
            default                                              => '',
        };

        return 'Brevo: ' . ($msg ?: ('HTTP ' . $status . ' ' . mb_substr($body, 0, 200))) . $hint;
    }
}
