<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\PortalRequest;
use App\Services\Portal\PortalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Back office: quote requests customers raised in the portal. */
class PortalRequestController extends Controller
{
    public function __construct(private PortalService $portal) {}

    public function index(Request $request): View
    {
        $status = $request->query('status', 'open');
        $requests = PortalRequest::with(['customer:id,code,name', 'branch:id,name', 'user:id,first_name,last_name', 'quotation:id,number,version,status'])
            ->withCount('lines')
            ->when($status === 'open', fn ($q) => $q->whereIn('status', ['submitted', 'in_review']))
            ->when($status !== 'open' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest()->limit(500)->get();

        return view('portal-requests.index', ['requests' => $requests, 'status' => $status]);
    }

    public function show(PortalRequest $portalRequest): View
    {
        $portalRequest->load(['customer', 'lines', 'vehicle.vehicleModel.make', 'user', 'quotation', 'handler', 'branch']);
        if ($portalRequest->status === 'submitted') {
            $portalRequest->forceFill(['status' => 'in_review'])->save();   // the customer sees "Being prepared"
        }

        return view('portal-requests.show', ['req' => $portalRequest]);
    }

    public function quote(Request $request, PortalRequest $portalRequest): RedirectResponse
    {
        $quote = $this->portal->quoteRequest($portalRequest, $request->user());

        return redirect()->route('quotations.show', $quote)->with('status', "Draft {$quote->number} started for {$portalRequest->number}. Add the products (the request is in the internal notes), then send it — the customer sees it in the portal once sent.");
    }

    public function close(Request $request, PortalRequest $portalRequest): RedirectResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->portal->closeRequest($portalRequest, $d['reason'], $request->user());

        return redirect()->route('portal-requests.index')->with('status', "{$portalRequest->number} closed.");
    }
}
