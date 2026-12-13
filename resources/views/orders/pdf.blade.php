@extends('pdf.layout')
@use('App\Services\Stock\Qty')

@section('title', 'SALES ORDER')

@section('number', $order->number)

@section('meta')
    <tr><td class="k">Date</td><td class="right">{{ $order->order_date->format('d M Y') }}</td></tr>
    @if ($order->required_date)<tr><td class="k">Required by</td><td class="right">{{ $order->required_date->format('d M Y') }}</td></tr>@endif
    <tr><td class="k">{{ $order->quotation ? 'Quotation' : 'Sale' }}</td><td class="right">{{ $order->quotation ? $order->quotation->reference() : 'Counter sale' }}</td></tr>
    @if ($order->payment_method)<tr><td class="k">Paid by</td><td class="right">{{ config("sales.counter.payment_methods.{$order->payment_method}", $order->payment_method) }}{{ $order->payment_reference ? ' ' . $order->payment_reference : '' }}</td></tr>@endif
    @if ($order->customer_reference)<tr><td class="k">Your LPO</td><td class="right">{{ $order->customer_reference }}</td></tr>@endif
@endsection

@section('content')
@php $c = $order->customer; @endphp
<table width="100%">
    <tr>
        <td width="50%" class="box">
            <div class="box-title">Customer</div>
            <span class="strong">{{ $c->name }}</span> ({{ $c->code }})<br>
            @if ($c->kra_pin)PIN {{ $c->kra_pin }}<br>@endif
            {{ collect([$c->phone, $c->email])->filter()->implode(' · ') }}
        </td>
        <td width="2%"></td>
        <td width="48%" class="box">
            <div class="box-title">Delivery</div>
            {{ $order->delivery_address ?: 'Collection from ' . $order->warehouse->branch?->name }}<br>
            Terms: {{ $order->payment_mode === 'credit' ? $order->credit_days . ' days credit' : 'Cash' }}
        </td>
    </tr>
</table>

<table class="lines">
    <thead><tr><th width="5%">#</th><th width="18%">Part no.</th><th>Description</th><th width="9%" class="right">Qty</th><th width="13%" class="right">Net price</th><th width="7%" class="right">VAT</th><th width="14%" class="right">Amount</th></tr></thead>
    <tbody>
    @foreach ($order->lines as $l)
        <tr class="{{ $loop->even ? 'alt' : '' }}">
            <td>{{ $l->line_no }}</td>
            <td class="mono">{{ $l->product->oem_number ?: $l->product->sku }}</td>
            <td>{{ $l->product->name }}@if ($l->description)<br><span class="muted small">{{ $l->description }}</span>@endif</td>
            <td class="right">{{ Qty::show($l->quantity) }} {{ $l->product->baseUnit?->code }}</td>
            <td class="right">{{ number_format((float) $l->net_price, 2) }}</td>
            <td class="right">{{ Qty::show($l->tax_rate) }}%</td>
            <td class="right">{{ number_format((float) $l->line_total, 2) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table width="100%" class="totals">
    <tr>
        <td width="55%" style="vertical-align:top">@if ($order->notes)<div class="box-title">Notes</div>{!! nl2br(e($order->notes)) !!}@endif</td>
        <td width="45%">
            <table width="100%">
                <tr><td>Subtotal (excl. VAT)</td><td class="right">KES {{ number_format((float) $order->subtotal, 2) }}</td></tr>
                <tr><td>VAT</td><td class="right">{{ number_format((float) $order->tax_total, 2) }}</td></tr>
                <tr class="grand"><td>Total</td><td class="right">KES {{ number_format((float) $order->total, 2) }}</td></tr>
            </table>
        </td>
    </tr>
</table>
<div class="note">{{ $order->quotation ? 'Order confirmation — not a tax invoice. Prices as quoted on ' . $order->quotation->reference() . '.' : 'Counter sale record — not a tax invoice. The tax invoice (signed by KRA eTIMS) is issued when the goods are handed over.' }}</div>
@endsection
