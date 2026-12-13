<?php

namespace App\Services\Finance;

use App\Models\Allocation;
use App\Models\CollectionNote;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\Workflow\Flow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** M015 aging, statements, promises to pay, overdue follow-up. */
class CollectionsService
{
    /** Per customer: buckets by days past due, total, on-account credit, last payment. */
    public function aging(?string $branchId = null, ?string $managerId = null): Collection
    {
        $buckets = config('finance.collections.buckets');
        $rows = Invoice::open()->with('customer:id,code,name,phone,email,payment_mode,credit_limit,credit_days,account_manager_id,status')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($managerId, fn ($q) => $q->whereHas('customer', fn ($c) => $c->where('account_manager_id', $managerId)))
            ->get()->groupBy('customer_id');
        $credit = Payment::where('status', 'posted')->where('unallocated', '>', 0)->selectRaw('customer_id, SUM(unallocated) s')->groupBy('customer_id')->pluck('s', 'customer_id');
        $lastPaid = Payment::where('status', 'posted')->selectRaw('customer_id, MAX(received_on) d')->groupBy('customer_id')->pluck('d', 'customer_id');

        return $rows->map(function ($invs) use ($buckets, $credit, $lastPaid) {
            $b = array_fill(0, count($buckets), 0.0);
            foreach ($invs as $i) {
                $d = $i->daysOverdue();
                foreach ($buckets as $k => [$from, $to]) {
                    if ($d >= $from && ($to === null || $d <= $to)) {
                        $b[$k] += (float) $i->balance;
                        break;
                    }
                }
            }
            $c = $invs->first()->customer;

            return ['customer' => $c, 'buckets' => $b, 'total' => array_sum($b), 'credit' => (float) ($credit[$c->id] ?? 0), 'invoices' => $invs->count(),
                    'oldest' => $invs->max(fn ($i) => $i->daysOverdue()), 'last_paid' => $lastPaid[$c->id] ?? null];
        })->sortByDesc('total')->values();
    }

    /** Statement lines with running balance; opening balance carried from before $from. */
    public function statement(Customer $c, Carbon $from, Carbon $to): array
    {
        $docs = Invoice::where('customer_id', $c->id)->whereNotIn('status', ['draft', 'pending', 'cancelled'])->get();
        $pays = Payment::where('customer_id', $c->id)->get();
        $events = collect();
        foreach ($docs as $d) {
            $events->push(['date' => $d->invoice_date, 'ref' => $d->number, 'text' => $d->isCredit() ? 'Credit note' . ($d->reason ? ' — ' . $d->reason : '') : 'Invoice' . ($d->customer_reference ? ' (your ref ' . $d->customer_reference . ')' : ''),
                'debit' => $d->isCredit() ? 0 : (float) $d->total, 'credit' => $d->isCredit() ? (float) $d->total : 0, 'due' => $d->due_date]);
        }
        foreach ($pays as $p) {
            $events->push(['date' => $p->received_on, 'ref' => $p->number, 'text' => 'Payment — ' . $p->methodLabel() . ($p->reference ? ' ' . $p->reference : ''), 'debit' => 0, 'credit' => (float) $p->amount, 'due' => null]);
            if ($p->status === 'reversed' && $p->reversed_at) {
                $events->push(['date' => $p->reversed_at->copy()->startOfDay(), 'ref' => $p->number, 'text' => 'Payment reversed — ' . $p->reversal_reason, 'debit' => (float) $p->amount, 'credit' => 0, 'due' => null]);
            }
        }
        $events = $events->sortBy(fn ($e) => $e['date']->format('Ymd') . $e['ref'])->values();
        $opening = $events->filter(fn ($e) => $e['date']->lt($from))->sum(fn ($e) => $e['debit'] - $e['credit']);
        $run = $opening;
        $lines = $events->filter(fn ($e) => $e['date']->between($from, $to))->map(function ($e) use (&$run) {
            $run += $e['debit'] - $e['credit'];

            return $e + ['balance' => round($run, 2)];
        })->values();
        $aging = $this->aging()->firstWhere(fn ($r) => $r['customer']->id === $c->id);

        return ['customer' => $c, 'from' => $from, 'to' => $to, 'opening' => round($opening, 2), 'lines' => $lines, 'closing' => round($run, 2),
                'buckets' => $aging['buckets'] ?? array_fill(0, count(config('finance.collections.buckets')), 0.0),
                'open' => Invoice::open()->where('customer_id', $c->id)->orderBy('due_date')->get()];
    }

    public function note(Customer $c, array $data, User $by): CollectionNote
    {
        $n = CollectionNote::create($data + ['customer_id' => $c->id, 'created_by' => $by->id,
            'promise_status' => ($data['kind'] ?? null) === 'promise' ? 'open' : null]);
        if (! empty($data['next_action_on'])) {
            Flow::task(['type' => 'collection_followup', 'title' => "Follow up payment: {$c->name}", 'body' => $data['note'], 'subject' => $c,
                'url' => route('collections.statement', $c), 'assignee_id' => $c->account_manager_id ?: $by->id,
                'due_hours' => max(1, (int) ceil(now()->diffInMinutes(Carbon::parse($data['next_action_on'])->setTime(9, 0), false) / 60))], $by);
        }

        return $n;
    }

    /** Daily: overdue reminders to account managers, promises kept / broken. */
    public function daily(): array
    {
        $tasks = 0;
        foreach (Invoice::open()->with('customer')->whereNotNull('due_date')->get() as $inv) {
            $d = $inv->daysOverdue();
            if (in_array($d, (array) config('finance.collections.reminder_days', [1, 7, 30]), true)) {
                Flow::task(['type' => 'collection_overdue', 'title' => "{$inv->number} is {$d} day(s) overdue — {$inv->customer->name}",
                    'body' => 'Balance KES ' . number_format((float) $inv->balance, 2), 'subject' => $inv, 'url' => route('collections.statement', $inv->customer),
                    'branch_id' => $inv->branch_id, 'due_hours' => 24]
                    + ($inv->customer->account_manager_id ? ['assignee_id' => $inv->customer->account_manager_id] : ['assignee_permission' => 'collections.manage']), \App\Support\SystemUser::get());
                $tasks++;
            }
        }
        $kept = $broken = 0;
        foreach (CollectionNote::where('promise_status', 'open')->whereDate('promise_date', '<', today())->get() as $n) {
            $paid = (float) Payment::where('customer_id', $n->customer_id)->where('status', 'posted')->whereDate('received_on', '>=', $n->created_at->toDateString())->sum('amount');
            $ok = $paid + 0.004 >= (float) ($n->promise_amount ?? 0.01);
            $n->forceFill(['promise_status' => $ok ? 'kept' : 'broken'])->save();
            $ok ? $kept++ : $broken++;
            if (! $ok) {
                Flow::task(['type' => 'collection_broken', 'title' => "Promise to pay broken: {$n->customer->name}", 'body' => 'Promised KES ' . number_format((float) $n->promise_amount, 2) . ' by ' . $n->promise_date->format('d M'),
                    'subject' => $n->customer, 'url' => route('collections.statement', $n->customer), 'assignee_id' => $n->created_by, 'priority' => 'high', 'due_hours' => 24], \App\Support\SystemUser::get());
            }
        }

        return compact('tasks', 'kept', 'broken');
    }
}
