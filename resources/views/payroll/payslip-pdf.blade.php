@extends('pdf.layout')
@section('title', 'PAYSLIP')
@section('number', $slips->count() === 1 ? ($slips->first()->run->periodLabel()) : $slips->first()?->run?->periodLabel())
@section('meta')
    @php $r = $slips->first()?->run; @endphp
    @if ($r)<tr><td class="k">Run</td><td class="right">{{ $r->number }}</td></tr><tr><td class="k">Pay date</td><td class="right">{{ $r->pay_date->format('d M Y') }}</td></tr>@endif
@endsection
@section('content')
@foreach ($slips as $p)
    @php $s = $p->snapshot; $earn = $p->lines->where('kind', 'earning'); $ded = $p->lines->whereIn('kind', ['statutory', 'deduction']); $er = $p->lines->where('kind', 'employer'); @endphp
    @if (! $loop->first)<pagebreak />@endif
    <table width="100%"><tr>
        <td width="58%" class="box"><div class="box-title">Employee</div><span class="strong">{{ $s['name'] ?? '' }}</span> ({{ $s['number'] ?? '' }})<br>{{ $s['job_title'] ?? '' }}{{ ! empty($s['department']) ? ' · ' . $s['department'] : '' }}{{ ! empty($s['branch']) ? ' · ' . $s['branch'] : '' }}<br>
            <span class="small">KRA PIN {{ $s['kra_pin'] ?? '—' }} · NSSF {{ $s['nssf_no'] ?? '—' }} · SHA {{ $s['shif_no'] ?? '—' }}</span></td>
        <td width="2%"></td>
        <td width="40%" class="box"><div class="box-title">Payment</div>{{ $s['payment'] ?? '' }}<br><span class="small">{{ $p->run->periodLabel() }}{{ $p->run->type === 'supplementary' ? ' — supplementary' : '' }}@if ($p->days_payable && $p->days_payable < $p->run->periodStart()->daysInMonth) · {{ (float) $p->days_payable }} days @endif</span></td>
    </tr></table>
    <table width="100%" style="margin-top:4mm"><tr>
        <td width="49%" style="vertical-align:top">
            <table class="lines" style="margin-top:0"><thead><tr><th>Earnings</th><th class="right" width="32%">KES</th></tr></thead><tbody>
                @foreach ($earn as $l)<tr class="{{ $loop->even ? 'alt' : '' }}"><td>{{ $l->name }}</td><td class="right">{{ number_format((float) $l->amount, 2) }}</td></tr>@endforeach
                <tr><td class="strong">Gross pay</td><td class="right strong">{{ number_format((float) $p->gross, 2) }}</td></tr>
                @if ((float) $p->non_cash)<tr><td class="muted">Non-cash benefits (taxed only)</td><td class="right muted">{{ number_format((float) $p->non_cash, 2) }}</td></tr>@endif
            </tbody></table></td>
        <td width="2%"></td>
        <td width="49%" style="vertical-align:top">
            <table class="lines" style="margin-top:0"><thead><tr><th>Deductions</th><th class="right" width="32%">KES</th></tr></thead><tbody>
                @foreach ($ded as $l)<tr class="{{ $loop->even ? 'alt' : '' }}"><td>{{ $l->name }}</td><td class="right">{{ number_format((float) $l->amount, 2) }}</td></tr>@endforeach
                <tr><td class="strong">Total deductions</td><td class="right strong">{{ number_format((float) $p->total_deductions, 2) }}</td></tr>
            </tbody></table></td>
    </tr></table>
    <table width="100%" class="totals"><tr class="grand"><td>NET PAY</td><td class="right">KES {{ number_format((float) $p->net_pay, 2) }}</td></tr></table>
    <table width="100%" style="margin-top:4mm"><tr>
        <td width="49%" class="box small"><div class="box-title">Tax</div>
            Taxable pay {{ number_format((float) $p->taxable_pay, 2) }} · tax {{ number_format((float) $p->tax_before_relief, 2) }} · relief {{ number_format((float) $p->personal_relief + (float) $p->insurance_relief, 2) }} · PAYE {{ number_format((float) $p->paye, 2) }}<br>
            Allowable: pension incl. NSSF {{ number_format((float) $p->pension_allowable, 2) }}, SHIF {{ number_format((float) $p->shif, 2) }}, Housing Levy {{ number_format((float) $p->ahl_ee, 2) }}</td>
        <td width="2%"></td>
        <td width="49%" class="box small"><div class="box-title">Paid by your employer on top</div>
            @foreach ($er as $l){{ $l->name }} {{ number_format((float) $l->amount, 2) }}@if (! $loop->last) · @endif @endforeach</td>
    </tr></table>
    @if (setting('payroll.payslip_note'))<div class="note">{{ setting('payroll.payslip_note') }}</div>@endif
    <div class="small muted" style="margin-top:3mm">{{ $p->hash ? 'Seal ' . substr($p->hash, 0, 16) . '…' : 'Draft — not yet approved' }} · Confidential</div>
@endforeach
@endsection
