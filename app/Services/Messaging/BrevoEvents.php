<?php

namespace App\Services\Messaging;

use App\Models\EmailSuppression;
use App\Models\Party;
use App\Services\Crm\ConsentService;
use App\Services\Parties\PartyMatcher;
use App\Support\SystemUser;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Applies Brevo webhook events.
 *  Email (field "event"):
 *    hard_bounce / invalid_email → email suppression list (all mail) + marketing suppression "bounce"
 *    blocked                     → email suppression list (Brevo refuses to send to it)
 *    spam                        → email suppression list + marketing suppression "complaint" + marketing consent withdrawn
 *    unsubscribed                → marketing suppression "stop_reply" + marketing consent withdrawn (service mail still goes)
 *    delivered / soft_bounce / deferred / opened / click → stored only
 *  SMS (field "msg_status"): delivery status onto outbound_messages; unsubscribed → marketing SMS suppressed + consent withdrawn.
 * Brevo may post one event or a batch (JSON array); both are handled. Every handler is idempotent.
 */
class BrevoEvents
{
    private const HANDLED = ['hard_bounce', 'invalid_email', 'blocked', 'spam', 'unsubscribed'];

    public function __construct(private MessageSender $messages, private ConsentService $consent) {}

    public function email(array $payload): int
    {
        $n = 0;
        foreach ($this->events($payload) as $e) {
            $event = strtolower((string) ($e['event'] ?? ''));
            $event = $event === 'unsubscribe' ? 'unsubscribed' : ($event === 'complaint' ? 'spam' : $event);
            $email = PartyMatcher::email($e['email'] ?? null);
            if (! $email || ! in_array($event, self::HANDLED, true)) {
                continue;
            }
            $parties = $this->partiesByEmail($email);
            if ($event !== 'unsubscribed') {
                $this->suppress($email, $event, $e);
            }
            $marketing = ['hard_bounce' => 'bounce', 'invalid_email' => 'bounce', 'spam' => 'complaint', 'unsubscribed' => 'stop_reply'][$event] ?? null;
            if ($marketing) {
                $note = ['bounce' => 'Email bounced (Brevo)', 'complaint' => 'Marked an email as spam (Brevo)', 'stop_reply' => 'Unsubscribed from email (Brevo)'][$marketing];
                $this->consent->suppress('email', $email, $marketing, $parties[0] ?? null, null, $note);
                if ($marketing !== 'bounce') {
                    $this->withdraw('email', $parties, $note);
                }
            }
            $n++;
        }

        return $n;
    }

    public function sms(array $payload): int
    {
        $n = 0;
        foreach ($this->events($payload) as $e) {
            $status = strtolower((string) ($e['msg_status'] ?? $e['event'] ?? ''));
            $id = isset($e['messageId']) ? (string) $e['messageId'] : (isset($e['message_id']) ? (string) $e['message_id'] : null);
            $this->messages->applyStatus('sms', $id, $status, $e['reason'] ?? $e['description'] ?? null);
            if (in_array($status, ['unsubscribed', 'unsubscribe'], true) && ($to = $e['to'] ?? $e['phoneNumber'] ?? null)) {
                $parties = $this->partiesByPhone((string) $to);
                $this->consent->suppress('sms', (string) $to, 'stop_reply', $parties[0] ?? null, null, 'Unsubscribed from SMS (Brevo)');
                $this->withdraw('sms', $parties, 'Unsubscribed from SMS (Brevo)');
            }
            $n++;
        }

        return $n;
    }

    /** One event object, or a list of them. */
    private function events(array $payload): array
    {
        return array_is_list($payload) ? array_filter($payload, 'is_array') : [$payload];
    }

    private function suppress(string $email, string $reason, array $e): void
    {
        $at = isset($e['ts_epoch']) ? Carbon::createFromTimestampMs((int) $e['ts_epoch']) : (isset($e['ts']) ? Carbon::createFromTimestamp((int) $e['ts']) : now());
        $s = EmailSuppression::firstOrNew(['email' => $email]);
        $wasReleased = $s->exists && $s->released_at;
        // A softer later event ("blocked") never overwrites a harder cause already on file.
        $rank = ['blocked' => 1, 'invalid_email' => 3, 'hard_bounce' => 3, 'spam' => 4];
        if (! $s->exists || $wasReleased || ($rank[$reason] ?? 0) >= ($rank[$s->reason] ?? 0)) {
            $s->reason = $reason;
            $s->detail = mb_substr((string) ($e['reason'] ?? ''), 0, 255) ?: null;
        }
        $s->fill([
            'provider' => 'brevo', 'last_message_id' => mb_substr(trim((string) ($e['message-id'] ?? $e['message_id'] ?? ''), '<>'), 0, 191) ?: $s->last_message_id,
            'events' => $s->exists ? $s->events + 1 : 1, 'first_event_at' => $s->first_event_at ?? $at, 'last_event_at' => $at,
            'released_at' => null, 'released_by' => null, 'release_note' => null,
        ])->save();
        if (! $s->wasRecentlyCreated && ! $wasReleased) {
            return;   // already on the list: no second audit line per bounce
        }
        audit('email.suppressed', "{$email} added to the email suppression list: " . (EmailSuppression::REASONS[$reason][0] ?? $reason), $s, [], ['reason' => $reason],
            ['message_id' => $s->last_message_id, 'source' => 'integration']);
    }

    private function withdraw(string $channel, array $parties, string $note): void
    {
        foreach ($parties as $party) {
            $latest = \App\Models\Consent::where(['party_id' => $party->id, 'purpose' => 'marketing', 'channel' => $channel])->orderByDesc('captured_at')->value('status');
            if ($latest === 'withdrawn') {
                continue;   // already withdrawn: replayed webhook adds nothing
            }
            $this->consent->record($party, 'marketing', $channel, 'withdrawn', 'system', SystemUser::get(), ['notes' => $note]);
        }
    }

    /** @return Party[] */
    private function partiesByEmail(string $email): array
    {
        $ids = DB::table('parties')->where('email_norm', $email)->pluck('id')
            ->merge(DB::table('party_contacts')->where('email_norm', $email)->pluck('party_id'))->unique()->all();

        return $ids ? Party::whereIn('id', $ids)->get()->all() : [];
    }

    /** @return Party[] */
    private function partiesByPhone(string $phone): array
    {
        $norm = PartyMatcher::phone($phone);
        if (! $norm) {
            return [];
        }
        $ids = DB::table('parties')->where('phone_norm', $norm)->pluck('id')
            ->merge(DB::table('party_contacts')->where('phone_norm', $norm)->pluck('party_id'))->unique()->all();

        return $ids ? Party::whereIn('id', $ids)->get()->all() : [];
    }
}
