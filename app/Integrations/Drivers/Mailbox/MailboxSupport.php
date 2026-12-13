<?php

namespace App\Integrations\Drivers\Mailbox;

use Illuminate\Support\Str;

/** Shared helpers: plain-text bodies, MIME for sending, address parsing. */
trait MailboxSupport
{
    protected function plain(?string $html): string
    {
        $text = html_entity_decode(strip_tags(preg_replace(['/<br\s*\/?>/i', '/<\/p>/i', '/<style.*?<\/style>/is', '/<script.*?<\/script>/is'], ["\n", "\n\n", '', ''], (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return $this->stripQuoted(trim(preg_replace("/\n{3,}/", "\n\n", $text)));
    }

    /** Keep the new part of a reply: cut at "On … wrote:" / "From:" quoted history (full message stays with the provider). */
    protected function stripQuoted(string $text): string
    {
        $cut = preg_split('/^(On .{5,200}wrote:|-{2,}\s*Original Message\s*-{2,}|From: .+\R(Sent|Date): )/mi', $text, 2);

        return Str::limit(trim($cut[0] ?? $text), 20000, '…');
    }

    protected function mime(string $from, ?string $fromName, string $to, string $subject, string $body, string $resLaId): string
    {
        $enc = fn ($s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
        $domain = Str::after($from, '@') ?: 'resla.local';

        return implode("\r\n", [
            'From: ' . ($fromName ? $enc($fromName) . " <{$from}>" : $from),
            "To: {$to}",
            'Subject: ' . $enc($subject),
            'Date: ' . now()->toRfc2822String(),
            'Message-ID: <' . $resLaId . '.' . Str::random(8) . "@{$domain}>",
            'X-RESLA-ID: ' . $resLaId,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            chunk_split(base64_encode($body)),
        ]);
    }

    protected function initialSince(): \Illuminate\Support\Carbon
    {
        return now()->subDays(max(1, (int) ($this->integration->setting('initial_days') ?: 30)));
    }
}
