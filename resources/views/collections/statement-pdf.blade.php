@extends('pdf.layout')
@php $c = $st['customer']; @endphp
@section('title', 'STATEMENT OF ACCOUNT')
@section('number', $c->code)
@section('meta')
    <tr><td class="k">Period</td><td class="right">{{ $st['from']->format('d M Y') }} – {{ $st['to']->format('d M Y') }}</td></tr>
    <tr><td class="k">Balance due</td><td class="right">KES {{ number_format(max(0, $st['closing']), 2) }}</td></tr>
@endsection
@section('content')
<table width="100%"><tr><td class="box"><div class="box-title">Customer</div><span class="strong">{{ $c->name }}</span> ({{ $c->code }})<br>@if ($c->kra_pin)PIN {{ $c->kra_pin }}<br>@endif{{ collect([$c->phone, $c->email])->filter()->implode(' · ') }}</td></tr></table>
<table class="lines"><thead><tr><th width="12%">Date</th><th width="16%">Reference</th><th>Details</th><th width="12%" class="right">Debit</th><th width="12%" class="right">Credit</th><th width="13%" class="right">Balance</th></tr></thead><tbody>
    <tr><td>{{ $st['from']->format('d M Y') }}</td><td></td><td class="strong">Opening balance</td><td></td><td></td><td class="right">{{ number_format($st['opening'], 2) }}</td></tr>
    @foreach ($st['lines'] as $l)<tr class="{{ $loop->even ? 'alt' : '' }}"><td>{{ $l['date']->format('d M Y') }}</td><td>{{ $l['ref'] }}</td><td>{{ $l['text'] }}</td><td class="right">{{ $l['debit'] ? number_format($l['debit'], 2) : '' }}</td><td class="right">{{ $l['credit'] ? number_format($l['credit'], 2) : '' }}</td><td class="right">{{ number_format($l['balance'], 2) }}</td></tr>@endforeach
</tbody></table>
<table class="lines"><thead><tr>@foreach (array_column(config('finance.collections.buckets'), 2) as $l)<th class="right">{{ $l }}</th>@endforeach<th class="right">Total due</th></tr></thead>
    <tbody><tr>@foreach ($st['buckets'] as $v)<td class="right">{{ number_format($v, 2) }}</td>@endforeach<td class="right strong">{{ number_format(max(0, $st['closing']), 2) }}</td></tr></tbody></table>
<div class="note">Pay by M-Pesa or bank transfer using your customer number {{ $c->code }} (or the invoice number) as the account reference. Queries: {{ setting('organization.email') ?: setting('organization.phone') }}.</div>
@endsection
