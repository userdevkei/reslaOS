<?php

namespace App\Services\Crm;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\MarketingActivity;
use App\Models\Party;
use App\Models\Task;
use App\Models\User;
use App\Services\Customers\CustomerService;
use App\Services\Numbering\DocumentNumber;
use App\Services\Parties\PartyMatcher;
use App\Services\Workflow\Flow;
use App\Services\Workflow\TaskService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M012 leads: capture → qualify → propose → won / lost, always with an owner and a dated next action.
 *  - Duplicates: an open lead with the same phone/email is flagged; known people are linked to their party/customer.
 *  - Next actions become tasks for the owner (the previous one is closed); first contact SLA escalates.
 *  - Score (0–100) from interest, value, completeness, engagement and stage.
 *  - Convert creates or links the customer; a quotation linked to the lead marks it won when accepted.
 */
class LeadService
{
    public function __construct(private ThreadService $thread) {}

    public const FIELDS = ['title', 'interest', 'name', 'company', 'phone', 'email', 'source', 'marketing_activity_id', 'vehicle_model_id',
                           'estimated_value', 'owner_id', 'agent_id', 'branch_id', 'customer_id'];

    /** Open leads that look like the same person. */
    public function duplicates(array $data, ?string $exceptId = null): Collection
    {
        $phone = PartyMatcher::phone($data['phone'] ?? null);
        $email = PartyMatcher::email($data['email'] ?? null);
        if (! $phone && ! $email) {
            return collect();
        }

        return Lead::whereNotIn('stage', ['won', 'lost'])->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->where(fn ($q) => $q->when($phone, fn ($w) => $w->orWhere('phone_norm', $phone))->when($email, fn ($w) => $w->orWhere('email', $email)))
            ->with('owner:id,first_name,last_name')->limit(5)->get();
    }

    public function create(array $data, User $by, bool $confirmed = false): Lead
    {
        if (! $confirmed && ($dupes = $this->duplicates($data))->isNotEmpty()) {
            throw ValidationException::withMessages(['duplicates' => 'An open lead already exists for this contact: '
                . $dupes->map(fn ($l) => "{$l->number} ({$l->title}, owner " . ($l->owner?->name ?? 'none') . ')')->implode('; ') . '. Log an activity on it, or tick "Create anyway".']);
        }

        return DB::transaction(function () use ($data, $by) {
            $data = $this->clean($data);
            $party = $this->thread->partyFor($data['phone'] ?? null) ?? $this->thread->partyFor($data['email'] ?? null);
            if ($code = $data['campaign_code'] ?? null) {
                $data['marketing_activity_id'] ??= MarketingActivity::where('code', strtoupper($code))->value('id');
            }
            unset($data['campaign_code']);

            $lead = Lead::create($data + [
                'number' => DocumentNumber::next('LEAD'), 'stage' => 'new', 'probability' => config('crm.leads.probability.new'),
                'party_id' => $party?->id, 'customer_id' => $data['customer_id'] ?? ($party ? Customer::where('party_id', $party->id)->value('id') : null),
                'owner_id' => $data['owner_id'] ?? $by->id, 'created_by' => $by->id,
            ]);
            $this->rescore($lead);
            $this->activity($lead, 'note', 'Lead created' . ($lead->source ? ' from ' . config("crm.leads.sources.{$lead->source}", $lead->source) : ''), $by);
            if ($lead->owner_id && $lead->owner_id !== $by->id) {
                Flow::notify($lead->owner_id, "New lead {$lead->number}: {$lead->title}", "{$lead->name} · " . ($lead->phone ?? $lead->email ?? ''), route('leads.show', $lead));
            }
            // First contact within the SLA.
            $this->setNextAction($lead, 'First contact', now()->addHours((int) config('crm.leads.first_contact_hours', 2)), $by);
            Flow::event('lead.created', $lead, ['source' => $lead->source, 'interest' => $lead->interest]);

            return $lead;
        });
    }

    public function update(Lead $lead, array $data, User $by): Lead
    {
        $this->assertOpen($lead);
        $before = $lead->owner_id;
        $lead->fill($this->clean($data))->save();
        if ($lead->owner_id && $lead->owner_id !== $before) {
            $this->activity($lead, 'note', 'Owner changed to ' . ($lead->owner?->name ?? '—'), $by);
            Task::open()->where(['subject_type' => $lead->getMorphClass(), 'subject_id' => $lead->id])->update(['assignee_id' => $lead->owner_id]);
            Flow::notify($lead->owner_id, "Lead {$lead->number} assigned to you", $lead->title, route('leads.show', $lead));
        }
        $this->rescore($lead);

        return $lead;
    }

    /** Log a call/visit/message; optionally move stage and set the next action. */
    public function log(Lead $lead, array $data, User $by): void
    {
        $this->assertOpen($lead);
        DB::transaction(function () use ($lead, $data, $by) {
            $this->activity($lead, $data['kind'], $data['body'], $by);
            if (! $lead->first_contact_at && $data['kind'] !== 'note') {
                $lead->first_contact_at = now();
                if ($lead->stage === 'new') {
                    $this->moveStage($lead, 'contacted', $by, null, false);
                }
            }
            if (filled($data['stage'] ?? null) && $data['stage'] !== $lead->stage && ! in_array($data['stage'], ['won', 'lost', 'deferred'], true)) {
                if ($lead->stage === 'deferred') {
                    $lead->fill(['deferred_until' => null]);   // working it again before the date
                }
                $this->moveStage($lead, $data['stage'], $by, null, false);
            }
            if (filled($data['next_action'] ?? null)) {
                $this->setNextAction($lead, $data['next_action'], \Illuminate\Support\Carbon::parse($data['next_action_at']), $by);
            } else {
                Flow::done($lead, 'follow_up', 'done', $by, 'Activity logged');
                $lead->fill(['next_action' => null, 'next_action_at' => null, 'task_id' => null]);
            }
            $lead->save();
            $this->rescore($lead);
        });
    }

    public function moveStage(Lead $lead, string $stage, User $by, ?string $note = null, bool $save = true): void
    {
        if (! array_key_exists($stage, config('crm.leads.stages'))) {
            throw ValidationException::withMessages(['stage' => 'Unknown stage.']);
        }
        $from = $lead->stage;
        $lead->fill(['stage' => $stage, 'probability' => config("crm.leads.probability.{$stage}", $lead->probability)]);
        if (in_array($stage, ['won', 'lost'], true)) {
            $lead->closed_at = now();
            Flow::done($lead, null, 'done', $by, 'Lead ' . $stage);
            $lead->fill(['next_action' => null, 'next_action_at' => null, 'task_id' => null]);
        }
        if ($save) {
            $lead->save();
            $this->rescore($lead);
        }
        $this->activity($lead, 'stage', config("crm.leads.stages.{$from}.0", $from) . ' → ' . config("crm.leads.stages.{$stage}.0", $stage) . ($note ? ": {$note}" : ''), $by);
        Flow::event('lead.' . $stage, $lead, ['from' => $from]);
    }

    public function lose(Lead $lead, string $reason, ?string $note, User $by): void
    {
        $this->assertOpen($lead);
        $lead->fill(['lost_reason' => $reason, 'lost_note' => $note]);
        $this->moveStage($lead, 'lost', $by, config("crm.leads.lost_reasons.{$reason}", $reason) . ($note ? " — {$note}" : ''));
    }

    public function win(Lead $lead, User $by, ?string $note = null): void
    {
        if ($lead->stage !== 'won') {
            $this->moveStage($lead, 'won', $by, $note);
        }
    }

    /** Create (or link) the customer for this lead. */
    public function convert(Lead $lead, User $by, array $customerData = []): Customer
    {
        if ($lead->customer) {
            return $lead->customer;
        }

        return DB::transaction(function () use ($lead, $by, $customerData) {
            $service = app(CustomerService::class);
            $existing = $lead->party_id ? Customer::where('party_id', $lead->party_id)->first() : null;
            $customer = $existing ?? $service->create(
                ['kind' => $lead->company ? 'organization' : 'person', 'display_name' => $lead->company ?: $lead->name,
                 'first_name' => $lead->company ? null : explode(' ', $lead->name)[0], 'last_name' => $lead->company ? null : (trim(substr($lead->name, strpos($lead->name . ' ', ' '))) ?: null),
                 'phone' => $lead->phone, 'email' => $lead->email],
                $customerData + ['type' => $lead->interest === 'fleet' ? 'fleet' : 'retail', 'branch_id' => $lead->branch_id, 'account_manager_id' => $lead->owner_id,
                                 'source' => in_array($lead->source, array_keys(config('sales.customer_sources')), true) ? $lead->source : null],
                $by, $lead->party_id, true);
            if ($lead->company && ! $existing && $customer->party) {
                app(\App\Services\Parties\PartyService::class)->saveContact($customer->party, ['name' => $lead->name, 'phone' => $lead->phone, 'email' => $lead->email, 'is_primary' => true]);
            }
            $lead->forceFill(['customer_id' => $customer->id, 'party_id' => $customer->party_id])->save();
            if ($lead->stage === 'new' || $lead->stage === 'contacted') {
                $this->moveStage($lead, 'qualified', $by, 'Converted to customer ' . $customer->code);
            } else {
                $this->activity($lead, 'note', 'Converted to customer ' . $customer->code, $by);
            }

            return $customer;
        });
    }

    /** Quotation accepted (M007 hook) → the linked lead is won. */
    public function quotationAccepted(?string $leadId, User $by, string $reference): void
    {
        if ($leadId && ($lead = Lead::find($leadId)) && $lead->isOpen()) {
            $this->win($lead, $by, "Quotation {$reference} accepted");
        }
    }

    public function setNextAction(Lead $lead, string $action, \Illuminate\Support\Carbon $when, User $by): void
    {
        Flow::done($lead, 'follow_up', 'done', $by, 'Replaced by a new next action');
        $task = app(TaskService::class)->open([
            'type' => 'follow_up', 'title' => "{$action} — {$lead->name} ({$lead->number})", 'body' => $lead->title, 'subject' => $lead,
            'url' => route('leads.show', $lead), 'assignee_id' => $lead->owner_id ?? $by->id, 'branch_id' => $lead->branch_id,
            'due_hours' => max(1, (int) ceil(now()->diffInMinutes($when, false) / 60)), 'notify' => $lead->owner_id !== $by->id,
        ], $by);
        $lead->forceFill(['next_action' => mb_substr($action, 0, 190), 'next_action_at' => $when, 'task_id' => $task->id])->save();
    }

    /** 0–100: interest & value (40), completeness (15), engagement recency (25), stage (20). */
    public function rescore(Lead $lead): void
    {
        $score = match ($lead->interest) { 'vehicle', 'fleet' => 20, 'parts', 'service' => 12, default => 6 };
        $v = (float) $lead->estimated_value;
        $score += $v >= 1000000 ? 20 : ($v >= 200000 ? 15 : ($v >= 50000 ? 10 : ($v > 0 ? 5 : 0)));
        $score += ($lead->phone ? 7 : 0) + ($lead->email ? 4 : 0) + ($lead->company ? 4 : 0);
        $last = LeadActivity::where('lead_id', $lead->id)->whereNotIn('kind', ['note', 'stage'])->max('created_at');
        $score += $last ? ($last >= now()->subDays(3) ? 25 : ($last >= now()->subDays(14) ? 15 : 5)) : 0;
        $score += ['new' => 0, 'contacted' => 5, 'qualified' => 12, 'proposal' => 20, 'deferred' => 0, 'won' => 20, 'lost' => 0][$lead->stage] ?? 0;
        $score = min(100, $score);
        if ($lead->score !== $score) {
            $lead->forceFill(['score' => $score])->saveQuietly();
        }
    }

    public function activity(Lead $lead, string $kind, string $body, ?User $by): void
    {
        LeadActivity::create(['lead_id' => $lead->id, 'kind' => $kind, 'body' => mb_substr($body, 0, 5000), 'user_id' => $by?->id, 'created_at' => now()->format('Y-m-d H:i:s.u')]);
    }

    /** FR-04: park an open lead until a date, with a reason; it comes back to its previous stage on that date. */
    public function defer(Lead $lead, string $reason, \Illuminate\Support\Carbon $until, ?string $note, User $by): void
    {
        $this->assertOpen($lead);
        if (! array_key_exists($reason, config('crm.leads.defer_reasons'))) {
            throw ValidationException::withMessages(['defer_reason' => 'Choose a reason.']);
        }
        if ($until->lte(today())) {
            throw ValidationException::withMessages(['deferred_until' => 'Pick a date after today.']);
        }
        DB::transaction(function () use ($lead, $reason, $until, $note, $by) {
            $before = $lead->stage === 'deferred' ? ($lead->stage_before_defer ?? 'contacted') : $lead->stage;
            Flow::done($lead, 'follow_up', 'done', $by, 'Lead deferred');
            $lead->fill(['defer_reason' => $reason, 'defer_note' => $note ? mb_substr($note, 0, 255) : null, 'deferred_until' => $until->toDateString(),
                         'stage_before_defer' => $before, 'next_action' => 'Re-open: ' . config("crm.leads.defer_reasons.{$reason}"), 'next_action_at' => $until->copy()->setTime(9, 0), 'task_id' => null]);
            $this->moveStage($lead, 'deferred', $by, config("crm.leads.defer_reasons.{$reason}") . ' until ' . $until->format('d M Y') . ($note ? " — {$note}" : ''));
            audit('lead.deferred', "{$lead->number} deferred until {$until->format('d M Y')}", $lead, ['stage' => $before], ['stage' => 'deferred', 'deferred_until' => $until->toDateString()], ['reason' => $reason]);
        });
    }

    /** Scheduled (crm:housekeeping leads): deferred leads whose date has come go back to their stage with a follow-up task. */
    public function reactivateDeferred(): int
    {
        $n = 0;
        $system = \App\Support\SystemUser::get();
        Lead::where('stage', 'deferred')->whereNotNull('deferred_until')->whereDate('deferred_until', '<=', today())->limit(500)->get()
            ->each(function (Lead $lead) use ($system, &$n) {
                DB::transaction(function () use ($lead, $system) {
                    $back = $lead->stage_before_defer && ! in_array($lead->stage_before_defer, ['won', 'lost', 'deferred'], true) ? $lead->stage_before_defer : 'contacted';
                    $reason = config("crm.leads.defer_reasons.{$lead->defer_reason}", 'Deferred');
                    $lead->fill(['deferred_until' => null]);
                    $this->moveStage($lead, $back, $system, "Re-activated after deferral ({$reason})");
                    $this->setNextAction($lead, 'Follow up — deferred lead is due (' . $reason . ')', now()->addHours(4), $system);
                });
                $n++;
            });

        return $n;
    }

    /** Scheduled: new leads past the first-contact SLA → escalate to owner and lead managers. */
    public function escalateUncontacted(): int
    {
        $n = 0;
        Lead::where('stage', 'new')->whereNull('first_contact_at')->where('created_at', '<', now()->subHours((int) config('crm.leads.first_contact_hours', 2)))
            ->where('created_at', '>', now()->subDays(7))->get()
            ->each(function (Lead $lead) use (&$n) {
                $key = "lead-sla-{$lead->id}";
                if (cache()->add($key, 1, now()->addDay())) {
                    app(\App\Services\Workflow\Notifier::class)->send(app(\App\Services\Access\AccessService::class)->usersWithPermission('leads.view_all'),
                        "Lead {$lead->number} not contacted", "{$lead->name} · {$lead->title} · created " . $lead->created_at->diffForHumans(),
                        route('leads.show', $lead), 'warning', true, 'alert');
                    $n++;
                }
            });

        return $n;
    }

    private function clean(array $data): array
    {
        $out = array_intersect_key($data, array_flip([...self::FIELDS, 'campaign_code']));
        if (array_key_exists('phone', $out)) {
            $out['phone_norm'] = PartyMatcher::phone($out['phone']);
        }
        if (array_key_exists('email', $out)) {
            $out['email'] = PartyMatcher::email($out['email']);
        }

        return $out;
    }

    private function assertOpen(Lead $lead): void
    {
        if (! $lead->isOpen()) {
            throw ValidationException::withMessages(['lead' => "{$lead->number} is closed ({$lead->stage})."]);
        }
    }
}
