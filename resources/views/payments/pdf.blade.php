@extends('pdf.layout')
@php $p = $payment; @endphp
@section('title', 'RECEIPT')
@section('number', $p->number)
@section('meta')
    <tr><td class="k">Date</td><td class="right">{{ $p->received_on->format('d M Y') }}</td></tr>
    <tr><td class="k">Method</td><td class="right">{{ $p->methodLabel() }}</td></tr>
    @if ($p->reference)<tr><td class="k">Reference</td><td class="right">{{ $p->reference }}</td></tr>@endif
@endsection
@section('content')
<table width="100%"><tr><td class="box"><div class="box-title">Received from</div><span class="strong">{{ $p->customer->name }}</span> ({{ $p->customer->code }})<br>{{ collect([$p->customer->phone, $p->customer->email])->filter()->implode(' · ') }}</td></tr></table>
<table class="lines"><thead><tr><th>Applied to</th><th class="right" width="25%">Amount</th></tr></thead><tbody>
    @foreach ($p->allocations as $a)<tr class="{{ $loop->even ? 'alt' : '' }}"><td>Invoice {{ $a->invoice->number }} ({{ $a->invoice->invoice_date->format('d M Y') }})</td><td class="right">{{ number_format((float) $a->amount, 2) }}</td></tr>@endforeach
    @if ((float) $p->unallocated > 0)<tr><td>Held on account</td><td class="right">{{ number_format((float) $p->unallocated, 2) }}</td></tr>@endif
</tbody></table>
<table width="100%" class="totals"><tr><td width="55%"></td><td width="45%"><table width="100%"><tr class="grand"><td>Amount received</td><td class="right">KES {{ number_format((float) $p->amount, 2) }}</td></tr></table></td></tr></table>
<div class="note">Received by {{ $p->receiver?->name ?? 'M-Pesa (automatic)' }}. Thank you.</div>
@endsection
