<?php

namespace App\Services\Crm;

use App\Mail\ThreadEmail;
use App\Models\CommChannel;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\Customer;
use App\Models\OutboundMessage;
use App\Models\Party;
use App\Models\PartyContact;
use App\Models\User;
use App\Services\Messaging\MessageSender;
use App\Services\Parties\PartyMatcher;
use App\Services\Workflow\Flow;
use App\Services\Workflow\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * M016 all-media customer thread: one conversation per party across WhatsApp, SMS, email, calls and internal notes.
 *  - Inbound WhatsApp/SMS (webhooks) and every system-sent SMS/WhatsApp (MessageSender) land here automatically.
 *  - Senders are matched to a party by normalised phone/email (party or any contact); unknown senders get an
 *    unmatched conversation that can be linked to a customer later (history moves with it).
 *  - WhatsApp free text only inside the 24-hour customer-service window; opt-out keywords update the consent register.
 */
class ThreadService
{
    public function __construct(private MessageSender $sender, private ConsentService $consent) {}

    /* ============================ matching ============================ */

    public function partyFor(?string $handle): ?Party
    {
        if (blank($handle)) {
            return null;
        }
        if (str_contains($handle, '@')) {
            $email = PartyMatcher::email($handle);
            $id = Party::where('status', '!=', 'merged')->where('email_norm', $email)->value('id')
               ?? PartyContact::where('email_norm', $email)->value('party_id');
        } else {
            $phone = PartyMatcher::phone($handle);
            $id = $phone ? (Party::where('status', '!=', 'merged')->where('phone_norm', $phone)->value('id')
               ?? PartyContact::where('phone_norm', $phone)->value('party_id')) : null;
        }

        return $id ? Party::find($id) : null;
    }

    /** The conversation for a party (one per party) or, when unknown, for the raw handle. */
    public function conversationFor(?Party $party, ?string $handle, ?string $name = null): Conversation
    {
        return DB::transaction(function () use ($party, $handle, $name) {
            if ($party) {
                $c = Conversation::where('party_id', $party->id)->lockForUpdate()->first();

                return $c ?? Conversation::create(['party_id' => $party->id, 'display_name' => $party->display_name, 'status' => 'open',
                    'assigned_to' => $party->customers()->value('account_manager_id')]);
            }
            $norm = str_contains((string) $handle, '@') ? PartyMatcher::email($handle) : (PartyMatcher::phone($handle) ?? $handle);
            $c = Conversation::whereNull('party_id')->where('handle', $norm)->lockForUpdate()->first();

            return $c ?? Conversation::create(['handle' => $norm, 'display_name' => $name ?: $norm, 'status' => 'open']);
        });
    }

    /* ============================ inbound ============================ */

    public function ingestInbound(string $channel, string $from, ?string $body, ?string $providerId, ?string $webhookEventId = null, ?Carbon $at = null, ?string $name = null, ?string $subject = null): ?ConversationMessage
    {
        if ($providerId && ConversationMessage::where(['channel' => $channel, 'provider_message_id' => $providerId, 'direction' => 'in'])->exists()) {
            return null;   // replayed webhook
        }
        $party = $this->partyFor($from);
        $conversation = $this->conversationFor($party, $from, $name);
        $at ??= now();

        $message = ConversationMessage::create([
            'conversation_id' => $conversation->id, 'channel' => $channel, 'direction' => 'in', 'handle' => $from, 'subject' => $subject,
            'body' => $body, 'status' => 'received', 'provider_message_id' => $providerId, 'webhook_event_id' => $webhookEventId,
            'occurred_at' => $at->format('Y-m-d H:i:s.u'),
        ]);
        $conversation->forceFill([
            'status' => 'open', 'unread' => $conversation->unread + 1, 'last_message_at' => $at, 'last_inbound_at' => $at, 'last_channel' => $channel,
            'last_preview' => Str::limit((string) ($subject ?: $body), 180), 'last_whatsapp_inbound_at' => $channel === 'whatsapp' ? $at : $conversation->last_whatsapp_inbound_at,
        ])->save();

        $optOut = in_array($channel, ['sms', 'whatsapp'], true) && $this->consent->handleOptOutKeyword($channel, $from, $party, $body);

        $recipients = $conversation->assigned_to ? User::whereKey($conversation->assigned_to)->get() : app(\App\Services\Access\AccessService::class)->usersWithPermission('conversations.reply');
        app(Notifier::class)->send($recipients, ($optOut ? 'Opt-out from ' : 'New ' . ucfirst($channel) . ' from ') . $conversation->display_name,
            Str::limit((string) $body, 140), route('conversations.show', $conversation), $optOut ? 'warning' : 'info', false, 'message');
        Flow::event('conversation.inbound', $conversation, ['channel' => $channel, 'message_id' => $message->id, 'opt_out' => $optOut]);

        return $message;
    }

    /** WhatsApp Cloud API webhook payload → inbound messages (text, captions, button replies; media noted). */
    public function ingestWhatsAppPayload(array $payload, ?string $eventId): int
    {
        $n = 0;
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $names = collect($change['value']['contacts'] ?? [])->mapWithKeys(fn ($c) => [$c['wa_id'] ?? '' => $c['profile']['name'] ?? null]);
                foreach ($change['value']['messages'] ?? [] as $m) {
                    $type = $m['type'] ?? 'text';
                    $body = match ($type) {
                        'text'        => $m['text']['body'] ?? '',
                        'button'      => $m['button']['text'] ?? '',
                        'interactive' => $m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? '',
                        'image', 'video', 'document', 'audio', 'sticker' => '[' . ucfirst($type) . ']' . (isset($m[$type]['caption']) ? ' ' . $m[$type]['caption'] : ''),
                        'location'    => '[Location] ' . ($m['location']['name'] ?? '') . ' ' . ($m['location']['latitude'] ?? '') . ',' . ($m['location']['longitude'] ?? ''),
                        default       => '[' . $type . ']',
                    };
                    $from = '+' . ltrim((string) ($m['from'] ?? ''), '+');
                    $at = isset($m['timestamp']) ? Carbon::createFromTimestamp((int) $m['timestamp']) : now();
                    $n += (int) (bool) $this->ingestInbound('whatsapp', $from, $body, $m['id'] ?? null, $eventId, $at, $names[$m['from'] ?? ''] ?? null);
                }
            }
        }

        return $n;
    }

    /* ============================ captured staff channels ============================ */

    /**
     * A copy of a message an employee sent/received on their company mailbox, SIM or WhatsApp number.
     * Not a notification event (the employee already has it): no unread bump, no alerts.
     * Unknown counterparts: kept in the Unmatched queue only when $allowUnknown.
     */
    public function ingestCaptured(CommChannel $ch, string $channel, string $direction, string $counterpart, ?string $body, ?string $subject, Carbon $at,
        ?string $externalId, array $extra = [], bool $allowUnknown = true): ?ConversationMessage
    {
        if (! $ch->captureAllowed() || blank($counterpart)) {
            return null;
        }
        if ($externalId && ConversationMessage::where('comm_channel_id', $ch->id)->where('external_id', mb_substr($externalId, 0, 191))->exists()) {
            return null;   // already captured
        }
        $party = $this->partyFor($counterpart);
        if (! $party && ! $allowUnknown) {
            return null;
        }
        $conversation = $this->conversationFor($party, $counterpart, $extra['name'] ?? null);

        $message = ConversationMessage::create([
            'conversation_id' => $conversation->id, 'channel' => $channel, 'direction' => $direction, 'handle' => $counterpart,
            'subject' => $subject ? mb_substr($subject, 0, 190) : null, 'body' => $body,
            'status' => $channel === 'call' ? 'logged' : ($direction === 'in' ? 'received' : 'sent'),
            'user_id' => $ch->user_id, 'comm_channel_id' => $ch->id, 'external_id' => $externalId ? mb_substr($externalId, 0, 191) : null, 'captured' => true,
            'call_seconds' => $extra['call_seconds'] ?? null, 'call_outcome' => $extra['call_outcome'] ?? null,
            'provider_message_id' => $extra['provider_message_id'] ?? null,
            'occurred_at' => $at->format('Y-m-d H:i:s.u'),
        ]);

        if (! $conversation->last_message_at || $at->gte($conversation->last_message_at)) {
            $preview = $channel === 'call' ? (($direction === 'in' ? 'Incoming' : 'Outgoing') . ' call' . (isset($extra['call_seconds']) ? ' · ' . gmdate('i:s', (int) $extra['call_seconds']) : '')) : ($subject ?: $body);
            $conversation->forceFill(['last_message_at' => $at, 'last_channel' => $channel, 'last_preview' => Str::limit((string) $preview, 180),
                'last_inbound_at' => $direction === 'in' ? $at : $conversation->last_inbound_at,
                'last_whatsapp_inbound_at' => $channel === 'whatsapp' && $direction === 'in' ? $at : $conversation->last_whatsapp_inbound_at])->save();
        }
        if (! $conversation->assigned_to && $party) {
            $conversation->forceFill(['assigned_to' => $ch->user_id])->save();
        }

        return $message;
    }

    /** The employee's active company mailbox, when the mailboxes connector is on. */
    public function mailboxOf(User $user): ?CommChannel
    {
        $connector = app(\App\Integrations\IntegrationManager::class)->get('mailboxes');
        if (! $connector->enabled) {
            return null;
        }

        return CommChannel::where('user_id', $user->id)->where('kind', 'mailbox')->where('is_active', true)->first();
    }

    /** The employee's company WhatsApp number connected to the Cloud API (coexistence). */
    public function whatsappNumberOf(User $user): ?CommChannel
    {
        return CommChannel::where('user_id', $user->id)->where('kind', 'phone')->where('is_active', true)->whereNotNull('wa_phone_number_id')->where('wa_status', 'connected')->first();
    }

    /* ============================ outbound ============================ */

    /** Called by MessageSender for every SMS/WhatsApp the system sends, so the thread shows it. */
    public function recordOutbound(OutboundMessage $message): void
    {
        try {
            if (ConversationMessage::where('outbound_message_id', $message->id)->exists()) {
                return;
            }
            $conversation = $message->related_type === (new Conversation)->getMorphClass() ? Conversation::find($message->related_id) : null;
            $conversation ??= $this->conversationFor($this->partyFor($message->recipient), $message->recipient);
            $at = now();
            ConversationMessage::create([
                'conversation_id' => $conversation->id, 'channel' => $message->channel, 'direction' => 'out', 'handle' => $message->recipient,
                'body' => $message->body ?? ('Template: ' . $message->template), 'status' => $message->status, 'outbound_message_id' => $message->id,
                'user_id' => $message->sent_by, 'occurred_at' => $at->format('Y-m-d H:i:s.u'),
            ]);
            $conversation->forceFill(['last_message_at' => $at, 'last_channel' => $message->channel, 'last_preview' => Str::limit((string) ($message->body ?? $message->template), 180)])->save();
        } catch (Throwable $e) {
            report($e);   // never block the actual send
        }
    }

    /** Reply from the thread. Returns the logged message. */
    public function send(Conversation $conversation, string $channel, string $body, User $by, ?string $subject = null, ?string $to = null): ConversationMessage
    {
        $to = $to ?: $this->defaultHandle($conversation, $channel)
            ?? throw ValidationException::withMessages(['to' => 'No ' . ($channel === 'email' ? 'email address' : 'phone number') . ' on record — add one to the customer first.']);

        if ($channel === 'whatsapp' && ! $conversation->whatsappWindowOpen()) {
            throw ValidationException::withMessages(['body' => 'WhatsApp only allows free-text replies within ' . config('crm.conversations.whatsapp_window_hours') . ' hours of the customer\'s last message. Send an approved template or use SMS.']);
        }

        if ($channel === 'email') {
            $at = now();
            $msg = ConversationMessage::create([
                'conversation_id' => $conversation->id, 'channel' => 'email', 'direction' => 'out', 'handle' => $to, 'subject' => $subject ?: 'Message from ' . config('app.name'),
                'body' => $body, 'status' => 'sending', 'user_id' => $by->id, 'occurred_at' => $at->format('Y-m-d H:i:s.u'),
            ]);
            try {
                if ($mailbox = $this->mailboxOf($by)) {
                    // Sent from the employee's own company mailbox (copy kept in their Sent folder; the sync skips it by X-RESLA-ID).
                    $driver = app(\App\Integrations\IntegrationManager::class)->instantiate(app(\App\Integrations\IntegrationManager::class)->get('mailboxes'));
                    $providerId = $driver->send($mailbox, $to, $msg->subject, $body, $msg->id, $by->name);
                    $msg->forceFill(['status' => 'sent', 'comm_channel_id' => $mailbox->id, 'provider_message_id' => $providerId])->save();
                } else {
                    Mail::to($to)->send(new ThreadEmail($msg->subject, $body, $by->name));
                    $msg->forceFill(['status' => 'sent'])->save();
                }
            } catch (Throwable $e) {
                $msg->forceFill(['status' => 'failed', 'body' => $body . "\n\n[Not sent: " . Str::limit($e->getMessage(), 200) . ']'])->save();
            }
            $this->touch($conversation, 'email', $subject ?: $body);

            return $msg;
        }

        try {
            $waFrom = $channel === 'whatsapp' ? $this->whatsappNumberOf($by) : null;
            $outbound = $channel === 'whatsapp' ? $this->sender->whatsappText($to, $body, $conversation, $by, null, $waFrom?->wa_phone_number_id) : $this->sender->sms($to, $body, $conversation, $by);
            if ($waFrom) {
                ConversationMessage::where('outbound_message_id', $outbound->id)->update(['comm_channel_id' => $waFrom->id]);
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['body' => 'Not sent: ' . Str::limit($e->getMessage(), 200)]);
        }

        return ConversationMessage::where('outbound_message_id', $outbound->id)->firstOrFail();
    }

    public function sendTemplate(Conversation $conversation, string $template, string $language, User $by): ConversationMessage
    {
        $to = $this->defaultHandle($conversation, 'whatsapp') ?? throw ValidationException::withMessages(['to' => 'No phone number on record.']);
        $outbound = $this->sender->whatsappTemplate($to, $template, $language, [], $conversation, $by);

        return ConversationMessage::where('outbound_message_id', $outbound->id)->firstOrFail();
    }

    public function logCall(Conversation $conversation, string $direction, string $outcome, ?int $minutes, ?string $notes, User $by): ConversationMessage
    {
        $at = now();
        $msg = ConversationMessage::create([
            'conversation_id' => $conversation->id, 'channel' => 'call', 'direction' => $direction, 'handle' => $this->defaultHandle($conversation, 'sms'),
            'body' => $notes, 'call_outcome' => $outcome, 'call_seconds' => $minutes !== null ? $minutes * 60 : null, 'status' => 'logged',
            'user_id' => $by->id, 'occurred_at' => $at->format('Y-m-d H:i:s.u'),
        ]);
        $this->touch($conversation, 'call', ($direction === 'in' ? 'Incoming' : 'Outgoing') . ' call · ' . config("crm.conversations.call_outcomes.{$outcome}", $outcome));

        return $msg;
    }

    /** Email received outside the system (pasted) or an internal note. */
    public function logManual(Conversation $conversation, string $channel, string $direction, string $body, ?string $subject, User $by): ConversationMessage
    {
        $at = now();
        $msg = ConversationMessage::create([
            'conversation_id' => $conversation->id, 'channel' => $channel, 'direction' => $direction, 'subject' => $subject, 'body' => $body,
            'status' => 'logged', 'user_id' => $by->id, 'occurred_at' => $at->format('Y-m-d H:i:s.u'),
        ]);
        if ($channel !== 'note') {
            $this->touch($conversation, $channel, $subject ?: $body);
        }

        return $msg;
    }

    /* ============================ housekeeping ============================ */

    public function markRead(Conversation $conversation): void
    {
        if ($conversation->unread) {
            $conversation->forceFill(['unread' => 0])->save();
        }
    }

    /** Link an unmatched conversation to a party; merges into the party's thread if one exists. */
    public function linkToParty(Conversation $conversation, Party $party, User $by): Conversation
    {
        return DB::transaction(function () use ($conversation, $party, $by) {
            $target = Conversation::where('party_id', $party->id)->whereKeyNot($conversation->id)->first();
            if ($target) {
                ConversationMessage::where('conversation_id', $conversation->id)->update(['conversation_id' => $target->id]);
                $latest = collect([$target->last_message_at, $conversation->last_message_at])->filter()->sortDesc()->first();
                $target->forceFill(['unread' => $target->unread + $conversation->unread, 'last_message_at' => $latest])->save();
                $conversation->delete();
                $conversation = $target;
            } else {
                $conversation->forceFill(['party_id' => $party->id, 'handle' => null, 'display_name' => $party->display_name])->save();
            }
            audit('updated', "Conversation linked to {$party->display_name}", $party, [], [], ['conversation_id' => $conversation->id, 'party_id' => $party->id]);

            return $conversation;
        });
    }

    public function defaultHandle(Conversation $conversation, string $channel): ?string
    {
        if ($channel === 'email') {
            return $conversation->party?->email ?? $conversation->party?->contacts()->whereNotNull('email')->value('email')
                ?? (str_contains((string) $conversation->handle, '@') ? $conversation->handle : null);
        }
        $last = ConversationMessage::where('conversation_id', $conversation->id)->where('direction', 'in')->whereIn('channel', ['whatsapp', 'sms'])->latest('occurred_at')->value('handle');

        return $last ?? $conversation->party?->phone ?? $conversation->party?->contacts()->whereNotNull('phone')->value('phone')
            ?? (! str_contains((string) $conversation->handle, '@') ? $conversation->handle : null);
    }

    private function touch(Conversation $conversation, string $channel, ?string $preview): void
    {
        $conversation->forceFill(['last_message_at' => now(), 'last_channel' => $channel, 'last_preview' => Str::limit((string) $preview, 180)])->save();
    }
}
