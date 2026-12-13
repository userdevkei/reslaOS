@extends('layouts.app')
@section('title', $inv->number)
@section('content')
    <div class="page-header">
        <div><a href="{{ route('invoices.index') }}" class="back-link"><x-icon name="arrow-left"/> Invoices</a>
            <h1>{{ $inv->isCredit() ? 'Credit note' : 'Invoice' }} <span class="mono">{{ $inv->number }}</span> {!! $inv->statusBadge() !!} {!! $inv->etimsBadge() !!}</h1>
            <p><a href="{{ route('customers.show', $inv->customer) }}">{{ $inv->customer_name }}</a> · {{ $inv->invoice_date->format('d M Y') }}@if (! $inv->isCredit() && $inv->due_date) · due {{ $inv->due_date->format('d M Y') }}@endif
                @if ($inv->order) · order <a href="{{ route('orders.show', $inv->order) }}">{{ $inv->order->number }}</a>@endif
                @if ($inv->serviceJob) · job <a href="{{ route('workshop.jobs.show', $inv->serviceJob) }}">{{ $inv->serviceJob->number }}</a>@endif
                @if ($inv->delivery) · {{ $inv->delivery->number }}@endif
                @if ($inv->original) · credits <a href="{{ route('invoices.show', $inv->original) }}">{{ $inv->original->number }}</a>@endif
                @if ($inv->vehicle_deal_id && $inv->vehicleDeal) · vehicle sale <a href="{{ route('vehicles.show', $inv->vehicleDeal) }}">{{ $inv->vehicleDeal->number }}</a>@endif</p></div>
        <div class="header-actions">
            <a href="{{ route('invoices.pdf', $inv) }}" target="_blank" class="btn btn-secondary btn-sm"><x-icon name="file-text"/> PDF</a>
            @if ($inv->isIssued())<form method="POST" action="{{ route('invoices.email', $inv) }}">@csrf<button class="btn btn-secondary btn-sm"><x-icon name="send"/> Email</button></form>@endif
            @if (! $inv->isCredit() && $inv->isIssued())
                @can('invoices.credit_note')<a href="{{ route('invoices.credit.create', $inv) }}" class="btn btn-secondary btn-sm">Credit note</a>@endcan
                @if ((float) $inv->balance > 0)@can('payments.receive')<a href="{{ route('payments.create', ['customer' => $inv->customer_id]) }}" class="btn btn-primary btn-sm">Receive payment</a>@endcan @endif
            @endif
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <div class="product-layout">
        <div class="stack">
            <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
                <thead><tr><th>#</th><th>Description</th><th class="text-end">Qty</th><th class="text-end">Unit price</th><th class="text-end">VAT</th><th class="text-end">Amount</th></tr></thead>
                <tbody>@foreach ($inv->lines as $l)<tr><td>{{ $l->line_no }}</td><td class="wrap">{{ $l->description }}</td><td class="text-end">{{ rtrim(rtrim(number_format((float) $l->quantity, 4), '0'), '.') }} {{ $l->unit }}</td>
                    <td class="text-end">{{ number_format((float) $l->unit_price, 2) }}</td><td class="text-end">{{ (float) $l->tax_rate }}% <span class="muted small">{{ $l->etims_tax_code }}</span></td><td class="text-end">{{ number_format((float) $l->line_total, 2) }}</td></tr>@endforeach
                <tr class="strong"><td colspan="5" class="text-end">Taxable / VAT / Total</td><td class="text-end">{{ number_format((float) $inv->subtotal, 2) }} / {{ number_format((float) $inv->tax_total, 2) }} / {{ number_format((float) $inv->total, 2) }}</td></tr></tbody>
            </table></div></div>

            <div class="card"><div class="card-header"><h2 class="card-title">{{ $inv->isCredit() ? 'Applied to' : 'Payments & credits' }}</h2></div>
                <div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
                    <thead><tr><th>Date</th><th>{{ $inv->isCredit() ? 'Invoice' : 'Source' }}</th><th class="text-end">Amount</th><th>By</th><th></th></tr></thead>
                    <tbody>@forelse ($allocs as $a)
                        <tr class="{{ $a->status === 'reversed' ? 'row-muted' : '' }}"><td>{{ local_datetime($a->created_at) }}</td>
                            <td>@if ($inv->isCredit())<a href="{{ route('invoices.show', $a->invoice) }}">{{ $a->invoice->number }}</a>@elseif ($a->payment)<a href="{{ route('payments.show', $a->payment) }}">{{ $a->payment->number }}</a> <span class="small muted">{{ $a->payment->methodLabel() }} {{ $a->payment->reference }}</span>@else<a href="{{ route('invoices.show', $a->creditNote) }}">{{ $a->creditNote->number }}</a>@endif</td>
                            <td class="text-end">{{ number_format((float) $a->amount, 2) }}{{ $a->status === 'reversed' ? ' (reversed)' : '' }}</td><td class="small">{{ $a->creator?->name ?? 'System' }}</td>
                            <td class="text-end">@if ($a->status === 'active')@can('payments.reverse')<form method="POST" action="{{ route('payments.unallocate', $a) }}" data-confirm="Remove this allocation? The money goes back on account.">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Unallocate</button></form>@endcan @endif</td></tr>
                    @empty<tr><td colspan="5" class="muted small">Nothing yet.</td></tr>@endforelse</tbody></table></div>
                @if ($inv->isCredit() && (float) $inv->balance > 0 && $inv->isIssued() && $openInvoices->isNotEmpty())@can('payments.receive')
                    <form method="POST" action="{{ route('invoices.apply-credit', $inv) }}" class="card-footer-bar inline-form">@csrf
                        <span class="small strong">Apply remaining KES {{ number_format((float) $inv->balance, 2) }} to</span>
                        <select name="invoice_id" aria-label="Invoice">@foreach ($openInvoices as $o)<option value="{{ $o->id }}">{{ $o->number }} — balance {{ number_format((float) $o->balance, 2) }}</option>@endforeach</select>
                        <input type="number" step="any" min="0" name="amount" class="input" value="{{ (float) $inv->balance }}" aria-label="Amount" style="max-width:140px">
                        <button class="btn btn-primary btn-sm">Apply</button></form>
                @endcan @endif
            </div>

            @if ($inv->isCredit() && $returnable->isNotEmpty())
                @php $open = $returnable->filter(fn ($r) => $r['left'] > 0); $canReturn = in_array($inv->status, ['issued', 'paid'], true) && auth()->user()->can('stock.receive'); @endphp
                <form method="POST" action="{{ route('invoices.return-goods', $inv) }}" class="card" novalidate
                      data-confirm="Put these goods back into stock? This posts to the stock ledger and cannot be edited." data-confirm-button="Return to stock" data-confirm-tone="primary">@csrf
                    <div class="card-header"><h2 class="card-title"><x-icon name="box"/> Goods back to stock</h2>
                        @if ($inv->return_state)<span class="muted small">Condition: {{ \App\Services\Finance\CreditReturnService::STATES[$inv->return_state] ?? $inv->return_state }}</span>@endif</div>
                    @error('return')<div class="alert alert-error" style="margin:1rem 1.25rem 0"><x-icon name="alert"/><span>{{ $message }}</span></div>@enderror
                    <div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
                        <thead><tr><th>#</th><th>Product</th><th class="text-end">Credited</th><th class="text-end">Returned</th><th class="text-end">Can still return</th>@if ($canReturn && $open->isNotEmpty())<th>Return now</th>@endif</tr></thead>
                        <tbody>@foreach ($returnable as $r)
                            <tr><td>{{ $r['line']->line_no }}</td><td class="wrap">{{ $r['line']->description }}
                                    @if ($r['moves']->isEmpty())<div class="small text-danger">Not issued from stock on {{ $inv->original?->delivery?->number ?? 'the original delivery' }} — use a stock receipt.</div>
                                    @else<div class="small muted">From {{ $r['moves']->map(fn ($m) => $m->warehouse?->code ?? '')->unique()->filter()->implode(', ') }} at {{ number_format((float) $r['moves']->first()->unit_cost, 2) }}</div>@endif</td>
                                <td class="text-end">{{ \App\Services\Stock\Qty::show($r['credited']) }}</td>
                                <td class="text-end {{ $r['returned'] > 0 ? 'text-success strong' : '' }}">{{ \App\Services\Stock\Qty::show($r['returned']) }}</td>
                                <td class="text-end">{{ \App\Services\Stock\Qty::show($r['left']) }}</td>
                                @if ($canReturn && $open->isNotEmpty())<td>@if ($r['left'] > 0 && $r['moves']->isNotEmpty())
                                    <input type="number" step="any" min="0" max="{{ $r['left'] }}" name="return[{{ $r['line']->id }}]" value="{{ old('return.' . $r['line']->id) }}" placeholder="0" class="input input-sm" style="max-width:110px" aria-label="Quantity back to stock">
                                    @error('return.' . $r['line']->id)<span class="error">{{ $message }}</span>@enderror
                                @endif</td>@endif</tr>
                        @endforeach</tbody></table></div>
                    @if ($canReturn && $open->isNotEmpty())
                        <div class="card-footer-bar doc-actions">
                            <div style="min-width:260px">@include('partials.forms.select', ['name' => 'return_state', 'label' => 'Condition', 'options' => \App\Services\Finance\CreditReturnService::STATES, 'value' => old('return_state', $inv->return_state ?? 'available')])</div>
                            <div class="doc-actions-buttons"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="box"/> Return to stock</button></div>
                        </div>
                    @elseif (! in_array($inv->status, ['issued', 'paid'], true))
                        <div class="card-body small muted">Planned quantities go back to stock automatically when this credit note is approved.</div>
                    @endif
                </form>
            @endif

            @if ($inv->creditNotes->isNotEmpty())
                <div class="card"><div class="card-header"><h2 class="card-title">Credit notes</h2></div><div class="card-body small">
                    @foreach ($inv->creditNotes as $c)<div><a href="{{ route('invoices.show', $c) }}">{{ $c->number }}</a> · KES {{ number_format((float) $c->total, 2) }} · {!! $c->statusBadge() !!} · {{ $c->reason }}</div>@endforeach</div></div>
            @endif
        </div>

        <aside class="stack">
            <div class="card"><div class="card-header"><h2 class="card-title">{{ $inv->isCredit() ? 'Credit' : 'Balance' }}</h2></div><div class="card-body"><dl class="kv">
                <dt>Total</dt><dd>{{ number_format((float) $inv->total, 2) }}</dd><dt>{{ $inv->isCredit() ? 'Used' : 'Paid / credited' }}</dt><dd>{{ number_format((float) $inv->allocated, 2) }}</dd>
                <dt class="strong">{{ $inv->isCredit() ? 'Unused' : 'Balance' }}</dt><dd class="counter-grand">{{ number_format((float) $inv->balance, 2) }}</dd>
                @if ($inv->daysOverdue())<dt>Overdue</dt><dd class="text-danger">{{ $inv->daysOverdue() }} days</dd>@endif
            </dl></div></div>
            @if ($inv->isCredit() && in_array($inv->status, ['draft', 'pending', 'issued', 'paid'], true))@include('workflow.panel', ['subject' => $inv, 'workflow' => 'credit_note'])@endif

            <div class="card"><div class="card-header"><h2 class="card-title">KRA eTIMS</h2>{!! $inv->etimsBadge() !!}</div><div class="card-body stack-sm small">
                @if ($inv->etims_status === 'transmitted')
                    <div>CU invoice no. <span class="mono strong">{{ $inv->etims_invoice_no }}</span></div>
                    @if ($inv->etims_cu_serial)<div>CU serial {{ $inv->etims_cu_serial }}</div>@endif
                    @if ($inv->etims_qr)<div><a href="{{ $inv->etims_qr }}" target="_blank" rel="noopener">Verify on KRA</a></div>@endif
                    <div class="muted">Signed {{ local_datetime($inv->etims_sent_at) }}</div>
                @elseif ($inv->isIssued())
                    @php
                        $etimsDriver = app(\App\Services\Finance\EtimsService::class)->activeDriverName();
                        $etimsLabel  = ['manual' => 'Manual (eTIMS portal)', 'simulator' => 'Simulator (test only)', 'oscu' => 'KRA OSCU (' . app(\App\Integrations\IntegrationManager::class)->get('etims')->environment . ')'][$etimsDriver] ?? $etimsDriver;
                    @endphp
                    @if ($inv->etims_error)<div class="text-danger">{{ $inv->etims_error }}</div>@endif
                    <div class="muted">Mode: {{ $etimsLabel }}.@can('integrations.view') <a href="{{ route('integrations.edit', 'etims') }}">Change</a>@endcan</div>
                    @can('invoices.etims')
                        @if ($etimsDriver !== 'manual')
                            <form method="POST" action="{{ route('invoices.etims.retry', $inv) }}" data-loading>@csrf
                                <button class="btn btn-primary btn-sm btn-block" data-loading-text="Sending to KRA…"><x-icon name="send"/> Send to KRA now</button></form>
                        @endif
                        <details @if ($etimsDriver === 'manual') open @endif><summary class="small">Signed on the eTIMS portal? Enter the CU number</summary>
                            <form method="POST" action="{{ route('invoices.etims', $inv) }}" class="stack-sm mt-1">@csrf
                                <input type="text" name="etims_invoice_no" class="input" placeholder="CU invoice number" required maxlength="60" aria-label="CU invoice number">
                                <input type="text" name="etims_cu_serial" class="input" placeholder="CU serial (optional)" maxlength="60" aria-label="CU serial">
                                <input type="url" name="etims_qr" class="input" placeholder="KRA verification link (optional)" maxlength="500" aria-label="QR link">
                                <button class="btn btn-secondary btn-sm">Record</button></form></details>
                    @endcan
                @endif
                @if ($inv->submissions->isNotEmpty())<details><summary class="small">Attempts ({{ $inv->submissions->count() }})</summary>
                    @foreach ($inv->submissions as $s)<div class="small muted">{{ local_datetime($s->created_at) }} · {{ $s->driver }} · {{ $s->status }}{{ $s->error ? ' — ' . $s->error : '' }}</div>@endforeach</details>@endif
            </div></div>

            @if (! $inv->isCredit() && $inv->isIssued() && $inv->etims_status !== 'transmitted' && (float) $inv->allocated == 0)@can('invoices.cancel')
                <details class="card"><summary class="card-header"><h2 class="card-title">Cancel invoice</h2></summary>
                    <form method="POST" action="{{ route('invoices.cancel', $inv) }}" class="card-body stack-sm">@csrf
                        <div class="small muted">Only before KRA has signed it, nothing is paid and within {{ config('finance.invoicing.cancel_window_hours') }} h. Otherwise raise a credit note.</div>
                        <input type="text" name="reason" class="input" placeholder="Reason" required maxlength="255" aria-label="Reason"><button class="btn btn-danger btn-sm">Cancel invoice</button></form></details>
            @endcan @endif
        </aside>
    </div>
@endsection
