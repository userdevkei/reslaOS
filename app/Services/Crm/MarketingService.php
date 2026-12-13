<?php

namespace App\Services\Crm;

use App\Jobs\SendCampaignMessages;
use App\Models\CampaignRecipient;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\MarketingActivity;
use App\Models\MarketingPlan;
use App\Models\User;
use App\Services\Workflow\Flow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M020 weekly marketing plan: objectives, budget and dated activities per week (and branch), approved before it runs.
 *  - Each activity has an attribution code; leads carrying it are counted against the activity (cost per lead).
 *  - SMS / WhatsApp activities send to a customer segment, only to people with marketing consent for that channel
 *    and not on the suppression list (M039); everyone left out is recorded with the reason.
 */
class MarketingService
{
    public function __construct(private ConsentService $consent) {}

    public function createPlan(array $data, User $by): MarketingPlan
    {
        $week = Carbon::parse($data['week_start'])->startOfWeek(Carbon::MONDAY)->toDateString();
        if (MarketingPlan::where('week_start', $week)->where('branch_id', $data['branch_id'] ?? null)->exists()) {
            throw ValidationException::withMessages(['week_start' => 'There is already a plan for that week' . (filled($data['branch_id'] ?? null) ? ' and branch' : '') . '.']);
        }

        return MarketingPlan::create(['week_start' => $week, 'branch_id' => $data['branch_id'] ?? null, 'title' => $data['title'],
            'objectives' => $data['objectives'] ?? null, 'budget' => 0, 'status' => 'draft', 'created_by' => $by->id]);
    }

    public function saveActivity(MarketingPlan $plan, array $data, ?MarketingActivity $activity = null): MarketingActivity
    {
        if (! in_array($plan->status, ['draft', 'approved'], true)) {
            throw ValidationException::withMessages(['plan' => 'This plan can no longer be changed.']);
        }
        if ($activity && $activity->status !== 'planned') {
            throw ValidationException::withMessages(['activity' => 'Activities already sent cannot be edited (cost and notes still can).']);
        }
        $activity ??= new MarketingActivity(['plan_id' => $plan->id, 'status' => 'planned', 'code' => $this->code($plan)]);
        $activity->fill(array_intersect_key($data, array_flip(['channel', 'title', 'offer', 'message', 'whatsapp_template', 'audience', 'scheduled_at', 'owner_id', 'budget', 'target_leads', 'notes'])))->save();
        $this->rebudget($plan);

        // A budget increase after approval sends the plan back for approval.
        return $activity;
    }

    public function recordResult(MarketingActivity $activity, array $data): void
    {
        $activity->fill(array_intersect_key($data, array_flip(['actual_cost', 'notes'])));
        if (filled($data['status'] ?? null) && in_array($data['status'], ['done', 'cancelled'], true) && $activity->status === 'planned') {
            $activity->status = $data['status'];
        }
        $activity->save();
    }

    /* ---------------- audience ---------------- */

    public function audienceQuery(array $a): Builder
    {
        return Customer::query()->where('status', 'active')
            ->when(! empty($a['types']), fn ($q) => $q->whereIn('type', (array) $a['types']))
            ->when(! empty($a['branch_id']), fn ($q) => $q->where('branch_id', $a['branch_id']))
            ->when(! empty($a['payment_mode']), fn ($q) => $q->where('payment_mode', $a['payment_mode']))
            ->when(! empty($a['vehicle_model_ids']), fn ($q) => $q->whereHas('vehicles', fn ($v) => $v->where('is_active', true)->whereIn('vehicle_model_id', (array) $a['vehicle_model_ids'])))
            ->when(! empty($a['ordered_within_days']), fn ($q) => $q->whereHas('orders', fn ($o) => $o->whereIn('status', ['confirmed', 'completed', 'closed'])->where('order_date', '>=', now()->subDays((int) $a['ordered_within_days']))))
            ->when(! empty($a['not_ordered_days']), fn ($q) => $q->whereDoesntHave('orders', fn ($o) => $o->where('order_date', '>=', now()->subDays((int) $a['not_ordered_days']))));
    }

    /** @return array{total:int, eligible:int, no_consent:int, suppressed:int, no_phone:int} */
    public function preview(MarketingActivity $activity): array
    {
        $counts = ['total' => 0, 'eligible' => 0, 'no_consent' => 0, 'suppressed' => 0, 'no_phone' => 0];
        $this->audienceQuery($activity->audience ?? [])->with('party')->chunkById(500, function ($customers) use ($activity, &$counts) {
            foreach ($customers as $c) {
                $counts['total']++;
                $counts[$this->eligibility($c, $activity->channel)[0]]++;
            }
        });

        return $counts;
    }

    /** Build the recipient list and start sending (plan must be approved). */
    public function send(MarketingActivity $activity, User $by): array
    {
        $plan = $activity->plan;
        if ($plan->status !== 'approved') {
            throw ValidationException::withMessages(['activity' => 'The plan must be approved before anything is sent.']);
        }
        if (! $activity->isSendable() || $activity->status !== 'planned') {
            throw ValidationException::withMessages(['activity' => 'Only planned SMS / WhatsApp activities can be sent.']);
        }
        if ($activity->channel === 'sms' && blank($activity->message)) {
            throw ValidationException::withMessages(['message' => 'Write the SMS text first.']);
        }
        if ($activity->channel === 'whatsapp' && blank($activity->whatsapp_template)) {
            throw ValidationException::withMessages(['whatsapp_template' => 'Marketing on WhatsApp must use an approved template — enter its name.']);
        }

        $counts = ['eligible' => 0, 'no_consent' => 0, 'suppressed' => 0, 'no_phone' => 0];
        DB::transaction(function () use ($activity, &$counts) {
            $this->audienceQuery($activity->audience ?? [])->with('party')->chunkById(500, function ($customers) use ($activity, &$counts) {
                foreach ($customers as $c) {
                    [$state, $handle] = $this->eligibility($c, $activity->channel);
                    $counts[$state]++;
                    if ($state === 'no_phone') {
                        continue;
                    }
                    CampaignRecipient::firstOrCreate(['activity_id' => $activity->id, 'handle' => $handle], [
                        'party_id' => $c->party_id, 'customer_id' => $c->id,
                        'status' => match ($state) { 'eligible' => 'queued', 'suppressed' => 'skipped_suppressed', default => 'skipped_no_consent' },
                    ]);
                }
            });
            $activity->forceFill(['status' => 'sending', 'skipped_count' => $counts['no_consent'] + $counts['suppressed']])->save();
        });
        audit('updated', "Campaign {$activity->code} started: {$counts['eligible']} recipient(s), " . ($counts['no_consent'] + $counts['suppressed']) . ' left out (no consent / opted out)', $activity, [], [], $counts);
        SendCampaignMessages::dispatch($activity->id, $by->id);

        return $counts;
    }

    /** Job body: send one chunk; returns how many are still queued. */
    public function sendChunk(MarketingActivity $activity, ?User $by): int
    {
        $sender = app(\App\Services\Messaging\MessageSender::class);
        $footer = config('crm.consent.sms_footer');
        CampaignRecipient::where(['activity_id' => $activity->id, 'status' => 'queued'])->limit((int) config('crm.marketing.send_chunk', 50))->get()
            ->each(function (CampaignRecipient $r) use ($activity, $sender, $by, $footer) {
                // Consent re-checked at send time (someone may have opted out since the list was built).
                if (! $this->consent->allows($r->party, $r->handle, 'marketing', $activity->channel)) {
                    $r->forceFill(['status' => 'skipped_no_consent'])->save();
                    $activity->increment('skipped_count');

                    return;
                }
                try {
                    $name = $r->party?->first_name ?: ($r->party?->display_name ?? '');
                    $msg = $activity->channel === 'sms'
                        ? $sender->sms($r->handle, trim(str_replace('{name}', $name, $activity->message)) . ($footer && ! str_contains(strtoupper($activity->message), 'STOP') ? "\n{$footer}" : ''), $activity, $by)
                        : $sender->whatsappTemplate($r->handle, $activity->whatsapp_template, 'en', [], $activity, $by);
                    $r->forceFill(['status' => $msg->status === 'failed' ? 'failed' : 'sent', 'outbound_message_id' => $msg->id, 'error' => $msg->error ? mb_substr($msg->error, 0, 255) : null])->save();
                    $activity->increment($msg->status === 'failed' ? 'failed_count' : 'sent_count');
                } catch (\Throwable $e) {
                    $r->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 255)])->save();
                    $activity->increment('failed_count');
                }
            });

        $left = CampaignRecipient::where(['activity_id' => $activity->id, 'status' => 'queued'])->count();
        if ($left === 0) {
            $activity->forceFill(['status' => 'done'])->save();
            Flow::event('marketing.activity_sent', $activity, ['sent' => $activity->sent_count, 'failed' => $activity->failed_count, 'skipped' => $activity->skipped_count]);
        }

        return $left;
    }

    /* ---------------- results ---------------- */

    public function results(MarketingPlan $plan): array
    {
        $out = [];
        foreach ($plan->activities as $a) {
            $leads = Lead::where('marketing_activity_id', $a->id);
            $won = (clone $leads)->where('stage', 'won')->count();
            $count = $leads->count();
            $out[$a->id] = ['leads' => $count, 'won' => $won, 'cpl' => $count && (float) $a->actual_cost > 0 ? round((float) $a->actual_cost / $count, 2) : null,
                            'value_won' => (float) Lead::where('marketing_activity_id', $a->id)->where('stage', 'won')->sum('estimated_value')];
        }

        return $out;
    }

    /* ---------------- workflow hooks & guards ---------------- */

    public function submitBlocker(MarketingPlan $plan, User $user): ?string
    {
        return $plan->activities()->exists() ? null : 'Add at least one activity.';
    }

    /** close → the review note is the plan's results write-up. */
    public function onClosed(MarketingPlan $plan, User $user, ?string $note = null): void
    {
        $plan->forceFill(['review' => $note])->save();
        $plan->activities()->where('status', 'planned')->update(['status' => 'cancelled']);
    }

    /** [state, handle]: eligible | no_consent | suppressed | no_phone */
    private function eligibility(Customer $c, string $channel): array
    {
        $phone = $c->party?->phone ?? $c->phone ?? $c->party?->contacts()->where('is_primary', true)->value('phone');
        $handle = $this->consent->normalise($channel, $phone);
        if (! $handle) {
            return ['no_phone', null];
        }
        if ($this->consent->isSuppressed($channel, $handle, $c->party)) {
            return ['suppressed', $handle];
        }

        return [$this->consent->allows($c->party, $handle, 'marketing', $channel) ? 'eligible' : 'no_consent', $handle];
    }

    private function rebudget(MarketingPlan $plan): void
    {
        $plan->forceFill(['budget' => (float) $plan->activities()->sum('budget')])->save();
    }

    private function code(MarketingPlan $plan): string
    {
        $base = 'MKT-' . $plan->week_start->format('o') . 'W' . str_pad((string) $plan->week_start->isoWeek(), 2, '0', STR_PAD_LEFT) . ($plan->branch ? '-' . $plan->branch->code : '');
        $n = MarketingActivity::where('code', 'like', $base . '-%')->count() + 1;
        do {
            $code = strtoupper($base . '-' . str_pad((string) $n++, 2, '0', STR_PAD_LEFT));
        } while (MarketingActivity::where('code', $code)->exists());

        return $code;
    }
}
