@extends('pdf.layout')
@php
    $est = $mode === 'estimate';
    $lines = $est ? $job->lines->where('status', '!=', 'declined') : $job->lines;
    $arrival = $job->inspections->firstWhere('stage', 'arrival');
@endphp
@section('title', $est ? 'ESTIMATE' : 'JOB CARD')
@section('number', $job->number)
@section('meta')
    <tr><td class="k">Date</td><td class="right">{{ ($job->arrived_at ?? $job->booked_for ?? now())->format('d M Y') }}</td></tr>
    <tr><td class="k">Type</td><td class="right">{{ \App\Models\ServiceJob::TYPES[$job->job_type] ?? $job->job_type }}</td></tr>
    @if ($job->advisor)<tr><td class="k">Advisor</td><td class="right">{{ $job->advisor->name }}</td></tr>@endif
    @if (! $est && $job->technician)<tr><td class="k">Technician</td><td class="right">{{ $job->technician->name }}</td></tr>@endif
@endsection
@section('content')
<table width="100%"><tr>
    <td class="box" width="50%"><div class="box-title">Customer</div><span class="strong">{{ $job->customer->name }}</span> ({{ $job->customer->code }})<br>{{ collect([$job->contact_name, $job->contact_phone ?? $job->customer->phone, $job->customer->email])->filter()->implode(' · ') }}</td>
    <td class="box" width="50%"><div class="box-title">Vehicle</div><span class="strong">{{ $job->vehicle->registration }}</span> {{ $job->vehicle->vehicleModel?->name }} {{ $job->vehicle->year }}<br>
        VIN {{ $job->vehicle->vin ?? '—' }} · {{ $job->odometer_in ? number_format($job->odometer_in) . ' km' : '' }}{{ $job->fuel_in ? ' · fuel ' . $job->fuel_in : '' }}</td>
</tr></table>
<table width="100%"><tr><td class="box"><div class="box-title">Customer request</div>{!! nl2br(e($job->complaint)) !!}
    @if ($job->diagnosis)<div class="box-title" style="margin-top:2mm">Findings</div>{!! nl2br(e($job->diagnosis)) !!}@endif</td></tr></table>
<table class="lines"><thead><tr><th width="5%">#</th><th>Description</th><th class="right" width="10%">Qty</th><th class="right" width="14%">Price</th><th class="right" width="8%">Disc</th><th class="right" width="15%">Amount</th>@unless ($est)<th width="11%">Status</th>@endunless</tr></thead><tbody>
    @foreach ($lines as $l)<tr class="{{ $loop->even ? 'alt' : '' }}"><td>{{ $l->line_no }}</td><td>{{ $l->description }}</td><td class="right">{{ rtrim(rtrim(number_format((float) $l->quantity, 2), '0'), '.') }} {{ $l->unit }}</td>
        <td class="right">{{ number_format((float) $l->unit_price, 2) }}</td><td class="right">{{ (float) $l->discount_percent ? rtrim(rtrim(number_format((float) $l->discount_percent, 2), '0'), '.') . '%' : '' }}</td><td class="right">{{ number_format((float) $l->line_total, 2) }}</td>
        @unless ($est)<td>{{ ucfirst($l->status) }}</td>@endunless</tr>@endforeach
</tbody></table>
<table width="100%" class="totals"><tr><td width="55%"></td><td width="45%"><table width="100%">
    <tr><td>Labour</td><td class="right">{{ number_format((float) $job->labour_total, 2) }}</td></tr>
    <tr><td>Parts</td><td class="right">{{ number_format((float) $job->parts_total, 2) }}</td></tr>
    @if ((float) $job->other_total)<tr><td>Sublet / other</td><td class="right">{{ number_format((float) $job->other_total, 2) }}</td></tr>@endif
    <tr><td>VAT</td><td class="right">{{ number_format((float) $job->tax_total, 2) }}</td></tr>
    <tr class="grand"><td>Total</td><td class="right">KES {{ number_format((float) $job->total, 2) }}</td></tr></table></td></tr></table>
@if ($est)
    <div class="note">Prices are estimates excluding work not yet diagnosed; any additional work is quoted and done only with your approval. Parts prices hold for 7 days.
        Vehicles are left at the owner's risk. Uncollected vehicles 7 days after notification attract storage charges.</div>
    <table width="100%" style="margin-top:8mm"><tr><td width="50%">Authorised by (name): ______________________</td><td width="50%">Signature / date: ______________________</td></tr></table>
@else
    @if ($arrival && $arrival->failures())<div class="note"><span class="strong">Arrival condition:</span> @foreach ($arrival->failures() as $f){{ $f['label'] }} ({{ $f['result'] }}{{ $f['note'] ? ': ' . $f['note'] : '' }}); @endforeach {{ $arrival->notes }}</div>@endif
    @if ($job->recommendations)<div class="note"><span class="strong">Recommended / declined:</span> {{ $job->recommendations }}</div>@endif
    <table width="100%" style="margin-top:8mm"><tr><td width="33%">Technician: ______________</td><td width="33%">Quality check: ______________</td><td width="33%">Customer: ______________</td></tr></table>
@endif
@endsection
