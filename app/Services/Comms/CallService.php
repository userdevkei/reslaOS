<?php

namespace App\Services\Comms;

use App\Integrations\Contracts\VoiceCalls;
use App\Integrations\IntegrationManager;
use App\Models\CommChannel;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\User;
use App\Services\Crm\ThreadService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Click-to-call and inbound calls through the voice connector, logged in the customer thread.
 * Outbound: ring the employee's company phone → on answer, the callback XML dials the customer.
 * Inbound to the voice number: ring the account manager's company phone (else the fallback number).
 */
class CallService
{
    public function __construct(private IntegrationManager $integrations, private ThreadService $thread) {}

    public function start(Conversation $c, User $by): ConversationMessage
    {
        $voice = $this->voice() ?? throw ValidationException::withMessages(['call' => 'Calling is not set up: enable Integrations → Voice calls.']);
        $agent = $this->agentPhone($by)
            ?? throw ValidationException::withMessages(['call' => 'No phone to ring you on: add your company phone on your employee record, or the organisation phone in Settings → Organisation.']);
        $customer = $this->thread->defaultHandle($c, 'sms') ?? throw ValidationException::withMessages(['call' => 'No phone number on record for this customer.']);

        $msg = ConversationMessage::create([
            'conversation_id' => $c->id, 'channel' => 'call', 'direction' => 'out', 'handle' => $customer, 'status' => 'ringing',
            'body' => "Click-to-call: ringing {$by->first_name} on {$agent['number']} ({$agent['source']}), then {$customer}.", 'user_id' => $by->id, 'comm_channel_id' => $agent['channel']?->id,
            'occurred_at' => now()->format('Y-m-d H:i:s.u'),
        ]);
        $r = $voice->call($agent['number'], $msg->id);
        if (! $r['ok']) {
            $msg->forceFill(['status' => 'failed', 'body' => $msg->body . ' Not placed: ' . $r['error']])->save();
            throw ValidationException::withMessages(['call' => 'Call not placed: ' . $r['error']]);
        }
        $msg->forceFill(['provider_message_id' => $r['session_id'], 'external_id' => 'voice:' . $msg->id])->save();
        $c->forceFill(['last_message_at' => now(), 'last_channel' => 'call', 'last_preview' => 'Outgoing call'])->save();

        return $msg;
    }

    /**
     * The number to ring the user on first: their company phone channel, else their employee record's phone,
     * else the organisation phone (Settings → Organisation) — e.g. admins without an employee record.
     *
     * @return array{number:string, source:string, channel:?CommChannel}|null
     */
    public function agentPhone(User $user): ?array
    {
        $ch = CommChannel::where('user_id', $user->id)->where('kind', 'phone')->where('is_active', true)->first();
        if ($ch) {
            return ['number' => $ch->address, 'source' => 'company phone', 'channel' => $ch];
        }
        $emp = \App\Models\Employee::where('user_id', $user->id)->value('phone');
        if (filled($emp)) {
            return ['number' => $this->e164($emp), 'source' => 'employee record', 'channel' => null];
        }
        $org = setting('organization.phone');

        return filled($org) ? ['number' => $this->e164($org), 'source' => 'organisation phone', 'channel' => null] : null;
    }

    private function e164(string $n): string
    {
        return '+' . (\App\Integrations\Support\Phone::normalize($n) ?? preg_replace('/\D+/', '', $n));
    }

    /** Africa's Talking voice callback. Returns the XML to answer with ('' for end-of-call notifications). */
    public function callback(array $p): string
    {
        $voice = $this->voice();
        if (! $voice) {
            return '';
        }
        $session = (string) ($p['sessionId'] ?? '');
        $record = $this->integrations->get('voice')->setting('record', 'yes') === 'yes';
        $active = (string) ($p['isActive'] ?? '1') === '1';

        $msg = ConversationMessage::where('channel', 'call')->where(function ($q) use ($session, $p) {
            $q->where('provider_message_id', $session);
            if (filled($p['clientRequestId'] ?? null)) {
                $q->orWhere('id', $p['clientRequestId']);
            }
        })->first();

        if (! $active) {
            if ($msg) {
                $secs = (int) ($p['dialDurationInSeconds'] ?? $p['durationInSeconds'] ?? 0);
                $rec = $p['recordingUrl'] ?? null;
                $msg->forceFill(['status' => 'completed', 'call_seconds' => $secs, 'call_outcome' => $secs > 0 ? 'answered' : 'no_answer',
                    'body' => trim(Str::before((string) $msg->body, ' Recording:') . ($rec ? " Recording: {$rec}" : '') . (filled($p['hangupCause'] ?? null) && $secs === 0 ? " ({$p['hangupCause']})" : ''))])->save();
            }

            return '';
        }

        // Outbound click-to-call: the employee answered → connect the customer.
        if ($msg && $msg->direction === 'out') {
            $msg->forceFill(['status' => 'connecting'])->save();

            return $voice->dialXml([$msg->handle], $record);
        }

        // Inbound call to the voice number.
        $caller = (string) ($p['callerNumber'] ?? '');
        $party = $this->thread->partyFor($caller);
        $c = $this->thread->conversationFor($party, $caller);
        $target = $c->assigned_to ?: $party?->customers()->value('account_manager_id');
        $phones = $target ? CommChannel::where('user_id', $target)->where('kind', 'phone')->where('is_active', true)->pluck('address')->all() : [];
        if (! $phones && filled($fallback = $this->integrations->get('voice')->setting('fallback_phone'))) {
            $phones = [$fallback];
        }
        if (! $phones && filled($org = setting('organization.phone'))) {
            $phones = [$this->e164($org)];   // last resort: the organisation phone (Settings → Organisation)
        }
        if (! $msg) {
            ConversationMessage::create([
                'conversation_id' => $c->id, 'channel' => 'call', 'direction' => 'in', 'handle' => $caller, 'status' => 'ringing',
                'body' => 'Incoming call to ' . $voice->virtualNumber() . ($phones ? ' → ' . implode(', ', $phones) : ' (nobody to ring)'),
                'provider_message_id' => $session, 'user_id' => $target, 'occurred_at' => now()->format('Y-m-d H:i:s.u'),
            ]);
            $c->forceFill(['last_message_at' => now(), 'last_inbound_at' => now(), 'last_channel' => 'call', 'last_preview' => 'Incoming call', 'unread' => $c->unread + 1])->save();
        }

        return $voice->dialXml($phones, $record);
    }

    private function voice(): ?VoiceCalls
    {
        $connector = $this->integrations->get('voice');
        $driver = $connector->enabled ? $this->integrations->instantiate($connector) : null;

        return $driver instanceof VoiceCalls ? $driver : null;
    }
}
