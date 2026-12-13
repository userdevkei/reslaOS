@extends('layouts.app')
@section('title', 'Payroll setup')

@section('content')
    @use('App\Services\Payroll\StatutoryTables')
    <div class="page-header"><div><a href="{{ route('payroll.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to payroll</a><h1>Payroll setup</h1>
        <p>Statutory tables are effective-dated: add a new row when the law changes; earlier payslips keep the rates they were calculated with.</p></div></div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <div class="product-layout">
        <div class="stack">
            @foreach (StatutoryTables::CODES as $code => $label)
                <div class="card">
                    <div class="card-header"><h2 class="card-title">{{ $label }}</h2></div>
                    <div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
                        <thead><tr><th>From</th><th>Values</th><th>Source</th><th>By</th><th></th></tr></thead>
                        <tbody>@foreach ($tables[$code] ?? [] as $t)
                            <tr class="{{ ($current[$code] ?? null) === $t->id ? 'row-best' : '' }}">
                                <td class="strong">{{ $t->effective_from->format('d M Y') }}</td>
                                <td class="small mono wrap">@if ($code === 'paye'){!! nl2br(e(StatutoryTables::bandsText($t->data['bands']))) !!}<br>@endif
                                    {{ collect($t->data)->except('bands')->map(fn ($v, $k) => $k . '=' . (is_bool($v) ? ($v ? 'yes' : 'no') : (is_float($v) && $v < 1 && $v > 0 ? rtrim(rtrim(number_format($v * 100, 3), '0'), '.') . '%' : $v)))->implode(' · ') }}</td>
                                <td class="small wrap">{{ $t->source }}</td><td class="small">{{ $t->creator?->name ?? 'seed' }}</td>
                                <td>{!! ($current[$code] ?? null) === $t->id ? '<span class="badge badge-success">In force</span>' : ($t->effective_from->isFuture() ? '<span class="badge badge-info">Scheduled</span>' : '') !!}</td></tr>
                        @endforeach</tbody></table></div>
                    @php $latest = ($tables[$code] ?? collect())->first(); $d = $latest?->data ?? []; @endphp
                    <details><summary class="card-footer-bar"><span class="btn btn-ghost btn-sm"><x-icon name="plus"/> New {{ $label }} table</span></summary>
                        <form method="POST" action="{{ route('payroll.statutory.store') }}" class="card-body" novalidate>@csrf <input type="hidden" name="code" value="{{ $code }}">
                            <div class="form-grid">
                                @include('partials.forms.field', ['name' => 'effective_from', 'id' => "ef_{$code}", 'label' => 'Effective from', 'type' => 'date', 'required' => true, 'hint' => 'Usually the 1st of the month the change starts.'])
                                @include('partials.forms.field', ['name' => 'source', 'id' => "src_{$code}", 'label' => 'Legal source', 'required' => true, 'maxlength' => 255, 'placeholder' => 'e.g. Finance Act 2027, s.12; Gazette Notice No. …'])
                                @if ($code === 'paye')
                                    <div class="form-group span-2"><label class="label">Monthly bands (width @ rate %)</label><textarea name="data[bands]" class="input mono" rows="6">{{ StatutoryTables::bandsText($d['bands'] ?? []) }}</textarea><span class="hint">One band per line; last line "rest @ rate".</span></div>
                                    @foreach (['personal_relief' => 'Personal relief (KES/month)', 'insurance_relief_rate' => 'Insurance relief rate (0–1)', 'insurance_relief_cap' => 'Insurance relief cap (KES/month)', 'pension_cap' => 'Pension deduction cap incl. NSSF (KES/month)', 'mortgage_cap' => 'Mortgage interest cap (KES/month)', 'prmf_cap' => 'PRMF cap (KES/month)', 'disability_exemption' => 'Disability exemption (KES/month)'] as $k => $l)
                                        <div class="form-group"><label class="label">{{ $l }}</label><input type="number" step="any" name="data[{{ $k }}]" class="input" value="{{ $d[$k] ?? '' }}"></div>
                                    @endforeach
                                    <label class="check small"><input type="hidden" name="data[shif_deductible]" value="0"><input type="checkbox" name="data[shif_deductible]" value="1" @checked($d['shif_deductible'] ?? true)> SHIF deductible before tax</label>
                                    <label class="check small"><input type="hidden" name="data[ahl_deductible]" value="0"><input type="checkbox" name="data[ahl_deductible]" value="1" @checked($d['ahl_deductible'] ?? true)> Housing Levy deductible before tax</label>
                                @else
                                    @foreach ($d as $k => $v)
                                        <div class="form-group"><label class="label">{{ str_replace('_', ' ', $k) }}{{ str_contains($k, 'rate') ? ' (0–1)' : ' (KES)' }}</label><input type="number" step="any" name="data[{{ $k }}]" class="input" value="{{ $v }}"></div>
                                    @endforeach
                                @endif
                            </div>
                            <button class="btn btn-primary btn-sm mt-1" type="submit">Save table</button>
                        </form></details>
                </div>
            @endforeach

            <div class="card">
                <div class="card-header"><h2 class="card-title">Pay items</h2><span class="small muted">System items are calculated; others can be recurring per employee or one-off per run.</span></div>
                <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
                    <thead><tr><th>Code</th><th>Name</th><th>Kind</th><th>Tax treatment</th><th>In NSSF/SHIF/AHL base</th><th>Calc</th><th>Loan</th><th>Remit to</th><th>Status</th><th data-orderable="false"></th></tr></thead>
                    <tbody>@foreach ($items as $i)
                        <tr class="{{ $i->is_active ? '' : 'row-muted' }}"><td class="mono">{{ $i->code }}</td><td class="strong">{{ $i->name }} @if ($i->is_system)<span class="badge">System</span>@endif</td><td>{{ ucfirst($i->kind) }}</td>
                            <td class="small">{{ $i->treatmentLabel() }}{{ $i->kind === 'deduction' && ! $i->deduct_from_pay ? ' · relief only' : '' }}</td><td>{{ $i->kind === 'earning' ? ($i->statutory_base ? 'Yes' : 'No') : '—' }}</td>
                            <td>{{ $i->calc === 'percent' ? '% of basic' : 'Fixed' }}</td><td>{{ $i->is_loan ? 'Yes' : '' }}</td><td class="small">{{ $i->remit_to }}</td>
                            <td>{!! $i->is_active ? '<span class="badge badge-success">Active</span>' : '<span class="badge">Off</span>' !!}</td>
                            <td><details class="inline-pop inline-pop-wide"><summary class="btn btn-ghost btn-sm">Edit</summary>
                                <form method="POST" action="{{ route('payroll.items.update', $i) }}" class="inline-pop-body" novalidate>@csrf @method('PUT')@include('payroll.partials.item-form', ['i' => $i])</form></details></td></tr>
                    @endforeach</tbody></table></div>
                <details><summary class="card-footer-bar"><span class="btn btn-ghost btn-sm"><x-icon name="plus"/> New pay item</span></summary>
                    <form method="POST" action="{{ route('payroll.items.store') }}" class="card-body" novalidate>@csrf @include('payroll.partials.item-form', ['i' => new \App\Models\PayItem(['kind' => 'earning', 'taxable' => true, 'cash' => true, 'statutory_base' => true, 'deduct_from_pay' => true, 'calc' => 'fixed', 'is_active' => true, 'sort' => 100])])</form></details>
            </div>
        </div>

        <aside class="stack">
            <div class="card"><div class="card-header"><h2 class="card-title">Check the tables</h2></div>
                <form method="GET" class="card-body stack-sm">
                    <div class="inline-form"><input type="number" name="gross" value="{{ $gross }}" class="input" min="0" step="any" aria-label="Gross"><button class="btn btn-secondary btn-sm">Calculate</button></div>
                    <dl class="kv small">
                        <dt>NSSF (employee)</dt><dd>{{ number_format($check['nssf']['ee_t1'] + $check['nssf']['ee_t2'], 2) }}</dd><dt>SHIF</dt><dd>{{ number_format($check['shif'], 2) }}</dd>
                        <dt>Housing Levy</dt><dd>{{ number_format($check['ahl_ee'], 2) }}</dd><dt>Taxable pay</dt><dd>{{ number_format($check['taxable_pay'], 2) }}</dd>
                        <dt>Tax on bands</dt><dd>{{ number_format($check['tax_before_relief'], 2) }}</dd><dt>Relief</dt><dd>−{{ number_format($check['personal_relief'], 2) }}</dd>
                        <dt>PAYE</dt><dd class="strong">{{ number_format($check['paye'], 2) }}</dd><dt>Net pay</dt><dd class="strong">{{ number_format($check['net_pay'], 2) }}</dd>
                        <dt>Employer cost</dt><dd>{{ number_format($check['employer_cost'], 2) }}</dd>
                    </dl>
                    <div class="small muted">Basic salary only, resident, current month's tables. Compare with KRA's PAYE calculator after any table change.</div>
                </form></div>
            <form method="POST" action="{{ route('payroll.settings.save') }}" class="card" novalidate>@csrf
                <div class="card-header"><h2 class="card-title">Employer</h2></div>
                <div class="card-body stack-sm">
                    <div class="small">KRA PIN: <span class="mono">{{ setting('organization.kra_pin') ?: 'set under Organisation' }}</span></div>
                    @include('partials.forms.field', ['name' => 'employer_nssf_no', 'label' => 'NSSF employer number', 'value' => $settings['employer_nssf_no']])
                    @include('partials.forms.field', ['name' => 'employer_shif_no', 'label' => 'SHA employer number', 'value' => $settings['employer_shif_no']])
                    @include('partials.forms.field', ['name' => 'employer_nita_no', 'label' => 'NITA registration', 'value' => $settings['employer_nita_no']])
                    @include('partials.forms.field', ['name' => 'pay_day', 'label' => 'Usual pay day', 'type' => 'number', 'value' => $settings['pay_day']])
                    @include('partials.forms.field', ['name' => 'payslip_note', 'label' => 'Payslip footer note', 'type' => 'textarea', 'value' => $settings['payslip_note'], 'maxlength' => 500])
                    @include('partials.forms.switch', ['name' => 'email_payslips', 'label' => 'Email payslips when a run is paid', 'checked' => $settings['email_payslips'], 'hint' => 'PDF protected with the employee\'s KRA PIN.'])
                </div>
                <div class="card-footer-bar"><button class="btn btn-primary btn-sm" type="submit">Save</button></div></form>
        </aside>
    </div>
@endsection
