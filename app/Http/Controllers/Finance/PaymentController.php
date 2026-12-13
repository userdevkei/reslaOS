<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Allocation;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\MpesaTransaction;
use App\Models\Payment;
use App\Services\Finance\PaymentService;
use App\Support\DataTable;
use App\Support\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M010 receipts, allocations, M-Pesa matching. */
class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    public function index(): View
    {
        return view('payments.index', ['today' => Payment::where('status', 'posted')->whereDate('received_on', today())->selectRaw('method, SUM(amount) s, COUNT(*) n')->groupBy('method')->get(),
            'unmatched' => $this->payments->unmatchedMpesa()->count(), 'onAccount' => (float) Payment::where('status', 'posted')->sum('unallocated')]);
    }

    public function data(Request $request): JsonResponse
    {
        $q = Payment::query()->with('customer:id,code,name');
        match ($request->input('show') ?: 'all') {
            'today'     => $q->whereDate('received_on', today()),
            'unapplied' => $q->where('status', 'posted')->where('unallocated', '>', 0),
            'reversed'  => $q->where('status', 'reversed'),
            default     => null,
        };

        return DataTable::respond($request, $q, [
            'number'   => ['search' => ['number', 'reference'], 'order' => 'number'],
            'customer' => ['search' => fn (Builder $w, string $like) => $w->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('code', 'like', $like))],
            'date'     => ['order' => 'received_on'],
            'method'   => ['order' => 'method'],
            'amount'   => ['order' => 'amount'],
            'status'   => ['order' => 'status'],
        ], fn (Payment $p) => [
            'number'   => '<a href="' . route('payments.show', $p) . '" class="sku-link">' . e($p->number) . '</a>',
            'customer' => e($p->customer?->name) . '<div class="muted small">' . e($p->customer?->code) . '</div>',
            'date'     => e($p->received_on->format('d M Y')),
            'method'   => e($p->methodLabel()) . ($p->reference ? '<div class="muted small mono">' . e($p->reference) . '</div>' : ''),
            'amount'   => number_format((float) $p->amount, 2),
            'status'   => $p->statusBadge(),
            'actions'  => '<div class="actions"><a href="' . route('payments.pdf', $p) . '" target="_blank" class="btn btn-ghost btn-sm">Receipt</a><a href="' . route('payments.show', $p) . '" class="btn btn-secondary btn-sm">Open</a></div>',
        ], fn (Builder $q) => $q->orderByDesc('received_on')->orderByDesc('number'));
    }

    public function create(Request $request): View
    {
        $customer = $request->query('customer') ? Customer::find($request->query('customer')) : null;
        $tx = $request->query('mpesa') ? MpesaTransaction::find($request->query('mpesa')) : null;

        return view('payments.create', ['customer' => $customer, 'tx' => $tx,
            'open' => $customer ? Invoice::open()->where('customer_id', $customer->id)->orderBy('due_date')->get() : collect()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'customer_id' => ['required', Rule::exists('customers', 'id')], 'method' => ['required', Rule::in(array_keys(config('finance.payments.methods')))],
            'amount' => ['required', 'numeric', 'gt:0'], 'received_on' => ['required', 'date', 'before_or_equal:today'], 'reference' => ['nullable', 'string', 'max:60'],
            'mpesa_transaction_id' => ['nullable', Rule::exists('mpesa_transactions', 'id')], 'notes' => ['nullable', 'string', 'max:500'],
            'mode' => ['required', Rule::in(['auto', 'manual', 'none'])], 'alloc' => ['nullable', 'array'], 'alloc.*' => ['nullable', 'numeric', 'min:0'],
        ]);
        $alloc = match ($d['mode']) { 'auto' => null, 'none' => [], default => array_filter($d['alloc'] ?? [], fn ($v) => (float) $v > 0) };
        $p = $this->payments->receive(Customer::findOrFail($d['customer_id']), $d, $alloc, $request->user());

        return redirect()->route('payments.show', $p)->with('status', "{$p->number} posted.")->with('open_pdf', route('payments.pdf', $p));
    }

    public function show(Payment $payment): View
    {
        return view('payments.show', ['p' => $payment->load(['customer', 'receiver', 'reverser', 'mpesa']),
            'allocs' => Allocation::where('payment_id', $payment->id)->with(['invoice', 'creator'])->latest()->get(),
            'open' => Invoice::open()->where('customer_id', $payment->customer_id)->orderBy('due_date')->get()]);
    }

    public function pdf(Payment $payment): Response
    {
        return Pdf::stream('payments.pdf', ['payment' => $payment->load(['customer.party', 'allocations.invoice', 'receiver', 'branch'])], "{$payment->number}.pdf", ['title' => "Receipt {$payment->number}",
            'watermark' => $payment->status === 'reversed' ? 'REVERSED' : null]);
    }

    public function allocate(Request $request, Payment $payment): RedirectResponse
    {
        $d = $request->validate(['alloc' => ['nullable', 'array'], 'alloc.*' => ['nullable', 'numeric', 'min:0'], 'auto' => ['nullable', 'boolean']]);
        $request->boolean('auto') ? $this->payments->autoAllocate($payment, $request->user())
            : $this->payments->allocate($payment, array_filter($d['alloc'] ?? [], fn ($v) => (float) $v > 0), $request->user());

        return back()->with('status', 'Allocated.');
    }

    public function unallocate(Request $request, Allocation $allocation): RedirectResponse
    {
        $this->payments->unallocate($allocation, $request->user());

        return back()->with('status', 'Allocation removed.');
    }

    public function reverse(Request $request, Payment $payment): RedirectResponse
    {
        $this->payments->reverse($payment, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $request->user());

        return back()->with('status', "{$payment->number} reversed.");
    }

    public function mpesa(): View
    {
        return view('payments.mpesa', ['rows' => $this->payments->unmatchedMpesa()->limit(300)->get()]);
    }
}
