<?php

namespace App\Services\Comms;

use App\Integrations\Contracts\Mailbox;
use App\Integrations\IntegrationManager;
use App\Models\CommChannel;
use App\Models\ConversationMessage;
use App\Services\Crm\ThreadService;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pulls copies of staff company email (inbox + sent) into customer threads.
 * Only mail with a customer/supplier/lead on file is kept (unknown senders → Unmatched queue when enabled);
 * mail between colleagues and mail RESLA itself sent (X-RESLA-ID) is skipped.
 */
class MailboxSync
{
    public function __construct(private IntegrationManager $integrations, private ThreadService $thread) {}

    /** @return array{0:int,1:int} channels synced, messages captured */
    public function syncAll(): array
    {
        $connector = $this->integrations->get('mailboxes');
        if (! $connector->enabled) {
            return [0, 0];
        }
        $n = $m = 0;
        foreach (CommChannel::where('kind', 'mailbox')->where('is_active', true)->get() as $mb) {
            $n++;
            $m += $this->sync($mb);
        }

        return [$n, $m];
    }

    public function sync(CommChannel $mailbox): int
    {
        $connector = $this->integrations->get('mailboxes');
        $driver = $this->integrations->instantiate($connector);
        if (! $driver instanceof Mailbox) {
            return 0;
        }
        $own = collect(explode(',', (string) $connector->setting('own_domains')))->map(fn ($d) => Str::lower(trim($d)))->filter()->all();
        $staff = CommChannel::where('kind', 'mailbox')->pluck('address')->map(fn ($a) => Str::lower($a))->flip();
        $isInternal = fn (string $a) => isset($staff[$a]) || in_array(Str::after($a, '@'), $own, true) || $a === Str::lower($mailbox->address);
        $unknown = $connector->setting('capture_unknown', 'no') === 'yes';
        $captured = 0;

        try {
            [$messages, $cursor] = $driver->fetch($mailbox, (array) ($mailbox->cursor ?? []));
            foreach ($messages as $msg) {
                if ($msg['resla_id'] && ConversationMessage::whereKey($msg['resla_id'])->exists()) {
                    continue;   // sent from a RESLA thread: already there
                }
                $candidates = $msg['folder'] === 'in' ? [$msg['from']] : array_merge($msg['to'], $msg['cc']);
                $candidates = array_values(array_filter($candidates, fn ($a) => $a && ! $isInternal($a)));
                if (! $candidates) {
                    continue;
                }
                $counterpart = collect($candidates)->first(fn ($a) => $this->thread->partyFor($a)) ?? ($msg['folder'] === 'in' ? $candidates[0] : null);
                if (! $counterpart) {
                    continue;
                }
                $saved = $this->thread->ingestCaptured($mailbox, 'email', $msg['folder'], $counterpart, $msg['body'] ?: null, $msg['subject'] ?: '(no subject)',
                    $msg['at'], 'mail:' . $msg['id'], [], $unknown);
                $captured += $saved ? 1 : 0;
            }
            $mailbox->forceFill(['cursor' => $cursor, 'last_synced_at' => now(), 'last_error' => null])->save();
        } catch (Throwable $e) {
            $mailbox->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            report($e);
        }

        return $captured;
    }
}
