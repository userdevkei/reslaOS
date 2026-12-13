@extends('layouts.app')
@section('title', 'My HR')

@section('content')
    <div class="page-header">
        <div><h1>{{ $emp->name }}</h1><p><span class="mono">{{ $emp->number }}</span> · {{ $emp->job_title }} · {{ $emp->department?->name }} · {{ $emp->branch?->name }} · reports to {{ $emp->supervisor?->name ?? '—' }}</p></div>
        <div class="header-actions">
            <a href="{{ route('hr.leave.create') }}" class="btn btn-primary btn-sm"><x-icon name="calendar"/> Request leave</a>
            <details class="inline-pop"><summary class="btn btn-secondary btn-sm">P9 tax card</summary>
                <div class="inline-pop-body stack-sm">@foreach ($years as $y)<a href="{{ route('my-hr.p9', $y) }}" target="_blank" class="btn btn-ghost btn-sm">{{ $y }}</a>@endforeach</div></details>
        </div>
    </div>
    <div class="product-layout">
        <div class="stack">
            <div class="card"><div class="card-header"><h2 class="card-title">Leave {{ now()->year }}</h2></div><div class="card-body">@include('hr.leave.partials.balances', ['summary' => $summary])</div></div>
            <div class="card"><div class="card-header"><h2 class="card-title">My leave requests</h2></div>
                <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"desc"]]'>
                    <thead><tr><th>Type</th><th>From</th><th>To</th><th data-class="text-end">Days</th><th>Status</th></tr></thead>
                    <tbody>@foreach ($requests as $r)<tr><td><a href="{{ route('hr.leave.show', $r) }}">{{ $r->type->name }}</a></td><td data-order="{{ $r->start_date->format('Ymd') }}">{{ $r->start_date->format('d M Y') }}</td><td>{{ $r->end_date->format('d M Y') }}</td><td>{{ (float) $r->days }}</td><td>{!! $r->statusBadge() !!}</td></tr>@endforeach</tbody>
                </table></div></div>
            <div class="card"><div class="card-header"><h2 class="card-title">My payslips</h2><span class="small muted">Emailed copies open with your KRA PIN (capitals).</span></div>
                <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"desc"]]'>
                    <thead><tr><th>Period</th><th data-class="text-end">Gross</th><th data-class="text-end">Deductions</th><th data-class="text-end">Net pay</th><th data-orderable="false"></th></tr></thead>
                    <tbody>@foreach ($payslips as $p)<tr><td data-order="{{ $p->run->period }}">{{ $p->run->periodLabel() }}{{ $p->run->type === 'supplementary' ? ' (supplementary)' : '' }}</td>
                        <td>{{ number_format((float) $p->gross, 2) }}</td><td>{{ number_format((float) $p->total_deductions, 2) }}</td><td class="strong">{{ number_format((float) $p->net_pay, 2) }}</td>
                        <td class="text-end"><a href="{{ route('my-hr.payslip', $p) }}" target="_blank" class="btn btn-ghost btn-sm"><x-icon name="file-text"/> PDF</a></td></tr>@endforeach</tbody>
                </table></div></div>
        </div>
        <aside class="stack">
            <div class="card"><div class="card-header"><h2 class="card-title">My record</h2></div><div class="card-body"><dl class="kv">
                <dt>Hired</dt><dd>{{ $emp->hire_date->format('d M Y') }} ({{ $emp->serviceLabel() }})</dd>
                <dt>Type</dt><dd>{{ config("hr.employment_types.{$emp->employment_type}") }}</dd>
                <dt>Phone</dt><dd>{{ $emp->phone ?? '—' }}</dd><dt>Work email</dt><dd>{{ $emp->work_email ?? '—' }}</dd>
                <dt>KRA PIN</dt><dd class="mono">{{ $emp->kra_pin ?? '—' }}</dd><dt>NSSF / SHA</dt><dd class="mono">{{ $emp->nssf_no ?? '—' }} / {{ $emp->shif_no ?? '—' }}</dd>
                <dt>Paid to</dt><dd>{{ $emp->paymentLabel() }}</dd>
                <dt>Emergency</dt><dd>{{ $emp->contacts->where('is_emergency', true)->map(fn ($c) => $c->name . ' ' . $c->phone)->implode('; ') ?: '—' }}</dd>
            </dl><div class="small muted mt-1">Something wrong? Tell HR — changes to pay details need a second approver.</div></div></div>
            @if ($team->isNotEmpty())
                <div class="card"><div class="card-header"><h2 class="card-title">My team</h2>@can('hr.leave.approve_team')<a href="{{ route('hr.leave.index') }}" class="btn btn-ghost btn-sm">Leave to decide</a>@endcan</div>
                    <div class="card-body small">@foreach ($team as $t)<div>{{ $t->name }} · {{ $t->job_title }}</div>@endforeach</div></div>
            @endif
        </aside>
    </div>
@endsection
