<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Allocation;
use App\Models\Invoice;
use App\Models\SalesOrder;
use App\Services\Finance\EtimsService;
use App\Services\Finance\InvoiceService;
use App\Services\Finance\PaymentService;
use App\Support\DataTable;
use App\Support\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** M009 invoices & credit notes. */
class InvoiceController extends Controller
{
    public function __construct(private InvoiceService $invoices) {}

    public function index(): View
    {
        return view('invoices.index', [
            'counts' => ['unpaid' => Invoice::open()->count(), 'overdue' => Invoice::open()->whereDate('due_date', '<', today())->count(),
                         'etims' => Invoice::whereIn('etims_status', ['manual', 'failed'])->where('status', '!=', 'cancelled')->count(),
                         'credit' => Invoice::where('type', 'credit_note')->where('status', 'pending')->count()],
            'outstanding' => (float) Invoice::open()->sum('balance'),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $q = Invoice::query()->with('customer:id,code,name');
        match ($request->input('show') ?: 'all') {
            'unpaid'  => $q->open(),
            'overdue' => $q->open()->whereDate('due_date', '<', today()),
            'etims'   => $q->whereIn('etims_status', ['manual', 'failed', 'pending'])->where('status', '!=', 'cancelled'),
            'credit'  => $q->where('type', 'credit_note'),
            default   => null,
        };

        return DataTable::respond($request, $q, [
            'number'   => ['search' => ['number', 'customer_reference', 'etims_invoice_no'], 'order' => 'number'],
            'customer' => ['search' => fn (Builder $w, string $like) => $w->orWhere('customer_name', 'like', $like)],
            'date'     => ['order' => 'invoice_date'],
            'due'      => ['order' => 'due_date'],
            'total'    => ['order' => 'total'],
            'balance'  => ['order' => 'balance'],
            'status'   => ['order' => 'status'],
            'etims'    => ['order' => 'etims_status'],
        ], fn (Invoice $i) => [
            'number'   => '<a href="' . route('invoices.show', $i) . '" class="sku-link">' . e($i->number) . '</a><div class="muted small">' . ($i->isCredit() ? 'Credit note' : 'Tax invoice') . '</div>',
            'customer' => e($i->customer_name) . '<div class="muted small">' . e($i->customer?->code) . '</div>',
            'date'     => e($i->invoice_date->format('d M Y')),
            'due'      => $i->due_date ? '<span class="' . ($i->daysOverdue() ? 'text-danger strong' : '') . '">' . e($i->due_date->format('d M Y')) . '</span>' . ($i->daysOverdue() ? '<div class="small text-danger">' . $i->daysOverdue() . ' days late</div>' : '') : '—',
            'total'    => number_format((float) $i->total, 2),
            'balance'  => (float) $i->balance > 0 ? '<span class="strong">' . number_format((float) $i->balance, 2) . '</span>' : '<span class="muted">0.00</span>',
            'status'   => $i->statusBadge(),
            'etims'    => $i->etimsBadge(),
            'actions'  => '<div class="actions"><a href="' . route('invoices.pdf', $i) . '" target="_blank" class="btn btn-ghost btn-sm">PDF</a><a href="' . route('invoices.show', $i) . '" class="btn btn-secondary btn-sm">Open</a></div>',
        ], fn (Builder $q) => $q->orderByDesc('invoice_date')->orderByDesc('number'));
    }

    public function show(Invoice $invoice): View
    {
        $invoice->load(['lines', 'customer', 'order', 'delivery', 'original', 'creditNotes', 'submissions', 'creator', 'issuer']);
        $allocs = Allocation::where($invoice->isCredit() ? 'credit_note_id' : 'invoice_id', $invoice->id)->with(['payment', 'creditNote', 'invoice', 'creator'])->latest()->get();

        return view('invoices.show', ['inv' => $invoice, 'allocs' => $allocs,
            'openInvoices' => $invoice->isCredit() ? Invoice::open()->where('customer_id', $invoice->customer_id)->orderBy('due_date')->get() : collect(),
            'returnable' => $invoice->isCredit() ? app(\App\Services\Finance\CreditReturnService::class)->returnable($invoice->load(['lines.product', 'original.delivery'])) : collect()]);
    }

    public function pdf(Invoice $invoice): Response
    {
        $invoice->load(['lines', 'customer.party', 'branch', 'original', 'order']);

        // TIS spec 6.17 / 11: one original per signed receipt; every later print is a COPY (watermark + notice).
        $copy = false;
        if ($invoice->etims_status === 'transmitted') {
            $invoice->increment('print_count');
            $copy = $invoice->print_count > 1;
        }

        return Pdf::stream('invoices.pdf', ['invoice' => $invoice, 'copy' => $copy], str_replace('/', '-', $invoice->number) . ($copy ? '-COPY' : '') . '.pdf', ['title' => $invoice->label(),
            'watermark' => match (true) { $invoice->status === 'cancelled' => 'CANCELLED', in_array($invoice->status, ['draft', 'pending'], true) => 'DRAFT', $copy => 'COPY', default => null }]);
    }

    public function fromOrder(Request $request, SalesOrder $order): RedirectResponse
    {
        $inv = $this->invoices->fromOrder($order, $request->user());

        return redirect()->route('invoices.show', $inv)->with('status', "{$inv->number} issued.");
    }

    public function cancel(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->invoices->cancel($invoice, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $request->user());

        return back()->with('status', "{$invoice->number} cancelled.");
    }

    public function etimsManual(Request $request, Invoice $invoice, EtimsService $etims): RedirectResponse
    {
        $etims->recordManual($invoice, $request->validate(['etims_invoice_no' => ['required', 'string', 'max:60'], 'etims_cu_serial' => ['nullable', 'string', 'max:60'],
            'etims_qr' => ['nullable', 'url', 'max:500']]), $request->user());

        return back()->with('status', 'eTIMS details recorded.');
    }

    /** Send to KRA now, in the request: the result shows immediately and no queue worker is needed. */
    public function etimsRetry(Request $request, Invoice $invoice, EtimsService $etims): RedirectResponse
    {
        [$ok, $message] = $etims->sendNow($invoice, $request->user());

        return back()->with($ok ? 'status' : 'error', $message);
    }

    public function creditCreate(Invoice $invoice): View
    {
        abort_if($invoice->isCredit() || ! $invoice->isIssued(), 422, 'Credit notes are raised against issued invoices.');

        $invoice->load(['lines.product', 'delivery']);
        $returns = app(\App\Services\Finance\CreditReturnService::class);

        return view('invoices.credit', ['inv' => $invoice,
            'stocked' => $invoice->lines->mapWithKeys(fn ($l) => [$l->id => $l->product_id && $l->product?->product_type !== 'service' && $returns->saleMoves($invoice, $l->product_id)->isNotEmpty()])]);
    }

    public function creditStore(Request $request, Invoice $invoice): RedirectResponse
    {
        $d = $request->validate(['qty' => ['required', 'array'], 'qty.*' => ['nullable', 'numeric', 'min:0'], 'reason' => ['required', 'string', 'max:255'],
            'return' => ['nullable', 'array'], 'return.*' => ['nullable', 'numeric', 'min:0'],
            'return_state' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(\App\Services\Finance\CreditReturnService::STATES))]]);
        $cn = $this->invoices->draftCreditNote($invoice, $d['qty'], $d['reason'], $request->user(), $d['return'] ?? [], $d['return_state'] ?? 'available');

        return redirect()->route('invoices.show', $cn)->with('status', "{$cn->number} " . ($cn->status === 'issued' || $cn->status === 'paid' ? 'issued.' : 'sent for approval.'));
    }

    /** Goods on an approved credit note go back to stock (also for credit notes approved before this existed). */
    public function returnGoods(Request $request, Invoice $invoice, \App\Services\Finance\CreditReturnService $returns): RedirectResponse
    {
        $d = $request->validate(['return' => ['required', 'array'], 'return.*' => ['nullable', 'numeric', 'min:0'],
            'return_state' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Services\Finance\CreditReturnService::STATES))]]);
        try {
            $n = $returns->post($invoice, $d['return'], $d['return_state'], $request->user());
        } catch (\App\Services\Stock\StockException $e) {
            return back()->withErrors(['return' => $e->getMessage()])->withInput();
        }

        return back()->with('status', \App\Services\Stock\Qty::show($n) . ' unit(s) returned to stock (' . strtolower(\App\Services\Finance\CreditReturnService::STATES[$d['return_state']]) . ').');
    }

    public function applyCredit(Request $request, Invoice $invoice, PaymentService $payments): RedirectResponse
    {
        $d = $request->validate(['invoice_id' => ['required', 'string'], 'amount' => ['required', 'numeric', 'gt:0']]);
        $payments->applyCredit($invoice, Invoice::findOrFail($d['invoice_id']), (float) $d['amount'], $request->user());

        return back()->with('status', 'Credit applied.');
    }

    /**
     * Email now, in the request, so a failure (no address, SMTP error) shows on screen instead of vanishing in the queue.
     * Does not wait for eTIMS: the PDF carries the CU number only if KRA has already signed it.
     */
    public function email(Invoice $invoice): RedirectResponse
    {
        $invoice->loadMissing('customer.party');
        $to = $invoice->customer?->email ?: $invoice->customer?->party?->email;
        if (! $to || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return back()->with('error', "{$invoice->customer?->name} has no valid email address. Add one on the customer record.");
        }

        $invoice->forceFill(['emailed_at' => null])->saveQuietly();
        try {
            \App\Jobs\SendCustomerDocument::dispatchSync('invoice', $invoice->id, false);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Email not sent: ' . \Illuminate\Support\Str::limit($e->getMessage(), 300) . ' Check Administration → Integrations → Email and run its test.');
        }

        return $invoice->refresh()->emailed_at
            ? back()->with('status', "{$invoice->number} emailed to {$to}." . (config('mail.default') === 'log' ? ' Note: mail is set to "log" — it was written to storage/logs, not delivered. Enable SMTP under Integrations → Email.' : ''))
            : back()->with('error', 'Email not sent. See the customer conversation thread for the reason.');
    }
}
