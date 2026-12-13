<?php

namespace App\Integrations\Drivers\Mailbox;

use App\Integrations\Contracts\Mailbox;
use App\Integrations\Drivers\Driver;
use App\Integrations\Exceptions\IntegrationException;
use App\Integrations\Support\Result;
use App\Models\CommChannel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Google Workspace: service account with domain-wide delegation impersonates each mailbox (no user passwords). */
class GmailMailbox extends Driver implements Mailbox
{
    use MailboxSupport;

    private const API = 'https://gmail.googleapis.com/gmail/v1/users/me';
    private const SCOPES = 'https://www.googleapis.com/auth/gmail.readonly https://www.googleapis.com/auth/gmail.send';

    public function test(array $input = []): Result
    {
        $key = $this->key();
        $mb = CommChannel::where('kind', 'mailbox')->where('provider', 'gmail')->where('is_active', true)->first();
        if (! $mb) {
            return Result::ok("Service account {$key['client_email']} loaded. Add a mailbox on an employee to test reading it.");
        }
        Cache::forget($this->cacheKey($mb->address));
        $p = $this->get($mb->address, '/profile');

        return Result::ok("Read {$p['emailAddress']}: " . number_format((int) ($p['messagesTotal'] ?? 0)) . ' messages.');
    }

    public function fetch(CommChannel $mailbox, array $cursor, int $limit = 100): array
    {
        $out = [];
        foreach (['in' => 'in:inbox', 'out' => 'in:sent'] as $dir => $q) {
            $sinceMs = (int) ($cursor[$dir] ?? $this->initialSince()->getTimestampMs());
            $list = $this->get($mailbox->address, '/messages?' . http_build_query(['q' => "{$q} after:" . intdiv($sinceMs, 1000), 'maxResults' => min($limit, 100)]));
            $ids = array_reverse(array_column($list['messages'] ?? [], 'id'));   // API returns newest first
            foreach ($ids as $id) {
                $m = $this->get($mailbox->address, "/messages/{$id}?format=full");
                $ms = (int) ($m['internalDate'] ?? 0);
                if ($ms <= $sinceMs) {
                    continue;
                }
                $h = collect(data_get($m, 'payload.headers', []))->mapWithKeys(fn ($x) => [strtolower($x['name']) => $x['value']]);
                $out[] = [
                    'id' => $m['id'], 'folder' => $dir, 'at' => Carbon::createFromTimestampMs($ms), 'subject' => $h['subject'] ?? null,
                    'from' => $this->addresses($h['from'] ?? '')[0] ?? '', 'to' => $this->addresses($h['to'] ?? ''), 'cc' => $this->addresses($h['cc'] ?? ''),
                    'body' => $this->textOf($m['payload'] ?? []), 'resla_id' => $h['x-resla-id'] ?? null,
                ];
                $cursor[$dir] = max((int) ($cursor[$dir] ?? 0), $ms);
            }
        }
        usort($out, fn ($a, $b) => $a['at'] <=> $b['at']);

        return [$out, $cursor];
    }

    public function send(CommChannel $mailbox, string $to, string $subject, string $body, string $resLaId, ?string $fromName = null): ?string
    {
        $raw = rtrim(strtr(base64_encode($this->mime($mailbox->address, $fromName, $to, $subject, $body, $resLaId)), '+/', '-_'), '=');
        $r = Http::withToken($this->token($mailbox->address))->timeout(30)->post(self::API . '/messages/send', ['raw' => $raw]);
        $this->http->log($this->integration, 'mailbox.send', ['status' => $r->successful() ? 'success' : 'failed', 'http_status' => $r->status(), 'url' => "send {$mailbox->address}"]);
        if (! $r->successful()) {
            throw new IntegrationException('Gmail: ' . ($r->json('error.message') ?? 'HTTP ' . $r->status()));
        }

        return $r->json('id');
    }

    private function textOf(array $part): string
    {
        $find = function (array $p, string $type) use (&$find): ?string {
            if (($p['mimeType'] ?? '') === $type && isset($p['body']['data'])) {
                return base64_decode(strtr($p['body']['data'], '-_', '+/'));
            }
            foreach ($p['parts'] ?? [] as $child) {
                if (($t = $find($child, $type)) !== null) {
                    return $t;
                }
            }

            return null;
        };
        $plain = $find($part, 'text/plain');

        return $plain !== null ? $this->stripQuoted($plain) : $this->plain($find($part, 'text/html'));
    }

    private function addresses(string $header): array
    {
        preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $header, $m);

        return array_values(array_unique(array_map('strtolower', $m[0])));
    }

    private function get(string $user, string $path): array
    {
        $r = Http::withToken($this->token($user))->timeout(40)->get(self::API . $path);
        if (! $r->successful()) {
            $this->http->log($this->integration, 'mailbox.read', ['status' => 'failed', 'http_status' => $r->status(), 'url' => strtok($path, '?'), 'error' => $r->json('error.message')]);
            throw new IntegrationException('Gmail: ' . ($r->json('error.message') ?? 'HTTP ' . $r->status()));
        }

        return $r->json() ?? [];
    }

    /** OAuth2 JWT bearer grant, impersonating $user (domain-wide delegation). */
    private function token(string $user): string
    {
        return Cache::remember($this->cacheKey($user), 3000, function () use ($user) {
            $key = $this->key();
            $b64 = fn ($v) => rtrim(strtr(base64_encode(is_string($v) ? $v : json_encode($v)), '+/', '-_'), '=');
            $now = time();
            $unsigned = $b64(['alg' => 'RS256', 'typ' => 'JWT']) . '.' . $b64(['iss' => $key['client_email'], 'sub' => $user, 'scope' => self::SCOPES,
                'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600]);
            if (! openssl_sign($unsigned, $sig, $key['private_key'], 'sha256WithRSAEncryption')) {
                throw new IntegrationException('Could not sign with the service account key.');
            }
            $r = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $unsigned . '.' . $b64($sig),
            ]);
            $this->http->log($this->integration, 'mailbox.token', ['status' => $r->successful() ? 'success' : 'failed', 'http_status' => $r->status(), 'error' => $r->json('error_description')]);

            return $r->json('access_token') ?? throw new IntegrationException("Google sign-in for {$user} failed: " . ($r->json('error_description') ?? $r->json('error') ?? 'HTTP ' . $r->status()) . ' — check domain-wide delegation scopes.');
        });
    }

    private function key(): array
    {
        $key = json_decode((string) $this->integration->setting('service_account'), true);
        if (! is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
            throw new IntegrationException('Paste the full service account JSON key on the Staff mailboxes connector.');
        }

        return $key;
    }

    private function cacheKey(string $user): string
    {
        return 'mailbox.gmail.' . $this->integration->getKey() . '.' . sha1($user) . '.' . $this->integration->updated_at?->timestamp;
    }
}
