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

/** Microsoft 365 via Graph, application permissions (client credentials): no per-user passwords. */
class GraphMailbox extends Driver implements Mailbox
{
    use MailboxSupport;

    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    public function test(array $input = []): Result
    {
        Cache::forget($this->cacheKey());
        $this->token();
        $mb = CommChannel::where('kind', 'mailbox')->where('provider', 'graph')->where('is_active', true)->first();
        if (! $mb) {
            return Result::ok('Token issued. Add a mailbox on an employee to test reading it.');
        }
        $r = $this->get("/users/{$mb->address}/mailFolders/inbox?\$select=totalItemCount");

        return Result::ok("Token issued; {$mb->address} inbox has " . ($r['totalItemCount'] ?? '?') . ' messages.');
    }

    public function fetch(CommChannel $mailbox, array $cursor, int $limit = 100): array
    {
        $out = [];
        foreach (['in' => 'inbox', 'out' => 'sentitems'] as $dir => $folder) {
            $since = isset($cursor[$dir]) ? Carbon::parse($cursor[$dir]) : $this->initialSince();
            $field = $dir === 'in' ? 'receivedDateTime' : 'sentDateTime';
            $url = "/users/{$mailbox->address}/mailFolders/{$folder}/messages?\$top=" . min($limit, 100)
                . '&$filter=' . rawurlencode("{$field} gt " . $since->copy()->utc()->format('Y-m-d\TH:i:s\Z'))
                . "&\$orderby={$field}%20asc&\$select=id,subject,from,toRecipients,ccRecipients,receivedDateTime,sentDateTime,body,internetMessageHeaders";
            foreach ($this->get($url, ['Prefer' => 'outlook.body-content-type="text"'])['value'] ?? [] as $m) {
                $at = Carbon::parse($m[$field]);
                $headers = collect($m['internetMessageHeaders'] ?? [])->mapWithKeys(fn ($h) => [strtolower($h['name']) => $h['value']]);
                $out[] = [
                    'id' => $m['id'], 'folder' => $dir, 'at' => $at, 'subject' => $m['subject'] ?? null,
                    'from' => strtolower((string) data_get($m, 'from.emailAddress.address')),
                    'to' => collect($m['toRecipients'] ?? [])->map(fn ($r) => strtolower((string) data_get($r, 'emailAddress.address')))->filter()->values()->all(),
                    'cc' => collect($m['ccRecipients'] ?? [])->map(fn ($r) => strtolower((string) data_get($r, 'emailAddress.address')))->filter()->values()->all(),
                    'body' => $this->stripQuoted((string) data_get($m, 'body.content')), 'resla_id' => $headers['x-resla-id'] ?? null,
                ];
                $cursor[$dir] = $at->toIso8601String();
            }
        }

        return [$out, $cursor];
    }

    public function send(CommChannel $mailbox, string $to, string $subject, string $body, string $resLaId, ?string $fromName = null): ?string
    {
        $r = Http::withToken($this->token())->timeout(30)->post(self::GRAPH . "/users/{$mailbox->address}/sendMail", [
            'message' => ['subject' => $subject, 'body' => ['contentType' => 'Text', 'content' => $body],
                'toRecipients' => [['emailAddress' => ['address' => $to]]],
                'internetMessageHeaders' => [['name' => 'X-RESLA-ID', 'value' => $resLaId]]],
            'saveToSentItems' => true,
        ]);
        $this->http->log($this->integration, 'mailbox.send', ['status' => $r->successful() ? 'success' : 'failed', 'http_status' => $r->status(), 'url' => "sendMail {$mailbox->address}"]);
        if (! $r->successful()) {
            throw new IntegrationException('Microsoft 365: ' . ($r->json('error.message') ?? 'HTTP ' . $r->status()));
        }

        return null;
    }

    private function get(string $path, array $headers = []): array
    {
        $r = Http::withToken($this->token())->withHeaders($headers)->timeout(40)->get(self::GRAPH . $path);
        if (! $r->successful()) {
            $this->http->log($this->integration, 'mailbox.read', ['status' => 'failed', 'http_status' => $r->status(), 'url' => strtok($path, '?'), 'error' => $r->json('error.message')]);
            throw new IntegrationException('Microsoft 365: ' . ($r->json('error.message') ?? 'HTTP ' . $r->status()));
        }

        return $r->json() ?? [];
    }

    private function token(): string
    {
        return Cache::remember($this->cacheKey(), 3000, function () {
            $r = Http::asForm()->timeout(20)->post('https://login.microsoftonline.com/' . $this->integration->setting('tenant_id') . '/oauth2/v2.0/token', [
                'grant_type' => 'client_credentials', 'scope' => 'https://graph.microsoft.com/.default',
                'client_id' => $this->integration->setting('client_id'), 'client_secret' => $this->integration->setting('client_secret'),
            ]);
            $this->http->log($this->integration, 'mailbox.token', ['status' => $r->successful() ? 'success' : 'failed', 'http_status' => $r->status(), 'error' => $r->json('error_description')]);

            return $r->json('access_token') ?? throw new IntegrationException('Microsoft 365 sign-in failed: ' . ($r->json('error_description') ?? 'HTTP ' . $r->status()));
        });
    }

    private function cacheKey(): string
    {
        return 'mailbox.graph.' . $this->integration->getKey() . '.' . $this->integration->updated_at?->timestamp;
    }
}
