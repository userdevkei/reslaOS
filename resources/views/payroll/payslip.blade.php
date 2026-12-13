@extends('layouts.app')
@section('title', 'Payslip ' . ($p->snapshot['number'] ?? ''))

@section('content')
    <div class="page-header"><div><a href="{{ auth()->user()->can('payroll.view') ? route('payroll.show', $p->run) : route('my-hr') }}" class="back-link"><x-icon name="arrow-left"/> Back</a>
        <h1>{{ $p->snapshot['name'] ?? '' }} — {{ $p->run->periodLabel() }}</h1>
        <p><span class="mono">{{ $p->snapshot['number'] ?? '' }}</span> · {{ $p->snapshot['job_title'] ?? '' }} · {{ $p->run->number }} {!! $p->run->statusBadge() !!}
            @if ($p->hash)<span class="badge {{ $intact ? 'badge-success' : 'badge-danger' }}">{{ $intact ? 'Sealed' : 'TAMPERED — figures differ from approval' }}</span>@endif</p></div>
        <a href="{{ route('payroll.payslip.pdf', $p) }}" target="_blank" class="btn btn-primary btn-sm"><x-icon name="file-text"/> PDF</a></div>
    @if ($p->warnings)<div class="notice notice-warning"><x-icon name="alert"/><span>{{ collect($p->warnings)->implode(' ') }}</span></div>@endif
    <div class="product-layout">
        <div class="card"><div class="card-body two-col">
            <table class="table table-sm fs-sm"><thead><tr><th>Earnings</th><th class="text-end">KES</th></tr></thead><tbody>
                @foreach ($p->lines->where('kind', 'earning') as $l)<tr><td>{{ $l->name }}</td><td class="text-end">{{ number_format((float) $l->amount, 2) }}</td></tr>@endforeach
                <tr class="strong"><td>Gross pay</td><td class="text-end">{{ number_format((float) $p->gross, 2) }}</td></tr>
                @if ((float) $p->non_cash)<tr><td class="muted">Non-cash benefits (taxed, not paid)</td><td class="text-end muted">{{ number_format((float) $p->non_cash, 2) }}</td></tr>@endif
            </tbody></table>
            <table class="table table-sm fs-sm"><thead><tr><th>Deductions</th><th class="text-end">KES</th></tr></thead><tbody>
                @foreach ($p->lines->where('kind', 'statutory') as $l)<tr><td>{{ $l->name }}</td><td class="text-end">{{ number_format((float) $l->amount, 2) }}</td></tr>@endforeach
                @foreach ($p->lines->where('kind', 'deduction') as $l)<tr><td>{{ $l->name }}</td><td class="text-end">{{ number_format((float) $l->amount, 2) }}</td></tr>@endforeach
                <tr class="strong"><td>Total deductions</td><td class="text-end">{{ number_format((float) $p->total_deductions, 2) }}</td></tr>
                <tr class="strong"><td>NET PAY</td><td class="text-end">{{ number_format((float) $p->net_pay, 2) }}</td></tr>
            </tbody></table>
        </div></div>
        <aside class="stack">
            <div class="card"><div class="card-header"><h2 class="card-title">Tax working</h2></div><div class="card-body"><dl class="kv">
                <dt>Taxable earnings</dt><dd>{{ number_format((float) $p->gross + (float) $p->non_cash, 2) }}</dd>
                <dt>Less pension (incl. NSSF)</dt><dd>{{ number_format((float) $p->pension_allowable, 2) }}</dd>
                <dt>Less SHIF, AHL</dt><dd>{{ number_format((float) $p->shif + (float) $p->ahl_ee, 2) }}</dd>
                <dt>Taxable pay</dt><dd class="strong">{{ number_format((float) $p->taxable_pay, 2) }}</dd>
                <dt>Tax on bands</dt><dd>{{ number_format((float) $p->tax_before_relief, 2) }}</dd>
                <dt>Personal relief</dt><dd>−{{ number_format((float) $p->personal_relief, 2) }}</dd>
                @if ((float) $p->insurance_relief)<dt>Insurance relief</dt><dd>−{{ number_format((float) $p->insurance_relief, 2) }}</dd>@endif
                <dt>PAYE</dt><dd class="strong">{{ number_format((float) $p->paye, 2) }}</dd>
            </dl></div></div>
            <div class="card"><div class="card-header"><h2 class="card-title">Employer</h2></div><div class="card-body"><dl class="kv">
                <dt>NSSF employer</dt><dd>{{ number_format($p->nssfEmployer(), 2) }}</dd><dt>Housing Levy employer</dt><dd>{{ number_format((float) $p->ahl_er, 2) }}</dd>
                <dt>NITA</dt><dd>{{ number_format((float) $p->nita, 2) }}</dd><dt>Total cost</dt><dd class="strong">{{ number_format((float) $p->employer_cost, 2) }}</dd>
            </dl></div></div>
        </aside>
    </div>
@endsection
