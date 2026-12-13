@extends('pdf.layout')
@use('App\Services\Stock\Qty')

@section('title', 'LOCAL PURCHASE ORDER')

@section('number', $po->number)

@section('meta')
    <tr><td class="k">Date</td><td class="right">{{ $po->order_date->format('d M Y') }}</td></tr>
    @if ($po->expected_date)<tr><td class="k">Deliver by</td><td class="right">{{ $po->expected_date->format('d M Y') }}</td></tr>@endif
    <tr><td class="k">Currency</td><td class="right">{{ $po->currency }}@if ($po->currency !== 'KES') @ {{ Qty::show($po->exchange_rate, 6) }}@endif</td></tr>
    @unless ($approved)<tr><td colspan="2" class="right badge">NOT APPROVED — {{ strtoupper(\App\Models\PurchaseOrder::STATUSES[$po->status][0] ?? $po->status) }}</td></tr>@endunless
@endsection

@section('content')
<table width="100%">
    <tr>
        <td width="50%" class="box">
            <div class="box-title">Supplier</div>
            <span class="strong">{{ $po->supplier->name }}</span><br>
            @if ($po->supplier->kra_pin)PIN {{ $po->supplier->kra_pin }}<br>@endif
            @if ($po->supplier->address){{ $po->supplier->address }}<br>@endif
            {{ collect([$po->supplier->contact_person, $po->supplier->phone, $po->supplier->email])->filter()->implode(' · ') }}
        </td>
        <td width="2%"></td>
        <td width="48%" class="box">
            <div class="box-title">Deliver to</div>
            <span class="strong">{{ $po->warehouse->name }}</span> ({{ $po->warehouse->code }})<br>
            @if ($po->warehouse->branch){{ $po->warehouse->branch->name }}<br>{{ $po->warehouse->branch->address }}<br>@endif
            @if ($po->supplier_reference)Your ref: {{ $po->supplier_reference }}<br>@endif
            Payment terms: {{ $po->supplier->payment_terms_days }} days
        </td>
    </tr>
</table>

<table class="lines">
    <thead>
        <tr>
            <th width="5%">#</th><th width="17%">Part no.</th><th>Description</th><th width="10%" class="right">Qty</th>
            <th width="12%" class="right">Unit price</th><th width="7%" class="right">Disc.</th><th width="7%" class="right">VAT</th><th width="13%" class="right">Amount</th>
        </tr>
    </thead>
    <tbody>
    @foreach ($po->lines as $l)
        <tr class="{{ $loop->even ? 'alt' : '' }}">
            <td>{{ $l->line_no }}</td>
            <td class="mono">{{ $l->product->oem_number ?: $l->product->sku }}@if ($l->product->oem_number)<br><span class="muted small">{{ $l->product->sku }}</span>@endif</td>
            <td>{{ $l->product->name }}@if ($l->description)<br><span class="muted small">{{ $l->description }}</span>@endif</td>
            <td class="right">{{ Qty::show($l->quantity) }} {{ $l->product->baseUnit?->code }}</td>
            <td class="right">{{ number_format((float) $l->unit_price, 2) }}</td>
            <td class="right">{{ (float) $l->discount_percent ? Qty::show($l->discount_percent) . '%' : '' }}</td>
            <td class="right">{{ Qty::show($l->tax_rate) }}%</td>
            <td class="right">{{ number_format((float) $l->line_total, 2) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table width="100%" class="totals">
    <tr>
        <td width="55%" style="vertical-align:top">
            @if ($po->terms)<div class="box-title">Terms</div>{{ $po->terms }}<br><br>@endif
            @if ($po->notes)<div class="box-title">Notes</div>{!! nl2br(e($po->notes)) !!}@endif
        </td>
        <td width="45%">
            <table width="100%">
                <tr><td>Subtotal</td><td class="right">{{ $po->currency }} {{ number_format((float) $po->subtotal, 2) }}</td></tr>
                <tr><td>VAT</td><td class="right">{{ number_format((float) $po->tax_total, 2) }}</td></tr>
                <tr class="grand"><td>Total</td><td class="right">{{ $po->currency }} {{ number_format((float) $po->total, 2) }}</td></tr>
                @if ($po->currency !== 'KES')<tr><td class="muted">KES equivalent</td><td class="right muted">{{ number_format((float) $po->total_base, 2) }}</td></tr>@endif
            </table>
        </td>
    </tr>
</table>

<table width="100%" class="sign">
    <tr>
        <td width="30%"><div class="line">Prepared by<br><span class="strong">{{ $po->creator?->name }}</span><br><span class="muted small">{{ $po->created_at?->format('d M Y') }}</span></div></td>
        <td width="5%"></td>
        <td width="30%"><div class="line">Approved by<br><span class="strong">{{ $po->approver?->name ?? ' ' }}</span><br><span class="muted small">{{ $po->approved_at?->format('d M Y') }}</span></div></td>
        <td width="5%"></td>
        <td width="30%"><div class="line">Supplier acknowledgement<br><span class="muted small">Name, signature, stamp, date</span></div></td>
    </tr>
</table>
<div class="note">Please quote {{ $po->number }} on your delivery note and invoice. Goods are accepted only against this LPO and are subject to inspection on receipt.</div>
@endsection
