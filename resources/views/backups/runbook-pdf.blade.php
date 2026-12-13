@extends('pdf.layout')
@section('title', 'RECOVERY RUNBOOK')
@section('number', now()->format('d M Y'))
@section('meta')
    <tr><td class="k">RPO / RTO</td><td class="right">{{ $settings['rpo_hours'] }} h / {{ $settings['rto_hours'] }} h</td></tr>
    <tr><td class="k">Database</td><td class="right">{{ $db }}</td></tr>
@endsection
@section('content')
    <style>h3{font-family:intersemibold;font-size:10pt;margin:4mm 0 1mm 0} ol{margin:0 0 0 5mm} li{margin-bottom:1mm} code{font-family:jetbrainsmono;font-size:7.6pt}</style>
    @include('backups.partials.runbook')
@endsection
