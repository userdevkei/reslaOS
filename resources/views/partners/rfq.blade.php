@extends('layouts.app')
@section('title', $rfq->number)

@section('content')
    @php $open = $rfq->status === 'open'; $canManage = auth()->user()->can('partners.manage') && $open; @endphp
    <div class="page-header">
        <div>
            <a href="{{ route('partners.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to partners</a>
            <h1><span class="mono">{{ $rfq->number }}</span> <span class="badge {{ $open ? 'badge-warning' : ($rfq->status === 'awarded' ? 'badge-success' : '') }}">{{ ucfirst($rfq->status) }}</span></h1>
            <p>{{ \App\Services\Stock\Qty::show($rfq->quantity) }} × {{ $rfq->product ? $rfq->product->sku . ' — ' : '' }}{{ $rfq->description }}@if ($rfq->part_number) · <span class="mono">{{ $rfq->part_number }}</span>@endif
                @if ($rfq->needed_by) · needed by {{ $rfq->needed_by->format('d M Y') }}@endif
                @if ($rfq->salesOrderLine) · for <a href="{{ route('orders.show', $rfq->salesOrderLine->sales_order_id) }}">{{ $rfq->salesOrderLine->order->number }}</a> ({{ $rfq->salesOrderLine->order->customer->name }})@endif</p>
        </div>
        <div class="header-actions">
            @if ($rfq->purchaseOrder)<a href="{{ route('purchase-orders.show', $rfq->purchaseOrder) }}" class="btn btn-secondary btn-sm"><x-icon name="file-text"/> {{ $rfq->purchaseOrder->number }}</a>@endif
            @if ($canManage)
                <details class="inline-pop"><summary class="btn btn-ghost-danger btn-sm">Cancel RFQ</summary>
                    <form method="POST" action="{{ route('partners.rfqs.cancel', $rfq) }}" class="inline-pop-body">@csrf<input type="text" name="reason" class="input" required maxlength="255" placeholder="Reason" aria-label="Reason"><button type="submit" class="btn btn-danger btn-sm">Cancel</button></form></details>
            @endif
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <div class="card">
        <div class="card-header"><h2 class="card-title">Offers — compare</h2><span class="muted small">Landed cost = unit price + freight per unit. Lowest landed cost is highlighted; weigh ETA, authenticity and warranty too.</span></div>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-searching="false" data-order='[[3,"asc"]]'>
                <thead><tr><th>Partner</th><th data-class="text-end">Unit price</th><th data-class="text-end">Freight</th><th data-class="text-end">Landed</th><th data-class="text-end">Qty available</th>
                    <th data-class="text-end">Lead time</th><th>Authenticity</th><th data-class="text-end">Warranty</th><th>Valid until</th><th>Status</th><th data-orderable="false" data-class="text-end"></th></tr></thead>
                <tbody>
                @foreach ($rfq->offers as $o)
                    <tr class="{{ $best && $best->is($o) ? 'row-best' : '' }} {{ $o->status === 'declined' ? 'row-muted' : '' }}">
                        <td class="strong">{{ $o->partner->party->display_name }}<div class="muted small">{{ $o->received_via }}{{ $o->notes ? ' · ' . $o->notes : '' }}</div></td>
                        <td>{{ number_format((float) $o->unit_price, 2) }}</td><td>{{ number_format((float) $o->freight, 2) }}</td>
                        <td data-order="{{ $o->landedCost() }}" class="strong">{{ number_format($o->landedCost(), 2) }}</td>
                        <td class="{{ (float) $o->quantity_available < (float) $rfq->quantity ? 'text-danger' : '' }}">{{ \App\Services\Stock\Qty::show($o->quantity_available) }}</td>
                        <td data-order="{{ $o->lead_days }}">{{ $o->lead_days }} d</td>
                        <td><span class="badge {{ $o->genuineness === 'genuine' ? 'badge-success' : ($o->genuineness === 'aftermarket' ? 'badge-warning' : 'badge-info') }}">{{ config("crm.partners.genuineness.{$o->genuineness}") }}</span></td>
                        <td>{{ $o->warranty_months ? $o->warranty_months . ' m' : '—' }}</td>
                        <td class="{{ $o->valid_until?->isPast() ? 'text-danger' : '' }}">{{ $o->valid_until?->format('d M') ?? '—' }}</td>
                        <td><span class="badge {{ $o->status === 'selected' ? 'badge-success' : '' }}">{{ $o->status }}</span></td>
                        <td>@if ($open)@can('partners.award')
                            <details class="inline-pop"><summary class="btn btn-primary btn-sm">Award</summary>
                                <form method="POST" action="{{ route('partners.rfqs.award', $rfq) }}" class="inline-pop-body stack-sm" data-confirm="Award to {{ $o->partner->party->display_name }} and raise an LPO?" data-confirm-button="Award" data-confirm-tone="primary">@csrf
                                    <input type="hidden" name="offer_id" value="{{ $o->id }}">
                                    <select name="warehouse_id" class="input input-sm" aria-label="Deliver to">@foreach ($warehouses as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                                    <input type="text" name="note" class="input" maxlength="255" placeholder="Why this offer (optional)" aria-label="Note">
                                    <button type="submit" class="btn btn-primary btn-sm">Award & raise LPO</button></form></details>
                        @endcan @endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if ($canManage)
        <div class="grid grid-2">
            <form method="POST" action="{{ route('partners.rfqs.offer', $rfq) }}" class="card" data-loading novalidate>
                @csrf
                <div class="card-header"><h2 class="card-title">Record an offer</h2></div>
                <div class="card-body"><div class="form-grid">
                    @include('partials.forms.select', ['name' => 'partner_id', 'label' => 'Partner', 'options' => $candidates->mapWithKeys(fn ($p) => [$p->id => $p->party->display_name . (in_array($p->id, $rfq->invited ?? [], true) ? ' (invited)' : '')])->all(), 'required' => true])
                    @include('partials.forms.select', ['name' => 'genuineness', 'label' => 'Authenticity', 'options' => config('crm.partners.genuineness'), 'value' => 'genuine', 'required' => true])
                    @include('partials.forms.field', ['name' => 'unit_price', 'label' => 'Unit price (KES excl. VAT)', 'type' => 'number', 'step' => '0.01', 'required' => true])
                    @include('partials.forms.field', ['name' => 'freight', 'label' => 'Freight per unit', 'type' => 'number', 'step' => '0.01'])
                    @include('partials.forms.field', ['name' => 'quantity_available', 'label' => 'Quantity available', 'type' => 'number', 'required' => true, 'value' => (float) $rfq->quantity])
                    @include('partials.forms.field', ['name' => 'lead_days', 'label' => 'Lead time (days)', 'type' => 'number', 'step' => 1, 'required' => true, 'value' => 1])
                    @include('partials.forms.field', ['name' => 'warranty_months', 'label' => 'Warranty (months)', 'type' => 'number', 'step' => 1])
                    @include('partials.forms.field', ['name' => 'valid_until', 'label' => 'Offer valid until', 'type' => 'date'])
                    @include('partials.forms.select', ['name' => 'received_via', 'label' => 'Received by', 'options' => ['phone' => 'Phone', 'whatsapp' => 'WhatsApp', 'sms' => 'SMS', 'email' => 'Email', 'visit' => 'Visit'], 'value' => 'whatsapp'])
                    @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'maxlength' => 255])
                </div></div>
                <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Save offer</button></div>
            </form>
            <form method="POST" action="{{ route('partners.rfqs.invite', $rfq) }}" class="card" novalidate>
                @csrf
                <div class="card-header"><h2 class="card-title">Invite partners</h2><span class="muted small">Active partners that source parts</span></div>
                <div class="card-body stack-sm">
                    @forelse ($candidates as $p)
                        <label class="check small"><input type="checkbox" name="partners[]" value="{{ $p->id }}" @checked(in_array($p->id, $rfq->invited ?? [], true))> {{ $p->party->display_name }} <span class="muted">{{ $p->regions }}</span></label>
                    @empty
                        <span class="muted">No active sourcing partners yet.</span>
                    @endforelse
                    @include('partials.forms.select', ['name' => 'channel', 'label' => 'Also message them', 'options' => ['sms' => 'By SMS', 'whatsapp' => 'By WhatsApp (needs an open 24 h window)'], 'empty' => "Don't message — I'll call"])
                </div>
                <div class="card-footer-bar"><button type="submit" class="btn btn-secondary btn-sm"><x-icon name="send"/> Invite</button></div>
            </form>
        </div>
    @endif
@endsection
