<?php

namespace App\Integrations\Drivers\Mailbox;

use App\Integrations\Contracts\Mailbox;
use App\Integrations\Drivers\Driver;
use App\Integrations\Exceptions\IntegrationException;
use App\Integrations\Support\Result;
use App\Models\CommChannel;
use Illuminate\Support\Carbon;
use Symfony\Component\Mailer\Mailer as SymfonyMailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Email;

/**
 * IMAP/SMTP (cPanel and similar). Needs: composer require webklex/php-imap  (pure PHP; ext-imap left PHP core in 8.4).
 * Each mailbox's password is stored encrypted on the employee's channel.
 */
class ImapMailbox extends Driver implements Mailbox
{
    use MailboxSupport;

    public function test(array $input = []): Result
    {
        $this->requireLibrary();
        $mb = CommChannel::where('kind', 'mailbox')->where('provider', 'imap')->where('is_active', true)->first();
        if (! $mb) {
            return Result::ok('IMAP library present. Add a mailbox on an employee to test it.');
        }
        $client = $this->client($mb);
        $count = $client->getFolder('INBOX')?->examine()['exists'] ?? '?';
        $client->disconnect();

        return Result::ok("Signed in to {$mb->address}; inbox has {$count} messages.");
    }

    public function fetch(CommChannel $mailbox, array $cursor, int $limit = 100): array
    {
        $client = $this->client($mailbox);
        $out = [];
        try {
            foreach (['in' => $client->getFolder('INBOX'), 'out' => $this->sentFolder($client)] as $dir => $folder) {
                if (! $folder) {
                    continue;
                }
                $lastUid = (int) ($cursor["{$dir}_uid"] ?? 0);
                $query = $folder->query()->setFetchBody(true)->leaveUnread();
                $query = $lastUid ? $query->whereUid(($lastUid + 1) . ':*') : $query->since($this->initialSince());
                foreach ($query->limit($limit)->get() as $m) {
                    $uid = (int) $m->getUid();
                    if ($uid <= $lastUid) {
                        continue;
                    }
                    $list = fn ($attr) => collect($attr?->toArray() ?? [])->map(fn ($a) => strtolower((string) ($a->mail ?? '')))->filter()->values()->all();
                    $text = $m->getTextBody();
                    $out[] = [
                        'id' => (string) ($m->getMessageId()?->first() ?? "{$dir}-{$uid}"), 'folder' => $dir,
                        'at' => Carbon::parse((string) ($m->getDate()?->first() ?? now())), 'subject' => (string) ($m->getSubject()?->first() ?? ''),
                        'from' => $list($m->getFrom())[0] ?? '', 'to' => $list($m->getTo()), 'cc' => $list($m->getCc()),
                        'body' => $text !== '' ? $this->stripQuoted($text) : $this->plain($m->getHTMLBody()),
                        'resla_id' => trim((string) ($m->getHeader()?->get('x_resla_id')?->first() ?? '')) ?: null,
                    ];
                    $cursor["{$dir}_uid"] = max((int) ($cursor["{$dir}_uid"] ?? 0), $uid);
                }
            }
        } finally {
            $client->disconnect();
        }
        usort($out, fn ($a, $b) => $a['at'] <=> $b['at']);

        return [$out, $cursor];
    }

    public function send(CommChannel $mailbox, string $to, string $subject, string $body, string $resLaId, ?string $fromName = null): ?string
    {
        $s = $this->integration;
        $scheme = $s->setting('encryption', 'ssl') === 'ssl' ? 'smtps' : 'smtp';
        $dsn = sprintf('%s://%s:%s@%s:%d', $scheme, rawurlencode($mailbox->address), rawurlencode((string) $mailbox->secret), $s->setting('smtp_host'), (int) $s->setting('smtp_port', 465));
        $raw = $this->mime($mailbox->address, $fromName, $to, $subject, $body, $resLaId);

        $email = (new Email())->from($fromName ? new \Symfony\Component\Mime\Address($mailbox->address, $fromName) : $mailbox->address)->to($to)->subject($subject)->text($body);
        $email->getHeaders()->addTextHeader('X-RESLA-ID', $resLaId);
        try {
            (new SymfonyMailer(Transport::fromDsn($dsn)))->send($email);
        } catch (\Throwable $e) {
            throw new IntegrationException('SMTP: ' . $e->getMessage());
        }
        $this->http->log($this->integration, 'mailbox.send', ['status' => 'success', 'url' => "smtp {$mailbox->address}"]);

        // cPanel SMTP does not keep a copy: append to the Sent folder so the mailbox stays complete (best effort).
        if (class_exists(\Webklex\PHPIMAP\ClientManager::class)) {
            rescue(function () use ($mailbox, $raw) {
                $client = $this->client($mailbox);
                $this->sentFolder($client)?->appendMessage($raw, ['\\Seen']);
                $client->disconnect();
            }, null, false);
        }

        return null;
    }

    private function client(CommChannel $mailbox)
    {
        $this->requireLibrary();
        if (blank($mailbox->secret)) {
            throw new IntegrationException("No password stored for {$mailbox->address}.");
        }
        $s = $this->integration;
        $client = (new \Webklex\PHPIMAP\ClientManager())->make([
            'host' => $s->setting('imap_host'), 'port' => (int) $s->setting('imap_port', 993), 'encryption' => $s->setting('encryption', 'ssl'),
            'validate_cert' => true, 'username' => $mailbox->address, 'password' => $mailbox->secret, 'protocol' => 'imap',
        ]);
        try {
            $client->connect();
        } catch (\Throwable $e) {
            throw new IntegrationException("IMAP sign-in for {$mailbox->address} failed: " . $e->getMessage());
        }

        return $client;
    }

    private function sentFolder($client)
    {
        foreach ($client->getFolders(false) as $f) {
            if (in_array('\\Sent', (array) ($f->attributes ?? []), true) || preg_match('/(^|[.\/])(Sent|Sent Items|Sent Messages)$/i', $f->path)) {
                return $f;
            }
        }

        return null;
    }

    private function requireLibrary(): void
    {
        if (! class_exists(\Webklex\PHPIMAP\ClientManager::class)) {
            throw new IntegrationException('IMAP needs the webklex/php-imap package: run "composer require webklex/php-imap" on the server.');
        }
    }
}
