@extends('layouts.app')
@section('title', $deal->number)

@section('content')
    @php $stages = config('crm.vehicles.stages'); $open = ! in_array($deal->stage, ['handed_over', 'lost'], true); $canManage = auth()->user()->can('vehicles.manage') && $open;
         $order = \App\Services\Crm\VehicleSalesService::ORDER; $pos = array_search($deal->stage, $order, true); @endphp
    <div class="page-header">
        <div>
            <a href="{{ route('vehicles.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to vehicle sales</a>
            <h1><span class="mono">{{ $deal->number }}</span> {!! $deal->stageBadge() !!}</h1>
            <p>{{ $deal->quantity }} × {{ $deal->modelLabel() }}{{ $deal->configuration ? ' · ' . $deal->configuration : '' }} · {{ $deal->customer?->name ?? $deal->lead?->name ?? 'Customer not linked' }}</p>
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <ol class="milestones">
        @foreach ($order as $i => $k)
            <li class="{{ $pos !== false && $i < $pos ? 'done' : '' }} {{ $k === $deal->stage ? 'current' : '' }}">{{ $stages[$k][0] }}</li>
        @endforeach
    </ol>

    <div class="product-layout">
        <div class="stack">
            @if ($canManage)
                <form method="POST" action="{{ route('vehicles.advance', $deal) }}" class="card" data-loading novalidate>
                    @csrf
                    <div class="card-header"><h2 class="card-title">Next milestone</h2></div>
                    <div class="card-body"><div class="form-grid">
                        @include('partials.forms.select', ['name' => 'stage', 'label' => 'Move to', 'options' => collect($stages)->map(fn ($s) => $s[0])->except([$deal->stage])->all(),
                            'value' => $order[$pos === false ? 0 : min($pos + 1, count($order) - 1)], 'required' => true])
                        @include('partials.forms.field', ['name' => 'quoted_price', 'label' => 'Quoted price / unit (KES incl. VAT)', 'type' => 'number', 'step' => '1', 'value' => $deal->quoted_price, 'showIf' => 'stage:quoted'])
                        @include('partials.forms.field', ['name' => 'allocation_ref', 'label' => 'Allocation / indent ref.', 'value' => $deal->allocation_ref, 'maxlength' => 60, 'showIf' => 'stage:allocation_requested|allocated'])
                        @include('partials.forms.field', ['name' => 'chassis_no', 'label' => 'Chassis no.', 'value' => $deal->chassis_no, 'maxlength' => 30, 'showIf' => 'stage:allocated|finance_approved|invoiced|handed_over'])
                        @include('partials.forms.field', ['name' => 'engine_no', 'label' => 'Engine no.', 'value' => $deal->engine_no, 'maxlength' => 30, 'showIf' => 'stage:allocated|finance_approved|invoiced|handed_over'])
                        @include('partials.forms.field', ['name' => 'financier', 'label' => 'Financier', 'value' => $deal->financier, 'maxlength' => 120, 'showIf' => 'stage:finance_approved'])
                        @include('partials.forms.field', ['name' => 'final_price', 'label' => 'Final price / unit (KES incl. VAT)', 'type' => 'number', 'step' => '1', 'value' => $deal->final_price, 'showIf' => 'stage:invoiced|handed_over'])
                        @include('partials.forms.field', ['name' => 'registration', 'label' => 'Registration', 'value' => $deal->registration, 'maxlength' => 15, 'showIf' => 'stage:handed_over'])
                        @include('partials.forms.field', ['name' => 'expected_handover', 'label' => 'Expected handover', 'type' => 'date', 'value' => $deal->expected_handover?->toDateString(), 'showIf' => 'stage:allocated|finance_approved|invoiced'])
                        @include('partials.forms.field', ['name' => 'note', 'label' => 'Note (required when lost)', 'maxlength' => 500, 'full' => true])
                        @unless ($deal->invoice_id)
                            <div class="span-2 line-hints" data-show-if="stage:invoiced|handed_over" style="margin:0">
                                Saving <strong>Invoiced</strong> raises the tax invoice: {{ $deal->quantity }} × final price (incl. VAT) for {{ $deal->customer?->name ?? 'the linked customer' }},
                                with model, chassis and engine numbers. It goes to KRA eTIMS and is emailed to the customer.
                            </div>
                        @endunless
                    </div></div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="check"/> Save milestone</button></div>
                </form>
            @endif

            @if (! $canManage)
                {{-- Closed (handed over / lost) or no permission: plain read-only details instead of a greyed-out form. --}}
                @php $fin = config('crm.vehicles.finance_types'); $dash = '<span class="muted">—</span>'; @endphp
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Deal</h2>
                        <span class="muted small"><x-icon name="lock"/> {{ $open ? 'Read-only — you need vehicles.manage to edit' : 'Read-only — the deal is ' . strtolower($stages[$deal->stage][0] ?? $deal->stage) }}</span></div>
                    <div class="card-body"><dl class="detail-grid">
                        <div><dt>Customer</dt><dd>@if ($deal->customer)<a href="{{ route('customers.show', $deal->customer) }}">{{ $deal->customer->name }}</a> <span class="muted small">{{ $deal->customer->code }}</span>@elseif ($deal->lead){{ $deal->lead->name }} <span class="muted small">(lead)</span>@else{!! $dash !!}@endif</dd></div>
                        <div><dt>Model</dt><dd>{{ $deal->modelLabel() ?: '—' }}</dd></div>
                        <div><dt>Configuration</dt><dd>{!! $deal->configuration ? e($deal->configuration) : $dash !!}</dd></div>
                        <div><dt>Units</dt><dd>{{ $deal->quantity }}</dd></div>
                        <div><dt>Finance</dt><dd>{{ $fin[$deal->finance_type] ?? ($deal->finance_type ?: '—') }}</dd></div>
                        <div><dt>Financier</dt><dd>{!! $deal->financier ? e($deal->financier) : $dash !!}</dd></div>
                        <div><dt>Agent</dt><dd>{!! $deal->agent ? e($deal->agent->name) : $dash !!}</dd></div>
                        <div><dt>Branch</dt><dd>{!! $deal->branch ? e($deal->branch->name) : $dash !!}</dd></div>
                        <div><dt>Budget</dt><dd>{!! $deal->budget !== null ? 'KES ' . number_format((float) $deal->budget, 2) : $dash !!}</dd></div>
                        <div><dt>Trade-in</dt><dd>{!! $deal->trade_in ? e($deal->trade_in) : $dash !!}</dd></div>
                        <div class="span-all"><dt>Notes</dt><dd>{!! $deal->notes ? nl2br(e($deal->notes)) : $dash !!}</dd></div>
                    </dl></div>
                </div>
            @else
            <form method="POST" action="{{ route('vehicles.update', $deal) }}" class="card" data-loading novalidate>
                @csrf @method('PUT')
                <div class="card-header"><h2 class="card-title">Deal</h2></div>
                <div class="card-body"><div class="form-grid">
                    <div class="form-group"><label class="label" for="vd_customer">Customer</label>
                        <select id="vd_customer" name="customer_id" data-remote="{{ route('customers.search') }}" data-placeholder="Search customers…" @disabled(! $canManage)>
                            @if ($deal->customer)<option value="{{ $deal->customer_id }}" selected>{{ $deal->customer->name }}</option>@else<option value="">Search customers…</option>@endif</select>
                        @if (! $deal->customer && $deal->lead)<span class="hint">Convert the lead to a customer from the lead page.</span>@endif</div>
                    @include('partials.forms.select', ['name' => 'vehicle_model_id', 'label' => 'Model', 'options' => $models, 'value' => $deal->vehicle_model_id, 'empty' => 'Choose…', 'disabled' => ! $canManage])
                    @include('partials.forms.field', ['name' => 'configuration', 'label' => 'Configuration', 'value' => $deal->configuration, 'maxlength' => 255, 'disabled' => ! $canManage])
                    @include('partials.forms.field', ['name' => 'quantity', 'label' => 'Units', 'type' => 'number', 'step' => 1, 'value' => $deal->quantity, 'disabled' => ! $canManage])
                    @include('partials.forms.select', ['name' => 'finance_type', 'label' => 'Finance', 'options' => config('crm.vehicles.finance_types'), 'value' => $deal->finance_type, 'required' => true, 'disabled' => ! $canManage])
                    @include('partials.forms.field', ['name' => 'financier', 'label' => 'Financier', 'value' => $deal->financier, 'maxlength' => 120, 'disabled' => ! $canManage])
                    @include('partials.forms.select', ['name' => 'agent_id', 'label' => 'Agent', 'options' => $agentList, 'value' => $deal->agent_id, 'empty' => 'None', 'disabled' => ! $canManage])
                    @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'Branch', 'options' => $branches, 'value' => $deal->branch_id, 'empty' => 'Not set', 'disabled' => ! $canManage])
                    @include('partials.forms.field', ['name' => 'budget', 'label' => 'Budget (KES)', 'type' => 'number', 'step' => '1', 'value' => $deal->budget, 'disabled' => ! $canManage])
                    @include('partials.forms.field', ['name' => 'trade_in', 'label' => 'Trade-in', 'value' => $deal->trade_in, 'maxlength' => 255, 'disabled' => ! $canManage])
                    @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'value' => $deal->notes, 'maxlength' => 2000, 'disabled' => ! $canManage, 'full' => true])
                </div></div>
                <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Save</button></div>
            </form>
            @endif
        </div>

        <aside class="stack">
            <div class="card"><div class="card-body"><dl class="kv">
                <dt>Agent</dt><dd>{{ $deal->agent?->name ?? '—' }}@if ($deal->agent)<div class="muted small">{{ $deal->agent->commissionLabel() }}</div>@endif</dd>
                <dt>Quoted</dt><dd>{{ $deal->quoted_price ? 'KES ' . number_format((float) $deal->quoted_price, 0) : '—' }}</dd>
                <dt>Final</dt><dd>{{ $deal->final_price ? 'KES ' . number_format((float) $deal->final_price, 0) : '—' }}</dd>
                <dt>Allocation</dt><dd class="mono">{{ $deal->allocation_ref ?? '—' }}</dd>
                <dt>Chassis</dt><dd class="mono">{{ $deal->chassis_no ?? '—' }}</dd>
                <dt>Invoice</dt><dd>@if ($deal->invoice)<a href="{{ route('invoices.show', $deal->invoice) }}" class="mono">{{ $deal->invoice->number }}</a> {!! $deal->invoice->statusBadge() !!}
                        <div class="small muted">KES {{ number_format((float) $deal->invoice->total, 2) }} · balance {{ number_format((float) $deal->invoice->balance, 2) }}</div>
                    @elseif (in_array($deal->stage, ['invoiced', 'handed_over'], true) && auth()->user()->can('invoices.issue'))
                        <form method="POST" action="{{ route('vehicles.invoice', $deal) }}" data-confirm="Raise the tax invoice for {{ $deal->number }}: {{ $deal->quantity }} × KES {{ number_format((float) $deal->final_price, 2) }} incl. VAT? It is sent to KRA eTIMS and emailed to the customer." data-confirm-button="Raise invoice" data-confirm-tone="primary">@csrf
                            <button class="btn btn-primary btn-sm" type="submit"><x-icon name="file-text"/> Raise invoice</button></form>
                    @else<span class="muted">Raised at “Invoiced”</span>@endif</dd>
                @if ($deal->registration)<dt>Reg.</dt><dd class="mono">{{ $deal->registration }}</dd>@endif
                @if ($deal->lead)<dt>Lead</dt><dd><a href="{{ route('leads.show', $deal->lead) }}">{{ $deal->lead->number }}</a></dd>@endif
                @if ($deal->commission)<dt>Commission</dt><dd>KES {{ number_format((float) $deal->commission->amount, 2) }} {!! $deal->commission->statusBadge() !!}</dd>@endif
                @if ($deal->lost_reason)<dt>Lost</dt><dd>{{ $deal->lost_reason }}</dd>@endif
            </dl></div></div>
            <div class="card"><div class="card-header"><h2 class="card-title">History</h2></div><div class="card-body">
                @foreach ($deal->events as $e)
                    <div class="timeline-item"><div class="timeline-icon"><x-icon name="car"/></div><div>
                        <span class="strong">{{ $stages[$e->stage][0] ?? $e->stage }}</span>@if ($e->note) — {{ $e->note }}@endif
                        <div class="muted small">{{ $e->user?->name }} · {{ local_datetime($e->created_at) }}</div></div></div>
                @endforeach
            </div></div>
        </aside>
    </div>
@endsection
