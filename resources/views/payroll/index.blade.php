@extends('layouts.app')
@section('title', 'Payroll')

@section('content')
    <div class="page-header">
        <div><h1>Payroll</h1><p>Monthly runs: calculate → review → submit → approve (second person) → pay. Statutory rates come from effective-dated tables.</p></div>
        <div class="header-actions">
            @can('payroll.settings')<a href="{{ route('payroll.settings') }}" class="btn btn-secondary btn-sm"><x-icon name="sliders"/> Setup</a>@endcan
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <div class="product-layout">
        <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"desc"]]'>
            <thead><tr><th>Run</th><th>Period</th><th>Type</th><th>Scope</th><th>Pay date</th><th data-class="text-end">Staff</th><th data-class="text-end">Gross</th><th data-class="text-end">PAYE</th><th data-class="text-end">Net</th><th data-class="text-end">Employer cost</th><th>Status</th></tr></thead>
            <tbody>@foreach ($runs as $r)
                <tr class="{{ $r->status === 'cancelled' ? 'row-muted' : '' }}"><td class="mono"><a href="{{ route('payroll.show', $r) }}">{{ $r->number }}</a></td><td data-order="{{ $r->period }}">{{ $r->periodLabel() }}</td>
                    <td>{{ ucfirst($r->type) }}</td><td>{{ $r->branch?->name ?? 'All branches' }}</td><td>{{ $r->pay_date->format('d M Y') }}</td><td>{{ $r->employees_count }}</td>
                    <td>{{ number_format((float) $r->total_gross, 2) }}</td><td>{{ number_format((float) $r->total_paye, 2) }}</td><td class="strong">{{ number_format((float) $r->total_net, 2) }}</td>
                    <td>{{ number_format((float) $r->total_employer_cost, 2) }}</td><td>{!! $r->statusBadge() !!}@if ($r->warnings_count)<span class="badge badge-warning" title="Payslips with warnings">{{ $r->warnings_count }} ⚠</span>@endif</td></tr>
            @endforeach</tbody></table></div></div>

        <aside class="stack">
            @can('payroll.prepare')
                <form method="POST" action="{{ route('payroll.store') }}" class="card" data-loading novalidate>@csrf
                    <div class="card-header"><h2 class="card-title"><x-icon name="plus"/> New run</h2></div>
                    <div class="card-body stack-sm">
                        @include('partials.forms.field', ['name' => 'period', 'label' => 'Month', 'type' => 'month', 'value' => $nextPeriod, 'required' => true])
                        @include('partials.forms.select', ['name' => 'type', 'label' => 'Type', 'options' => ['regular' => 'Regular monthly', 'supplementary' => 'Supplementary (bonus, arrears, commission)'], 'value' => 'regular'])
                        @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'Scope', 'options' => $branches, 'empty' => 'All branches'])
                        @include('partials.forms.field', ['name' => 'pay_date', 'label' => 'Pay date', 'type' => 'date', 'value' => \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $nextPeriod . '-01')->day(min((int) setting('payroll.pay_day', 25), 28))->toDateString(), 'required' => true])
                        @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'maxlength' => 500])
                    </div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Create & calculate</button></div>
                </form>
            @endcan
            @can('payroll.payslips')
                <div class="card"><div class="card-header"><h2 class="card-title">Statutory worksheets</h2></div>
                    <form method="GET" class="card-body stack-sm" target="_blank" id="stat-form">
                        <select name="period" class="input input-sm" aria-label="Month">@foreach ($periods as $p)<option value="{{ $p }}">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $p . '-01')->format('F Y') }}</option>@endforeach</select>
                        <div class="inline-form">
                            @foreach (['p10' => 'P10 (PAYE)', 'nssf' => 'NSSF', 'shif' => 'SHIF', 'ahl' => 'Housing Levy'] as $k => $l)
                                <button type="submit" formaction="{{ route('payroll.statutory', $k) }}" class="btn btn-secondary btn-sm" @disabled($periods->isEmpty())>{{ $l }}</button>
                            @endforeach
                        </div>
                        <div class="small muted">Approved and paid runs of the month, regular + supplementary. All four are due by the 9th of the next month. Transfer the figures into each portal's current template.</div>
                    </form></div>
            @endcan
        </aside>
    </div>
@endsection
