@extends('layouts.app')
@section('title', 'Attendance summary')

@section('content')
    <div class="page-header"><div><a href="{{ route('hr.attendance.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to register</a><h1>Attendance — {{ $month->format('F Y') }}</h1>
        <p>"Deduct" = unexcused absent days the payroll will deduct at basic ÷ {{ config('hr.attendance.working_days_per_month') }}.</p></div>
        <form method="GET" class="inline-form"><input type="month" name="month" value="{{ $month->format('Y-m') }}" class="input" aria-label="Month"><button class="btn btn-secondary btn-sm">Show</button></form></div>
    @php $st = array_keys(config('hr.attendance.statuses')); @endphp
    <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
        <thead><tr><th>No.</th><th>Employee</th>@foreach ($st as $s)<th data-class="text-end">{{ config("hr.attendance.statuses.{$s}") }}</th>@endforeach<th data-class="text-end">Deduct</th><th data-class="text-end">OT normal</th><th data-class="text-end">OT rest</th></tr></thead>
        <tbody>@foreach ($employees as $e)
            @php $g = $rows[$e->id] ?? collect(); $by = $g->keyBy('status'); @endphp
            <tr><td class="mono">{{ $e->number }}</td><td>{{ $e->name }}</td>@foreach ($st as $s)<td>{{ $by[$s]->n ?? '' }}</td>@endforeach
                <td class="{{ $g->sum('deduct') ? 'text-danger strong' : '' }}">{{ (float) $g->sum('deduct') ?: '' }}</td><td>{{ (float) $g->sum('otn') ?: '' }}</td><td>{{ (float) $g->sum('otr') ?: '' }}</td></tr>
        @endforeach</tbody></table></div></div>
@endsection
