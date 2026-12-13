@extends('layouts.app')
@section('title', 'Leave balances')

@section('content')
    <div class="page-header"><div><a href="{{ route('hr.leave.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to leave</a><h1>Leave balances {{ $year }}</h1>
        <p>Ledger totals (accruals, grants, carry-forward, taken, adjustments). Adjust from an employee's Leave tab.</p></div>
        <form method="GET" class="inline-form"><input type="number" name="year" value="{{ $year }}" class="input" style="max-width:100px" aria-label="Year"><button class="btn btn-secondary btn-sm">Show</button></form></div>
    <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
        <thead><tr><th>No.</th><th>Employee</th><th>Department</th>@foreach ($types as $t)<th data-class="text-end">{{ $t->name }}</th>@endforeach</tr></thead>
        <tbody>@foreach ($employees as $e)
            <tr><td class="mono">{{ $e->number }}</td><td><a href="{{ route('hr.employees.show', [$e, 'leave']) }}">{{ $e->name }}</a></td><td>{{ $e->department?->name ?? '—' }}</td>
                @foreach ($types as $t)@php $v = (float) ($sums[$e->id][$t->id] ?? 0); @endphp<td class="{{ $v < 0 ? 'text-danger' : '' }}">{{ rtrim(rtrim(number_format($v, 2), '0'), '.') }}</td>@endforeach</tr>
        @endforeach</tbody></table></div></div>
@endsection
