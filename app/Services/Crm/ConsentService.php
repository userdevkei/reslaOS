<?php

namespace App\Services\Crm;

use App\Models\Consent;
use App\Models\ConsentSuppression;
use App\Models\Customer;
use App\Models\DataSubjectRequest;
use App\Models\Party;
use App\Models\PartyContact;
use App\Models\User;
use App\Services\Files\EvidenceService;
use App\Services\Numbering\DocumentNumber;
use App\Services\Parties\PartyMatcher;
use App\Services\Workflow\Flow;
use App\Services\Workflow\TaskService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M039 consent register (Kenya Data Protection Act, 2019).
 *  - Purpose- and channel-specific; every change is a new, immutable ledger row (who, when, source, wording version, evidence).
 *  - The latest row for (party, purpose, channel|all) decides. Marketing needs an opt-in; service messages do not.
 *  - Suppression list (per channel + phone/email) beats any consent: opt-out keywords, complaints, erasure.
 *  - Data-subject requests are tracked with statutory deadlines as tasks.
 */
class ConsentService
{
    public function record(Party $party, string $purpose, string $channel, string $status, string $source, ?User $by, array $extra = [], ?UploadedFile $evidence = null): Consent
    {
        if (! array_key_exists($purpose, config('crm.consent.purposes')) || ! array_key_exists($channel, config('crm.consent.channels')) || ! in_array($status, ['granted', 'withdrawn'], true)) {
            throw ValidationException::withMessages(['consent' => 'Unknown purpose, channel or status.']);
        }

        return DB::transaction(function () use ($party, $purpose, $channel, $status, $source, $by, $extra, $evidence) {
            $file = $evidence ? app(EvidenceService::class)->store($evidence, 'consent', $party, $by) : null;
            $consent = Consent::create([
                'party_id' => $party->id, 'purpose' => $purpose, 'channel' => $channel, 'status' => $status, 'source' => $source,
                'wording_version' => $extra['wording_version'] ?? ($status === 'granted' ? config("crm.consent.wording.{$purpose}.version") : null),
                'evidence_file_id' => $file?->id, 'notes' => isset($extra['notes']) ? mb_substr($extra['notes'], 0, 255) : null,
                'captured_by' => $by?->id, 'captured_at' => now()->format('Y-m-d H:i:s.u'),
            ]);
            // Re-granting marketing lifts an earlier manual / keyword suppression for that party's numbers.
            if ($status === 'granted' && $purpose === 'marketing') {
                ConsentSuppression::whereIn('handle', $this->handles($party))->whereIn('channel', $channel === 'all' ? ['sms', 'whatsapp', 'email', 'all'] : [$channel, 'all'])
                    ->whereIn('reason', ['stop_reply', 'manual'])->get()->each->delete();
            }
            $this->syncCustomerFlags($party);
            audit('consent.' . $status, ($status === 'granted' ? 'Consent granted: ' : 'Consent withdrawn: ') . config("crm.consent.purposes.{$purpose}") . ' by ' . config("crm.consent.channels.{$channel}") . " ({$source})",
                $party, [], [], ['party_id' => $party->id, 'purpose' => $purpose, 'channel' => $channel]);
            Flow::event('consent.' . $status, $party, ['purpose' => $purpose, 'channel' => $channel, 'source' => $source]);

            return $consent;
        });
    }

    /** Current state: [purpose][channel] => Consent|null (latest entry; 'all' rows apply to every channel). */
    public function matrix(Party $party): array
    {
        $rows = Consent::where('party_id', $party->id)->orderBy('captured_at')->get();
        $out = [];
        foreach (array_keys(config('crm.consent.purposes')) as $purpose) {
            foreach (array_keys(config('crm.consent.channels')) as $channel) {
                $out[$purpose][$channel] = $rows->filter(fn ($r) => $r->purpose === $purpose && ($r->channel === $channel || ($channel !== 'all' && $r->channel === 'all')))->last();
            }
        }

        return $out;
    }

    /**
     * May we contact this person for this purpose on this channel?
     * Service purposes need no opt-in; everything respects the suppression list for marketing.
     */
    public function allows(?Party $party, ?string $handle, string $purpose, string $channel): bool
    {
        if ($purpose === 'marketing' && $this->isSuppressed($channel, $handle ?? '', $party)) {
            return false;
        }
        if (in_array($purpose, config('crm.consent.no_opt_in_needed', []), true)) {
            return true;
        }
        if (! $party) {
            return false;
        }
        $latest = Consent::where(['party_id' => $party->id, 'purpose' => $purpose])->whereIn('channel', [$channel, 'all'])->orderByDesc('captured_at')->first();

        return $latest?->status === 'granted';
    }

    public function isSuppressed(string $channel, string $handle, ?Party $party = null): bool
    {
        $handles = array_filter([$this->normalise($channel, $handle), ...($party ? $this->handles($party) : [])]);

        return $handles && ConsentSuppression::whereIn('handle', $handles)->whereIn('channel', [$channel, 'all'])->exists();
    }

    public function suppress(string $channel, string $handle, string $reason, ?Party $party, ?User $by, ?string $notes = null): ConsentSuppression
    {
        $norm = $this->normalise($channel, $handle) ?? throw ValidationException::withMessages(['handle' => 'Enter a valid phone number or email.']);

        return ConsentSuppression::updateOrCreate(['channel' => $channel, 'handle' => $norm],
            ['reason' => $reason, 'party_id' => $party?->id, 'notes' => $notes, 'created_by' => $by?->id]);
    }

    /** Inbound opt-out keyword ("STOP"): suppress the number and withdraw marketing consent for that channel. */
    public function handleOptOutKeyword(string $channel, string $handle, ?Party $party, ?string $body): bool
    {
        $text = strtoupper(trim(preg_replace('/\s+/', ' ', (string) $body)));
        if (! in_array($text, array_map('strtoupper', config('crm.consent.stop_keywords', [])), true)) {
            return false;
        }
        $this->suppress($channel, $handle, 'stop_reply', $party, null, "Replied \"{$text}\"");
        if ($party) {
            $this->record($party, 'marketing', $channel, 'withdrawn', 'system', null, ['notes' => "Opt-out keyword \"{$text}\" received"]);
        }

        return true;
    }

    /** Keep the customer's quick flags (used on screens) in line with the register. */
    public function syncCustomerFlags(Party $party): void
    {
        $customers = Customer::where('party_id', $party->id)->get();
        if ($customers->isEmpty()) {
            return;
        }
        $flags = [];
        foreach (['sms', 'email', 'whatsapp'] as $ch) {
            $latest = Consent::where(['party_id' => $party->id, 'purpose' => 'marketing'])->whereIn('channel', [$ch, 'all'])->orderByDesc('captured_at')->first();
            $flags['consent_' . $ch] = $latest?->status === 'granted';
        }
        $customers->each(fn (Customer $c) => $c->forceFill($flags + ['consent_updated_at' => now()])->saveQuietly());
    }

    /** Customer form ticks → ledger entries for what changed. */
    public function fromCustomerForm(Customer $customer, array $before, User $by, ?string $source): void
    {
        foreach (['sms', 'email', 'whatsapp'] as $ch) {
            $now = (bool) $customer->{'consent_' . $ch};
            if ($now !== (bool) ($before['consent_' . $ch] ?? false)) {
                $this->record($customer->party, 'marketing', $ch, $now ? 'granted' : 'withdrawn', 'verbal', $by, ['notes' => $source ? "Customer form: {$source}" : 'Customer form']);
            }
        }
    }

    /* ---------------- data-subject requests ---------------- */

    public function openRequest(array $data, ?Party $party, User $by): DataSubjectRequest
    {
        return DB::transaction(function () use ($data, $party, $by) {
            $days = (int) config("crm.consent.dsr_due_days.{$data['type']}", 14);
            $received = isset($data['received_at']) ? \Illuminate\Support\Carbon::parse($data['received_at']) : now();
            $dsr = DataSubjectRequest::create([
                'number' => DocumentNumber::next('DSR'), 'party_id' => $party?->id, 'requester_name' => $data['requester_name'], 'contact' => $data['contact'],
                'type' => $data['type'], 'details' => $data['details'], 'identity_check' => $data['identity_check'] ?? null,
                'received_at' => $received, 'due_at' => $received->copy()->addDays($days), 'status' => 'open', 'created_by' => $by->id,
            ]);
            app(TaskService::class)->open([
                'type' => 'follow_up', 'title' => "Data-subject request {$dsr->number}: " . config("crm.consent.dsr_types.{$dsr->type}") . " — {$dsr->requester_name}",
                'body' => mb_substr($dsr->details, 0, 300) . "\nDue " . $dsr->due_at->format('d M Y'), 'subject' => $dsr, 'url' => route('consent.requests.show', $dsr),
                'assignee_permission' => 'consent.dsr', 'priority' => 'high', 'due_hours' => max(1, (int) now()->diffInHours($dsr->due_at, false)),
            ], $by);

            return $dsr;
        });
    }

    public function closeRequest(DataSubjectRequest $dsr, string $status, string $outcome, User $by, ?UploadedFile $evidence = null): void
    {
        DB::transaction(function () use ($dsr, $status, $outcome, $by, $evidence) {
            $file = $evidence ? app(EvidenceService::class)->store($evidence, 'dsr', $dsr, $by) : null;
            $dsr->forceFill(['status' => $status, 'outcome' => $outcome, 'handled_by' => $by->id, 'completed_at' => in_array($status, ['completed', 'rejected'], true) ? now() : null,
                             'evidence_file_id' => $file?->id ?? $dsr->evidence_file_id])->save();
            if (in_array($status, ['completed', 'rejected'], true)) {
                Flow::done($dsr, null, 'done', $by, ucfirst($status));
            }
            // Objection / erasure: stop all marketing to this person.
            if ($status === 'completed' && in_array($dsr->type, ['objection', 'erasure'], true) && $dsr->party) {
                $this->record($dsr->party, 'marketing', 'all', 'withdrawn', 'system', $by, ['notes' => "{$dsr->number} ({$dsr->type})"]);
                foreach ($this->handles($dsr->party) as $h) {
                    $this->suppress(str_contains($h, '@') ? 'email' : 'all', $h, $dsr->type === 'erasure' ? 'erasure' : 'complaint', $dsr->party, $by, $dsr->number);
                }
            }
        });
    }

    /** Personal data held about a party (for access / portability requests). */
    public function export(Party $party): array
    {
        $party->load(['contacts', 'customers.vehicles', 'consents']);

        return [
            'party'     => $party->only(['id', 'kind', 'display_name', 'legal_name', 'first_name', 'last_name', 'kra_pin', 'phone', 'phone_alt', 'email', 'address', 'city', 'country', 'created_at']),
            'contacts'  => $party->contacts->map->only(['name', 'title', 'phone', 'email'])->all(),
            'customers' => $party->customers->map(fn ($c) => $c->only(['code', 'type', 'payment_mode', 'credit_limit', 'created_at']) + ['vehicles' => $c->vehicles->map->only(['registration', 'vin', 'year'])->all()])->all(),
            'consents'  => $party->consents->map->only(['purpose', 'channel', 'status', 'source', 'wording_version', 'captured_at'])->all(),
            'messages'  => \App\Models\ConversationMessage::whereHas('conversation', fn ($q) => $q->where('party_id', $party->id))->orderBy('occurred_at')
                ->get(['channel', 'direction', 'body', 'occurred_at'])->toArray(),
            'quotations' => \App\Models\Quotation::whereIn('customer_id', $party->customers->pluck('id'))->get(['number', 'version', 'quote_date', 'total', 'status'])->toArray(),
            'orders'    => \App\Models\SalesOrder::whereIn('customer_id', $party->customers->pluck('id'))->get(['number', 'order_date', 'total', 'status'])->toArray(),
        ];
    }

    /* ---------------- helpers ---------------- */

    public function handles(Party $party): array
    {
        $contacts = PartyContact::where('party_id', $party->id)->get(['phone_norm', 'email_norm']);

        return array_values(array_unique(array_filter([$party->phone_norm, $party->email_norm, ...$contacts->pluck('phone_norm')->all(), ...$contacts->pluck('email_norm')->all()])));
    }

    public function normalise(string $channel, ?string $handle): ?string
    {
        return $channel === 'email' || str_contains((string) $handle, '@') ? PartyMatcher::email($handle) : PartyMatcher::phone($handle);
    }
}
