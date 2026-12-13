@extends('pdf.layout')
@use('App\Services\Stock\Qty')

@section('title', 'QUOTATION')

@section('number', $quote->reference())

@section('meta')
    <tr><td class="k">Date</td><td class="right">{{ $quote->quote_date->format('d M Y') }}</td></tr>
    <tr><td class="k">Valid until</td><td class="right">{{ $quote->valid_until->format('d M Y') }}</td></tr>
    @if ($quote->customer_reference)<tr><td class="k">Your ref.</td><td class="right">{{ $quote->customer_reference }}</td></tr>@endif
    <tr><td class="k">Currency</td><td class="right">KES</td></tr>
    @unless ($final)<tr><td colspan="2" class="right badge">DRAFT — NOT VALID FOR ACCEPTANCE</td></tr>@endunless
@endsection

@section('content')
@php $c = $quote->customer; $p = $c->party; @endphp
<table width="100%">
    <tr>
        <td width="50%" class="box">
            <div class="box-title">Quotation for</div>
            <span class="strong">{{ $c->name }}</span> ({{ $c->code }})<br>
            @if ($c->kra_pin)PIN {{ $c->kra_pin }}<br>@endif
            @if ($p?->address){{ $p->address }}{{ $p->city ? ', ' . $p->city : '' }}<br>@endif
            {{ collect([$quote->contact_name ? 'Attn: ' . $quote->contact_name : null, $c->phone, $c->email])->filter()->implode(' · ') }}
        </td>
        <td width="2%"></td>
        <td width="48%" class="box">
            <div class="box-title">Details</div>
            @if ($quote->vehicle)Vehicle: <span class="strong">{{ $quote->vehicle->label() }}</span><br>@if ($quote->vehicle->vin)Chassis: {{ $quote->vehicle->vin }}<br>@endif @endif
            Supplied from: {{ $quote->branch->name }}<br>
            Prepared by: {{ $quote->creator?->name }}<br>
            Terms: {{ $c->isCredit() ? $c->credit_days . ' days credit' : 'Cash / payment before collection' }}
        </td>
    </tr>
</table>

<table class="lines">
    <thead>
        <tr>
            <th width="5%">#</th><th width="16%">Part no.</th><th>Description</th><th width="8%" class="right">Qty</th>
            <th width="11%" class="right">Unit price</th><th width="7%" class="right">Disc.</th><th width="6%" class="right">VAT</th><th width="12%" class="right">Amount</th><th width="11%">Availability</th>
        </tr>
    </thead>
    <tbody>
    @foreach ($quote->lines as $l)
        <tr class="{{ $loop->even ? 'alt' : '' }}">
            <td>{{ $l->line_no }}</td>
            <td class="mono">{{ $l->product->oem_number ?: $l->product->sku }}@if ($l->product->oem_number)<br><span class="muted small">{{ $l->product->sku }}</span>@endif</td>
            <td>{{ $l->product->name }}@if ($l->description)<br><span class="muted small">{{ $l->description }}</span>@endif
                @if ($l->alternative_of_id)<br><span class="small strong">Alternative to line {{ $quote->lines->firstWhere('id', $l->alternative_of_id)?->line_no }} — not included in the total</span>@endif</td>
            <td class="right">{{ Qty::show($l->quantity) }} {{ $l->product->baseUnit?->code }}</td>
            <td class="right">{{ number_format((float) $l->unit_price, 2) }}</td>
            <td class="right">{{ (float) $l->discount_percent ? Qty::show($l->discount_percent) . '%' : '' }}</td>
            <td class="right">{{ Qty::show($l->tax_rate) }}%</td>
            <td class="right">{{ number_format((float) $l->line_total, 2) }}</td>
            <td class="small">{{ $l->lead_time }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table width="100%" class="totals">
    <tr>
        <td width="55%" style="vertical-align:top">
            @if ($quote->notes)<div class="box-title">Notes</div>{!! nl2br(e($quote->notes)) !!}<br><br>@endif
            @if ($quote->terms)<div class="box-title">Terms</div>{!! nl2br(e($quote->terms)) !!}@endif
        </td>
        <td width="45%">
            <table width="100%">
                <tr><td>Subtotal (excl. VAT)</td><td class="right">KES {{ number_format((float) $quote->subtotal, 2) }}</td></tr>
                <tr><td>VAT</td><td class="right">{{ number_format((float) $quote->tax_total, 2) }}</td></tr>
                <tr class="grand"><td>Total</td><td class="right">KES {{ number_format((float) $quote->total, 2) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table width="100%" class="sign">
    <tr>
        <td width="45%"><div class="line">For {{ setting('organization.trading_name') ?: setting('organization.legal_name') }}<br><span class="strong">{{ $quote->creator?->name }}</span></div></td>
        <td width="10%"></td>
        <td width="45%"><div class="line">Customer acceptance — tick accepted lines above<br><span class="muted small">Name, signature, stamp, date</span></div></td>
    </tr>
</table>
<div class="note">Please quote {{ $quote->reference() }} when ordering. You may accept some lines only; prices hold until {{ $quote->valid_until->format('d M Y') }}. Stock is reserved only once the order is confirmed.
    @if ($quote->snapshot_sha256) Document fingerprint {{ substr($quote->snapshot_sha256, 0, 16) }}.@endif</div>
@endsection
