@extends('pdf.layout')
@section('title', 'P9A TAX DEDUCTION CARD')
@section('number', (string) $year)
@section('meta')
    <tr><td class="k">Employer PIN</td><td class="right">{{ setting('organization.kra_pin') ?: '—' }}</td></tr>
    <tr><td class="k">Employee PIN</td><td class="right">{{ $emp->kra_pin ?: '—' }}</td></tr>
@endsection
@section('content')
<table width="100%"><tr><td class="box"><div class="box-title">Employee</div><span class="strong">{{ $emp->name }}</span> ({{ $emp->number }}) · {{ $emp->job_title }}</td></tr></table>
@php $t = fn ($k) => collect($months)->sum($k); @endphp
<table class="lines">
    <thead><tr><th>Month</th><th class="right">Basic</th><th class="right">Benefits (non-cash)</th><th class="right">Gross pay</th><th class="right">NSSF</th><th class="right">Pension allowable</th><th class="right">SHIF</th><th class="right">Housing Levy</th><th class="right">Chargeable pay</th><th class="right">Tax charged</th><th class="right">Personal relief</th><th class="right">Insurance relief</th><th class="right">PAYE</th></tr></thead>
    <tbody>
    @foreach ($months as $m)
        <tr class="{{ $loop->even ? 'alt' : '' }}"><td>{{ $m['label'] }}</td>
            @foreach (['basic', 'benefits', 'gross', 'nssf', 'pension', 'shif', 'ahl', 'taxable', 'tax', 'relief', 'insurance', 'paye'] as $k)<td class="right">{{ $m[$k] ? number_format($m[$k], 2) : '—' }}</td>@endforeach</tr>
    @endforeach
    <tr><td class="strong">Total</td>@foreach (['basic', 'benefits', 'gross', 'nssf', 'pension', 'shif', 'ahl', 'taxable', 'tax', 'relief', 'insurance', 'paye'] as $k)<td class="right strong">{{ number_format($t($k), 2) }}</td>@endforeach</tr>
    </tbody>
</table>
<div class="note">Total PAYE deducted and remitted for {{ $year }}: KES {{ number_format($t('paye'), 2) }}. Use with your iTax individual return (due 30 June). Figures from approved payroll runs in RESLA OS.</div>
<table width="100%" class="sign"><tr><td width="45%" class="line">Employer's authorised signature & stamp</td><td width="10%"></td><td width="45%" class="line">Date</td></tr></table>
@endsection
