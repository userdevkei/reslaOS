<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\InvoiceController;
use App\Http\Controllers\Sales\QuotationController;
use App\Http\Controllers\Sales\SalesOrderController;
use App\Models\Customer;
use App\Services\Finance\CollectionsService;
use App\Services\Portal\PortalService;
use App\Support\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Customer portal screens (E1.5 / FR-06). Records are always looked up through PortalService's customer-filtered queries. */
class PortalController extends Controller
{
    public function __construct(private PortalService $portal) {}

    private function customer(Request $request): Customer
    {
        return $request->attributes->get('portal_customer');
    }

    public function dashboard(Request $request): View
    {
        $c = $this->customer($request);

        return view('portal.dashboard', [
            'stats'    => $this->portal->dashboard($c),
            'quotes'   => $this->portal->quotes($c)->whereIn('status', ['sent', 'partially_accepted'])->whereDate('valid_until', '>=', today())->latest('quote_date')->limit(5)->get(),
            'jobs'     => $this->portal->jobs($c)->whereIn('status', \App\Models\ServiceJob::ON_SITE)->with('vehicle')->latest('created_at')->limit(5)->get(),
            'invoices' => $this->portal->invoices($c)->where('type', 'invoice')->where('balance', '>', 0)->orderBy('due_date')->limit(5)->get(),
        ]);
    }

    /* ---------------- quotations ---------------- */

    public function quotes(Request $request): View
    {
        return view('portal.quotes.index', ['quotes' => $this->portal->quotes($this->customer($request))->with('vehicle')->latest('quote_date')->get()]);
    }

    public function quote(Request $request, string $id): View
    {
        $q = $this->portal->quotes($this->customer($request))->with(['lines.product:id,sku,name', 'vehicle.vehicleModel.make', 'acceptances.order', 'branch'])->findOrFail($id);

        return view('portal.quotes.show', ['quote' => $q, 'canAccept' => $q->isOpenForAcceptance() && $request->user()->can('portal.accept') && $this->customer($request)->status !== 'blocked']);
    }

    public function quotePdf(Request $request, string $id)
    {
        $q = $this->portal->quotes($this->customer($request))->findOrFail($id);

        return app(QuotationController::class)->print($q);
    }

    public function acceptQuote(Request $request, string $id): RedirectResponse
    {
        abort_unless($request->user()->can('portal.accept'), 403);
        $c = $this->customer($request);
        $q = $this->portal->quotes($c)->findOrFail($id);
        $d = $request->validate([
            'decisions'          => ['required', 'array'],
            'decisions.*'        => [Rule::in(['accepted', 'deferred', 'rejected', 'pending'])],
            'customer_reference' => ['nullable', 'string', 'max:60'],
            'required_date'      => ['nullable', 'date', 'after_or_equal:today'],
            'delivery_address'   => ['nullable', 'string', 'max:255'],
            'notes'              => ['nullable', 'string', 'max:500'],
            'quantities'         => ['nullable', 'array'],
            'quantities.*'       => ['nullable', 'numeric', 'gt:0'],
            'idempotency_key'    => ['nullable', 'string', 'max:64'],
            'agree'              => ['accepted'],
        ], ['agree.accepted' => 'Tick the box to confirm you accept the selected lines at the quoted prices.']);
        $a = $this->portal->acceptQuote($q, $c, $d['decisions'], $d, $request->user());

        return redirect()->route('portal.orders.show', $a->sales_order_id)->with('status', "Thank you — order {$a->order->number} was created. We will confirm it shortly.");
    }

    /* ---------------- orders ---------------- */

    public function orders(Request $request): View
    {
        return view('portal.orders.index', ['orders' => $this->portal->orders($this->customer($request))->latest('order_date')->get()]);
    }

    public function order(Request $request, string $id): View
    {
        $o = $this->portal->orders($this->customer($request))->with(['lines', 'deliveries', 'quotation', 'branch'])->findOrFail($id);
        $invoices = $this->portal->invoices($this->customer($request))->where('sales_order_id', $o->id)->get();

        return view('portal.orders.show', ['order' => $o, 'invoices' => $invoices]);
    }

    public function orderPdf(Request $request, string $id)
    {
        $o = $this->portal->orders($this->customer($request))->findOrFail($id);

        return app(SalesOrderController::class)->print($o);
    }

    /* ---------------- invoices & statement ---------------- */

    public function invoices(Request $request): View
    {
        return view('portal.invoices.index', ['invoices' => $this->portal->invoices($this->customer($request))->latest('invoice_date')->get()]);
    }

    public function invoicePdf(Request $request, string $id)
    {
        $inv = $this->portal->invoices($this->customer($request))->findOrFail($id);

        return app(InvoiceController::class)->pdf($inv);
    }

    public function statement(Request $request, CollectionsService $collections)
    {
        $d = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $to = isset($d['to']) ? Carbon::parse($d['to'])->endOfDay() : today()->endOfDay();
        $from = isset($d['from']) ? Carbon::parse($d['from'])->startOfDay() : $to->copy()->subMonths(6)->startOfDay();
        $st = $collections->statement($this->customer($request)->load('party'), $from, $to);

        if ($request->query('pdf')) {
            return Pdf::stream('collections.statement-pdf', ['st' => $st], "statement-{$st['customer']->code}.pdf", ['title' => "Statement {$st['customer']->code}"]);
        }

        return view('portal.statement', ['st' => $st]);
    }

    /* ---------------- service jobs ---------------- */

    public function jobs(Request $request): View
    {
        return view('portal.jobs.index', ['jobs' => $this->portal->jobs($this->customer($request))->with('vehicle')->latest('created_at')->get()]);
    }

    public function job(Request $request, string $id): View
    {
        $job = $this->portal->jobs($this->customer($request))->with(['vehicle.vehicleModel.make', 'lines', 'authorisations', 'branch', 'invoice'])->findOrFail($id);

        return view('portal.jobs.show', ['job' => $job, 'canAuthorise' => $job->status === 'awaiting_authorisation' && $request->user()->can('portal.authorise')]);
    }

    public function authoriseJob(Request $request, string $id): RedirectResponse
    {
        abort_unless($request->user()->can('portal.authorise'), 403);
        $c = $this->customer($request);
        $job = $this->portal->jobs($c)->findOrFail($id);
        $d = $request->validate(['lines' => ['nullable', 'array'], 'lines.*' => ['string', 'size:12'], 'note' => ['nullable', 'string', 'max:500'], 'agree' => ['accepted']],
            ['agree.accepted' => 'Tick the box to confirm you authorise the selected work.']);
        $auth = $this->portal->authoriseJob($job, $c, $d['lines'] ?? [], $d['note'] ?? null, $request->user());

        return back()->with('status', 'Thank you — work authorised (KES ' . number_format((float) $auth->amount, 2) . '). We will start and keep you updated.');
    }

    /* ---------------- quote requests ---------------- */

    public function requests(Request $request): View
    {
        return view('portal.requests.index', ['requests' => $this->portal->requests($this->customer($request))->withCount('lines')->latest()->get()]);
    }

    public function createRequest(Request $request): View
    {
        abort_unless($request->user()->can('portal.request'), 403);

        return view('portal.requests.create', ['vehicles' => $this->customer($request)->vehicles()->where('is_active', true)->with('vehicleModel.make')->get()->mapWithKeys(fn ($v) => [$v->id => $v->label()])]);
    }

    public function storeRequest(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('portal.request'), 403);
        $d = $request->validate([
            'customer_vehicle_id'  => ['nullable', 'string', 'size:12'],
            'vehicle_text'         => ['nullable', 'string', 'max:120'],
            'needed_by'            => ['nullable', 'string', 'max:40'],
            'notes'                => ['nullable', 'string', 'max:2000'],
            'lines'                => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.part_number'  => ['nullable', 'string', 'max:60'],
            'lines.*.description'  => ['required', 'string', 'max:255'],
            'lines.*.quantity'     => ['required', 'numeric', 'gt:0', 'max:100000'],
        ], ['lines.*.description.required' => 'Describe each part or service you need.'], ['lines.*.quantity' => 'quantity']);
        $d['lines'] = array_values(array_filter($d['lines'], fn ($l) => filled($l['description'] ?? null)));
        $req = $this->portal->submitRequest($this->customer($request), $d, $request->user());

        return redirect()->route('portal.requests.show', $req->id)->with('status', "Request {$req->number} sent. We'll prepare your quotation and notify you.");
    }

    public function showRequest(Request $request, string $id): View
    {
        $r = $this->portal->requests($this->customer($request))->with(['lines', 'vehicle', 'quotation'])->findOrFail($id);

        return view('portal.requests.show', ['req' => $r, 'quoteVisible' => $r->quotation && in_array($r->quotation->status, PortalService::QUOTE_STATES, true)]);
    }

    public function cancelRequest(Request $request, string $id): RedirectResponse
    {
        $c = $this->customer($request);
        $this->portal->cancelRequest($this->portal->requests($c)->findOrFail($id), $c);

        return redirect()->route('portal.requests.index')->with('status', 'Request cancelled.');
    }

    /* ---------------- account ---------------- */

    public function account(Request $request): View
    {
        return view('portal.account', ['customer' => $this->customer($request)->load(['party', 'branch', 'accountManager']),
            'vehicles' => $this->customer($request)->vehicles()->where('is_active', true)->with('vehicleModel.make')->get()]);
    }
}
