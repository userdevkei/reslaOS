@extends('layouts.app')
@section('title', 'Distributor order ' . $oem->purchaseOrder->number)
@use('App\Services\Stock\Qty')

@section('content')
    @php $po = $oem->purchaseOrder; $canManage = auth()->user()->can('oem_orders.manage') && ! in_array($oem->status, ['closed', 'cancelled'], true); @endphp
    <div class="page-header">
        <div>
            <a href="{{ route('oem.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to Isuzu EA orders</a>
            <h1><span class="mono">{{ $po->number }}</span> {!! $oem->statusBadge() !!}</h1>
            <p>{{ $po->supplier->name }} · {{ config("crm.oem.order_types.{$oem->order_type}") }} · deliver to {{ $po->warehouse->code }} · LPO {!! strip_tags($po->statusBadge()) !!}@if ($oem->oem_reference) · distributor ref <span class="mono">{{ $oem->oem_reference }}</span>@endif</p>
        </div>
        <div class="header-actions">
            <a href="{{ route('purchase-orders.show', $po) }}" class="btn btn-secondary btn-sm"><x-icon name="file-text"/> Open LPO</a>
            @if ($canManage)
                @if ($oem->status === 'preparing')
                    <details class="inline-pop"><summary class="btn btn-primary btn-sm"><x-icon name="send"/> Mark as placed</summary>
                        <form method="POST" action="{{ route('oem.submit', $oem) }}" class="inline-pop-body stack-sm">@csrf
                            <input type="text" name="oem_reference" class="input" required maxlength="60" placeholder="Distributor order no." aria-label="Distributor order number">
                            <button type="submit" class="btn btn-primary btn-sm">Save</button></form></details>
                @endif
                <details class="inline-pop"><summary class="btn btn-ghost btn-sm">Close</summary>
                    <form method="POST" action="{{ route('oem.close', $oem) }}" class="inline-pop-body stack-sm">@csrf
                        <select name="status" class="input input-sm" aria-label="Outcome"><option value="closed">Closed (complete)</option><option value="cancelled">Cancelled</option></select>
                        <button type="submit" class="btn btn-danger btn-sm">Confirm</button></form></details>
            @endif
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    @if ($oem->status === 'preparing' && ! in_array($po->status, ['approved', 'partially_received'], true))
        <div class="notice"><x-icon name="alert"/><span>Submit and approve the LPO first, send it to the distributor, then record their order number here.</span></div>
    @endif

    <form method="POST" action="{{ route('oem.update', $oem) }}" class="stack" data-loading novalidate>
        @csrf @method('PUT')
        <div class="card">
            <div class="card-header"><h2 class="card-title">Distributor acknowledgement</h2></div>
            <div class="card-body"><div class="form-grid">
                @include('partials.forms.field', ['name' => 'oem_reference', 'label' => 'Distributor order no.', 'value' => $oem->oem_reference, 'maxlength' => 60, 'disabled' => ! $canManage])
                @include('partials.forms.field', ['name' => 'acknowledgement_no', 'label' => 'Acknowledgement no.', 'value' => $oem->acknowledgement_no, 'maxlength' => 60, 'disabled' => ! $canManage])
                @include('partials.forms.field', ['name' => 'shipment_ref', 'label' => 'Invoice / waybill', 'value' => $oem->shipment_ref, 'maxlength' => 120, 'disabled' => ! $canManage])
                @include('partials.forms.field', ['name' => 'eta', 'label' => 'Overall ETA', 'type' => 'date', 'value' => $oem->eta?->toDateString(), 'disabled' => ! $canManage])
            </div></div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">Lines</h2><span class="muted small">Received comes from posted GRNs against the LPO</span></div>
            <div class="dt-wrap">
                <table class="table table-sm fs-sm oem-lines">
                    <thead><tr><th>Part</th><th class="text-end">Ordered</th><th>Confirmed</th><th>Back-order</th><th>Shipped</th><th>Cancelled</th><th>ETA</th><th>Superseded by</th><th class="text-end">Received</th><th>Status</th><th>For</th></tr></thead>
                    <tbody>
                    @foreach ($oem->lines as $l)
                        <tr>
                            <td><span class="sku-link">{{ $l->poLine->product?->sku }}</span><div class="muted small mono">{{ $l->poLine->product?->oem_number }}</div></td>
                            <td class="text-end">{{ Qty::show($l->poLine->quantity) }}</td>
                            @foreach (['confirmed_qty', 'backorder_qty', 'shipped_qty', 'cancelled_qty'] as $f)
                                <td><input type="number" step="any" min="0" name="lines[{{ $l->id }}][{{ $f }}]" value="{{ (float) $l->{$f} ?: '' }}" class="input input-sm" @disabled(! $canManage) aria-label="{{ $f }}"></td>
                            @endforeach
                            <td><input type="date" name="lines[{{ $l->id }}][eta]" value="{{ $l->eta?->toDateString() }}" class="input input-sm" @disabled(! $canManage) aria-label="ETA"></td>
                            <td><input type="text" name="lines[{{ $l->id }}][superseded_by]" value="{{ $l->superseded_by }}" maxlength="60" class="input input-sm" @disabled(! $canManage) aria-label="Superseded by"></td>
                            <td class="text-end">{{ Qty::show($l->poLine->quantity_received) }}</td>
                            <td>{!! $l->statusBadge() !!}@if ($l->updated_from_oem_at)<div class="muted small">{{ $l->updated_from_oem_at->diffForHumans() }}</div>@endif</td>
                            <td class="small">@if ($l->salesOrderLine)<a href="{{ route('orders.show', $l->salesOrderLine->sales_order_id) }}">{{ $l->salesOrderLine->order->number }}</a><div class="muted">{{ $l->salesOrderLine->order->customer->name }}</div>@else Stock @endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($canManage)<div class="card-footer-bar"><span class="small muted">Waiting customers' salespeople are notified when an ETA changes.</span><button type="submit" class="btn btn-primary btn-sm">Save distributor update</button></div>@endif
        </div>
    </form>
@endsection
