@extends('layouts.app')
@section('title', 'Payroll ' . $run->number)

@section('content')
    <div class="page-header">
        <div><a href="{{ route('payroll.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to payroll</a>
            <h1>{{ $run->periodLabel() }} {{ $run->type === 'supplementary' ? '(supplementary)' : '' }} {!! $run->statusBadge() !!}</h1>
            <p><span class="mono">{{ $run->number }}</span> · {{ $run->branch?->name ?? 'All branches' }} · pay date {{ $run->pay_date->format('d M Y') }} · calculated {{ $run->calculated_at ? local_datetime($run->calculated_at) : 'never' }}
                @if ($run->payment_reference) · paid ref <span class="mono">{{ $run->payment_reference }}</span>@endif</p></div>
        <div class="header-actions">
            @if ($run->isEditable())@can('payroll.prepare')
                <form method="POST" action="{{ route('payroll.calculate', $run) }}" data-loading>@csrf<button class="btn btn-primary btn-sm" type="submit"><x-icon name="refresh"/> Recalculate</button></form>
            @endcan @endif
            <details class="inline-pop"><summary class="btn btn-secondary btn-sm"><x-icon name="download"/> Reports</summary>
                <div class="inline-pop-body stack-sm">
                    <a href="{{ route('payroll.export', [$run, 'register']) }}" class="btn btn-ghost btn-sm">Payroll register (Excel)</a>
                    <a href="{{ route('payroll.export', [$run, 'deductions']) }}" class="btn btn-ghost btn-sm">Third-party deductions</a>
                    @can('payroll.payslips')<a href="{{ route('payroll.payslips.pdf', $run) }}" target="_blank" class="btn btn-ghost btn-sm">All payslips (PDF)</a>@endcan
                    @can('payroll.pay')@if (in_array($run->status, ['approved', 'paid'], true))
                        <a href="{{ route('payroll.export', [$run, 'bank']) }}" class="btn btn-ghost btn-sm">Bank transfer file</a>
                        <a href="{{ route('payroll.export', [$run, 'mpesa']) }}" class="btn btn-ghost btn-sm">M-Pesa B2C file</a>
                    @endif @endcan
                </div></details>
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    @if (session('import_errors'))<div class="card"><div class="card-body small">@foreach (array_slice(session('import_errors'), 0, 50, true) as $line => $msg)<div>Row {{ $line }}: {{ $msg }}</div>@endforeach</div></div>@endif
    @if ($run->warnings_count)<div class="notice notice-warning"><x-icon name="alert"/><span>{{ $run->warnings_count }} payslip(s) have warnings (rows highlighted). {{ config('hr.payroll.one_third_rule_blocks') ? 'Submission is blocked while any take-home is below one third of pay.' : '' }}</span></div>@endif

    <div class="stat-row">
        @foreach ([['Gross pay', $run->total_gross], ['PAYE', $run->total_paye], ['NSSF (ee + er)', (float) $run->total_nssf_ee + (float) $run->total_nssf_er], ['SHIF', $run->total_shif],
                   ['Housing Levy (ee + er)', (float) $run->total_ahl_ee + (float) $run->total_ahl_er], ['Other deductions', $run->total_other_deductions], ['Net pay', $run->total_net], ['Employer cost', $run->total_employer_cost]] as [$l, $v])
            <div class="stat"><div class="stat-label">{{ $l }}</div><div class="stat-value">{{ number_format((float) $v, 0) }}</div></div>
        @endforeach
    </div>

    <div class="product-layout">
        <div class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">{{ $run->employees_count }} payslips</h2>@if ($prevRun)<span class="small muted">Δ net vs {{ $prevRun->periodLabel() }}</span>@endif</div>
                <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
                    <thead><tr><th>No.</th><th>Employee</th><th data-class="text-end">Basic</th><th data-class="text-end">Gross</th><th data-class="text-end">Taxable</th><th data-class="text-end">PAYE</th><th data-class="text-end">NSSF</th><th data-class="text-end">SHIF</th><th data-class="text-end">AHL</th><th data-class="text-end">Other</th><th data-class="text-end">Net</th><th data-class="text-end">Δ net</th><th>Paid by</th><th data-orderable="false"></th></tr></thead>
                    <tbody>@foreach ($slips as $p)
                        @php $d = isset($prev[$p->employee_id]) ? (float) $p->net_pay - (float) $prev[$p->employee_id]->net_pay : null; @endphp
                        <tr class="{{ $p->warnings ? 'row-warn' : '' }}" title="{{ collect($p->warnings)->implode(' ') }}">
                            <td class="mono">{{ $p->snapshot['number'] ?? '' }}</td><td class="strong">{{ $p->snapshot['name'] ?? '' }}<div class="muted small">{{ $p->snapshot['job_title'] ?? '' }}</div></td>
                            <td>{{ number_format((float) $p->basic, 2) }}</td><td>{{ number_format((float) $p->gross, 2) }}</td><td>{{ number_format((float) $p->taxable_pay, 2) }}</td>
                            <td>{{ number_format((float) $p->paye, 2) }}</td><td>{{ number_format($p->nssfEmployee(), 2) }}</td><td>{{ number_format((float) $p->shif, 2) }}</td><td>{{ number_format((float) $p->ahl_ee, 2) }}</td>
                            <td>{{ number_format((float) $p->other_deductions, 2) }}</td><td class="strong">{{ number_format((float) $p->net_pay, 2) }}</td>
                            <td class="{{ $d !== null && abs($d) > 0.1 * max(1, (float) $p->net_pay) ? 'strong text-danger' : 'muted' }}" data-order="{{ $d ?? 0 }}">{{ $d === null ? 'new' : ($d >= 0 ? '+' : '') . number_format($d, 0) }}</td>
                            <td class="small">{{ $p->snapshot['payment'] ?? '' }}</td>
                            <td class="text-end"><a href="{{ route('payroll.payslip', $p) }}" class="btn btn-ghost btn-sm">View</a></td></tr>
                    @endforeach</tbody></table></div>
            </div>

            <div class="card">
                <div class="card-header"><h2 class="card-title">One-off inputs this run</h2><span class="small muted">Bonus, arrears, overtime corrections, advances. Recalculate after changes.</span></div>
                <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
                    <thead><tr><th>Employee</th><th>Item</th><th data-class="text-end">Amount</th><th>Note</th><th data-orderable="false"></th></tr></thead>
                    <tbody>@foreach ($inputs as $in)<tr><td>{{ $in->employee->name }} <span class="mono small muted">{{ $in->employee->number }}</span></td><td>{{ $in->item->name }} <span class="small muted">({{ $in->item->kind }})</span></td>
                        <td>{{ number_format((float) $in->amount, 2) }}</td><td class="small wrap">{{ $in->note }}</td>
                        <td class="text-end">@if ($run->isEditable())@can('payroll.prepare')<form method="POST" action="{{ route('payroll.inputs.destroy', [$run, $in]) }}">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Remove</button></form>@endcan @endif</td></tr>@endforeach</tbody>
                </table></div>
                @if ($run->isEditable())@can('payroll.prepare')
                    <form method="POST" action="{{ route('payroll.inputs.store', $run) }}" class="card-footer-bar inline-form" novalidate>@csrf
                        <select name="employee_id" class="input input-sm" aria-label="Employee" required><option value="">Employee…</option>@foreach ($staff as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                        <select name="pay_item_id" class="input input-sm" aria-label="Item">@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }} ({{ $i->kind }})</option>@endforeach</select>
                        <input type="number" step="any" name="amount" class="input" placeholder="KES" required aria-label="Amount" style="max-width:130px">
                        <input type="text" name="note" class="input" placeholder="Note" maxlength="255" aria-label="Note">
                        <button class="btn btn-primary btn-sm" type="submit"><x-icon name="plus"/> Add</button></form>
                    <div class="card-footer-bar inline-form">
                        <a href="{{ route('payroll.inputs.template', $run) }}" class="btn btn-ghost btn-sm"><x-icon name="download"/> Inputs template</a>
                        <form method="POST" action="{{ route('payroll.inputs.import', $run) }}" enctype="multipart/form-data" class="inline-form">@csrf<input type="file" name="file" accept=".xlsx,.xls,.csv" class="input" required aria-label="File"><button class="btn btn-secondary btn-sm">Upload inputs</button></form>
                    </div>
                @endcan @endif
            </div>

            <div class="card">
                <div class="card-header"><h2 class="card-title">Summary & journal</h2><span class="small muted">Post manually until the General Ledger (M040) is live.</span></div>
                <div class="card-body two-col">
                    <table class="table table-sm fs-sm"><thead><tr><th>Item</th><th class="text-end">Count</th><th class="text-end">KES</th></tr></thead>
                        <tbody>@foreach ($summary['lines'] as $l)<tr><td>{{ $l['name'] }} <span class="small muted">{{ $l['kind'] }}</span></td><td class="text-end">{{ $l['n'] }}</td><td class="text-end">{{ number_format($l['amount'], 2) }}</td></tr>@endforeach</tbody></table>
                    <table class="table table-sm fs-sm"><thead><tr><th>Account</th><th class="text-end">Debit</th><th class="text-end">Credit</th></tr></thead>
                        <tbody>@foreach ($summary['journal'] as [$a, $dr, $cr])@continue(! $dr && ! $cr)<tr><td>{{ $a }}</td><td class="text-end">{{ $dr ? number_format($dr, 2) : '' }}</td><td class="text-end">{{ $cr ? number_format($cr, 2) : '' }}</td></tr>@endforeach
                        <tr class="strong"><td>Total</td><td class="text-end">{{ number_format(collect($summary['journal'])->sum(1), 2) }}</td><td class="text-end">{{ number_format(collect($summary['journal'])->sum(2), 2) }}</td></tr></tbody></table>
                </div>
            </div>
        </div>
        <aside class="stack">
            @include('workflow.panel', ['subject' => $run, 'workflow' => 'payroll_run'])
            @if ($run->status === 'approved')@can('payroll.pay')
                <form method="POST" action="{{ route('payroll.pay', $run) }}" class="card" data-confirm="Mark {{ $run->number }} paid? Loans run down, commissions settle and payslips are emailed." data-confirm-button="Mark paid" data-confirm-tone="primary">@csrf
                    <div class="card-header"><h2 class="card-title">Payment</h2></div>
                    <div class="card-body stack-sm"><div class="small muted">Download the bank and M-Pesa files from Reports, release them in the bank portal, then record the batch reference. Must be someone other than the final approver.</div>
                        <input type="text" name="reference" class="input" placeholder="Bank batch / M-Pesa reference" maxlength="120" required aria-label="Reference"></div>
                    <div class="card-footer-bar"><button class="btn btn-primary btn-sm" type="submit">Mark paid</button></div></form>
            @endcan @endif
            <div class="card"><div class="card-header"><h2 class="card-title">Controls</h2></div><div class="card-body small stack-sm">
                <div>Statutory tables used: {{ collect($slips->first()?->snapshot['tables'] ?? [])->keys()->map(fn ($k) => strtoupper($k))->implode(', ') ?: '—' }}.</div>
                <div>Submission is refused if inputs, pay items, leave or attendance changed after the last calculation.</div>
                <div>Approval: {{ collect(config('hr.payroll.approval_levels'))->map(fn ($l) => $l['label'] . (isset($l['min_amount']) ? ' (net ≥ ' . number_format($l['min_amount']) . ')' : ''))->implode(' → ') }}; the preparer cannot approve.</div>
                <div>On approval each payslip is sealed with a SHA-256 hash; any later change shows as tampered.</div>
            </div></div>
        </aside>
    </div>
@endsection
