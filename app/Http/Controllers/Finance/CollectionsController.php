<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CollectionNote;
use App\Models\Customer;
use App\Models\User;
use App\Services\Finance\CollectionsService;
use App\Support\Pdf;
use App\Support\SimpleSheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M015 aging and statements. */
class CollectionsController extends Controller
{
    public function __construct(private CollectionsService $collections) {}

    public function aging(Request $request)
    {
        $rows = $this->collections->aging($request->query('branch'), $request->query('manager'));
        $labels = array_column(config('finance.collections.buckets'), 2);
        if ($request->query('export')) {
            return SimpleSheet::download('aging-' . today()->format('Ymd') . '.xlsx', 'Aging', array_merge(['Code', 'Customer', 'Terms', 'Credit limit'], $labels, ['Total', 'On account', 'Oldest (days)', 'Last paid']),
                $rows->map(fn ($r) => array_merge([$r['customer']->code, $r['customer']->name, $r['customer']->payment_mode === 'credit' ? $r['customer']->credit_days . ' days' : 'Cash', (float) $r['customer']->credit_limit],
                    array_map(fn ($v) => round($v, 2), $r['buckets']), [round($r['total'], 2), round($r['credit'], 2), $r['oldest'], $r['last_paid']]))->all(), ['Aging as at ' . today()->format('d M Y')]);
        }

        return view('collections.aging', ['rows' => $rows, 'labels' => $labels, 'totals' => collect($labels)->keys()->map(fn ($k) => $rows->sum(fn ($r) => $r['buckets'][$k]))->all(),
            'branches' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'managers' => User::whereIn('id', Customer::whereNotNull('account_manager_id')->distinct()->pluck('account_manager_id'))->get()->pluck('name', 'id')]);
    }

    public function statement(Request $request, Customer $customer)
    {
        [$from, $to] = $this->range($request);
        $st = $this->collections->statement($customer->load('party'), $from, $to);
        if ($request->query('pdf')) {
            return Pdf::stream('collections.statement-pdf', ['st' => $st], "statement-{$customer->code}.pdf", ['title' => "Statement {$customer->code}"]);
        }

        return view('collections.statement', ['st' => $st, 'notes' => CollectionNote::where('customer_id', $customer->id)->with('creator')->latest()->limit(50)->get()]);
    }

    public function email(Request $request, Customer $customer): RedirectResponse
    {
        [$from, $to] = $this->range($request);
        \App\Jobs\SendCustomerDocument::dispatch('statement', $customer->id . '|' . $from->toDateString() . '|' . $to->toDateString());

        return back()->with('status', 'Statement is being emailed to ' . ($customer->email ?: 'the customer') . '.');
    }

    public function note(Request $request, Customer $customer): RedirectResponse
    {
        $d = $request->validate(['kind' => ['required', Rule::in(array_keys(CollectionNote::KINDS))], 'note' => ['required', 'string', 'max:2000'],
            'promise_date' => ['nullable', 'required_if:kind,promise', 'date', 'after_or_equal:today'], 'promise_amount' => ['nullable', 'required_if:kind,promise', 'numeric', 'gt:0'],
            'next_action_on' => ['nullable', 'date', 'after_or_equal:today']]);
        $this->collections->note($customer, $d, $request->user());

        return back()->with('status', 'Noted.');
    }

    private function range(Request $request): array
    {
        $from = $request->query('from') ? Carbon::parse($request->query('from')) : today()->subMonths(3)->startOfMonth();
        $to = $request->query('to') ? Carbon::parse($request->query('to')) : today();

        return [$from->startOfDay(), $to->endOfDay()];
    }
}
