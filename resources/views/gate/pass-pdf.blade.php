@extends('pdf.layout')
@section('title', 'GATE PASS')
@section('number', $pass->number)
@section('meta')
    <tr><td class="k">Issued</td><td class="right">{{ $pass->created_at->format('d M Y H:i') }}</td></tr>
    <tr><td class="k">Valid until</td><td class="right">{{ $pass->valid_until->format('d M Y H:i') }}</td></tr>
    <tr><td class="k">Branch</td><td class="right">{{ $pass->branch?->name }}</td></tr>
@endsection
@section('content')
<table width="100%"><tr>
    <td class="box" width="62%"><div class="box-title">{{ $pass->kind === 'vehicle' ? 'Vehicle' : 'Goods' }}</div>
        @if ($pass->registration)<div style="font-size:20pt;font-weight:bold;letter-spacing:1px">{{ $pass->registration }}</div>@endif
        {{ $pass->description }}<br>
        @if ($pass->issued_to)Released to: <span class="strong">{{ $pass->issued_to }}</span><br>@endif
        Issued by {{ $pass->issuer?->name }}
        @if ($pass->status !== 'issued')<div style="color:#dc2626;font-weight:bold;margin-top:2mm">{{ strtoupper($pass->status) }}{{ $pass->void_reason ? ' — ' . $pass->void_reason : '' }}</div>@endif</td>
    <td class="box" width="38%" style="text-align:center"><barcode code="{{ route('gate.scan', $pass->token) }}" type="QR" size="1.1" error="M" disableborder="1" /><br><span style="font-size:7pt">Gate: scan or enter {{ $pass->number }}</span></td>
</tr></table>
<div class="note">The gate officer checks the registration against this pass and records the exit. One exit only; the pass expires at the time shown.</div>
<table width="100%" style="margin-top:8mm"><tr><td width="50%">Gate officer: ______________________</td><td width="50%">Time out: ______________</td></tr></table>
@endsection
