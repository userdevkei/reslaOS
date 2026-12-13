@extends('pdf.layout')
@use('App\Services\Stock\Qty')

@section('title', 'DELIVERY NOTE')

@section('number', $delivery->number)

@section('meta')
    <tr><td class="k">Date</td><td class="right">{{ $delivery->delivery_date->format('d M Y') }}</td></tr>
    <tr><td class="k">Order</td><td class="right">{{ $order->number }}</td></tr>
    @if ($order->customer_reference)<tr><td class="k">Your LPO</td><td class="right">{{ $order->customer_reference }}</td></tr>@endif
@endsection

@section('content')
@php $c = $order->customer; @endphp
<table width="100%">
    <tr>
        <td width="50%" class="box">
            <div class="box-title">Deliver to</div>
            <span class="strong">{{ $c->name }}</span> ({{ $c->code }})<br>
            {{ $order->delivery_address ?: 'Collected' }}<br>
            {{ $c->phone }}
        </td>
        <td width="2%"></td>
        <td width="48%" class="box">
            <div class="box-title">Dispatched from</div>
            {{ $order->warehouse->name }} ({{ $order->warehouse->code }})<br>
            {{ ($delivery->method ?? 'delivery') === 'collection' ? 'Collected by the customer' : 'Delivered to the customer' }}<br>
            @if ($delivery->vehicle_reg)Vehicle: {{ $delivery->vehicle_reg }}<br>@endif
            Issued by: {{ $delivery->creator?->name }}
        </td>
    </tr>
</table>

<table class="lines">
    <thead><tr><th width="6%">#</th><th width="22%">Part no.</th><th>Description</th><th width="14%" class="right">Qty delivered</th><th width="14%" class="right">Qty ordered</th></tr></thead>
    <tbody>
    @foreach ($delivery->lines as $dl)
        <tr class="{{ $loop->even ? 'alt' : '' }}">
            <td>{{ $dl->orderLine?->line_no }}</td>
            <td class="mono">{{ $dl->product->oem_number ?: $dl->product->sku }}</td>
            <td>{{ $dl->product->name }}</td>
            <td class="right strong">{{ Qty::show($dl->quantity) }} {{ $dl->product->baseUnit?->code }}</td>
            <td class="right">{{ Qty::show($dl->orderLine?->quantity) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

@if ($delivery->notes)<p><span class="strong">Notes:</span> {{ $delivery->notes }}</p>@endif

<table width="100%" class="sign">
    <tr>
        <td width="45%"><div class="line">Issued by<br><span class="strong">{{ $delivery->creator?->name }}</span></div></td>
        <td width="10%"></td>
        <td width="45%"><div class="line">Received in good order by<br><span class="strong">{{ $delivery->received_by ?? ' ' }}</span><br><span class="muted small">Name, signature, ID, date</span></div></td>
    </tr>
</table>
<div class="note">Goods remain the property of the seller until paid in full. Check parts on receipt; claims for shortages must be made within 48 hours.</div>
@endsection
