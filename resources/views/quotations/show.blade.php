@extends('layouts.app')
@section('title', $quote->reference())
@use('App\Services\Stock\Qty')

@php
    $oldLines = old('lines');
    if (is_array($oldLines)) {
        $labels = \App\Models\Product::whereIn('id', array_filter(array_column($oldLines, 'product_id')))->get()->mapWithKeys(fn ($p) => [$p->id => $p->sku . ' — ' . $p->name]);
        $editLines = array_map(fn ($l) => $l + ['product_label' => $labels[$l['product_id'] ?? ''] ?? null], array_values($oldLines));
    } else {
        $editLines = $quote->lines->all();
    }
    $openLines = $quote->lines->filter(fn ($l) => $l->isOpen());
@endphp

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('quotations.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to quotations</a>
            <h1><span class="mono">{{ $quote->reference() }}</span> {!! $quote->statusBadge() !!}</h1>
            <p><a href="{{ route('customers.show', $quote->customer) }}">{{ $quote->customer->name }}</a> · {{ $quote->customer->code }}
                @if ($quote->vehicle) · {{ $quote->vehicle->label() }}@endif · valid until {{ $quote->valid_until->format('d M Y') }}</p>
        </div>
        <div class="header-actions">
            <a href="{{ route('quotations.print', $quote) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm"><x-icon name="file-text"/> PDF</a>
            @if ($canRevise)
                <details class="inline-pop">
                    <summary class="btn btn-secondary btn-sm"><x-icon name="repeat"/> Revise</summary>
                    <form method="POST" action="{{ route('quotations.revise', $quote) }}" class="inline-pop-body stack-sm">
                        @csrf
                        <span class="small muted">Creates version {{ $quote->version + 1 }} as a draft. This version is kept unchanged.</span>
                        <input type="text" name="note" class="input" maxlength="255" placeholder="Why (e.g. customer asked for better price)" aria-label="Reason">
                        <button type="submit" class="btn btn-primary btn-sm">Create new version</button>
                    </form>
                </details>
            @endif
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>
    @endif
    @if ($quote->status === 'superseded' && ($newer = $versions->firstWhere('version', '>', $quote->version)))
        <div class="notice"><x-icon name="repeat"/><span>Revised — the current version is <a href="{{ route('quotations.show', $versions->first()) }}">{{ $versions->first()->number }} v{{ $versions->first()->version }}</a>.</span></div>
    @endif
    @if ($quote->status === 'draft' && $approvalReason && $quote->lines->isNotEmpty())
        <div class="notice notice-warning"><x-icon name="alert"/><span>{{ $approvalReason }} Saving and submitting sends it for price approval before it can be sent.</span></div>
    @endif

    <div class="product-layout">
        <div class="stack">
            @if ($canEdit)
                <form method="POST" action="{{ route('quotations.update', $quote) }}" class="stack" data-loading data-quote-form novalidate autocomplete="off">
                    @csrf @method('PUT')
                    <div class="card">
                        <div class="card-header"><h2 class="card-title">Quotation details</h2></div>
                        <div class="card-body">@include('quotations.partials.header-fields')</div>
                    </div>

                    <div class="card" data-repeater data-repeater-next="{{ count($editLines) }}">
                        <div class="card-header">
                            <h2 class="card-title">Lines</h2>
                            <button type="button" class="btn btn-secondary btn-sm" data-repeater-add><x-icon name="plus"/> Add line</button>
                        </div>
                        <div class="card-body">
                            <div class="repeater-head line-row q-line" data-repeater-head @if (! $editLines) hidden @endif>
                                <span>Product</span><span>Qty</span><span>Unit price</span><span>Disc. %</span><span>Lead time</span><span title="Offer this line as an alternative to another line no.">Alt. of #</span><span class="text-end">Total</span><span></span>
                            </div>
                            <div class="repeater-list" data-repeater-list>
                                @foreach ($editLines as $i => $l)
                                    @include('quotations.partials.line-row', ['i' => $i, 'l' => $l])
                                @endforeach
                            </div>
                            <p class="muted small mb-0" data-repeater-empty @if ($editLines) hidden @endif>No lines yet — click <strong>Add line</strong>.</p>
                            <template data-repeater-template>@include('quotations.partials.line-row', ['i' => '__i__', 'l' => []])</template>
                            <ul class="line-hints">
                                <li>Leave the price blank to use the customer's price; type a price or a discount to override it.</li>
                                <li><strong>Alt. of #</strong> offers a line as an alternative (e.g. aftermarket) to another line — the customer takes one or the other. Alternatives are left out of the subtotal.</li>
                            </ul>
                        </div>
                        <div class="card-footer-bar doc-actions">
                            <div class="q-subtotal">Subtotal (excl. VAT) <span class="mono strong" data-q-subtotal>—</span> <span class="muted small" data-q-count></span></div>
                            <div class="doc-actions-buttons">
                                <button type="submit" class="btn btn-secondary btn-sm" data-loading-text="Saving…"><x-icon name="check"/> Save draft</button>
                                <button type="submit" name="then" value="finalise" class="btn btn-primary btn-sm"><x-icon name="send"/> {{ $approvalReason ? 'Save and submit for approval' : 'Save and finalise' }}</button>
                            </div>
                        </div>
                    </div>
                </form>
            @endif

            @if (! $canEdit || $quote->lines->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">{{ $canEdit ? 'Saved lines' : 'Lines' }}</h2>
                        @if ($quote->snapshot_sha256)<span class="muted small" title="SHA-256 of the version sent: {{ $quote->snapshot_sha256 }}"><x-icon name="lock"/> Frozen as sent {{ local_datetime($quote->sent_at) }}</span>@endif
                    </div>
                    <div class="dt-wrap">
                        <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-order='[]'>
                            <thead><tr>
                                <th>Line</th><th>Product</th><th data-class="text-end">Qty</th><th data-class="text-end">Unit</th><th data-class="text-end">Disc.</th><th data-class="text-end">Net</th>
                                @if ($showCost)<th data-class="text-end">Margin</th>@endif
                                <th data-class="text-end">Total</th><th>Lead time</th><th>Status</th>
                            </tr></thead>
                            <tbody>
                            @foreach ($quote->lines as $l)
                                <tr class="{{ in_array($l->status, ['rejected', 'expired'], true) ? 'row-muted' : '' }}">
                                    <td>{{ $l->line_no }}</td>
                                    <td>
                                        <a href="{{ route('products.show', $l->product_id) }}" class="sku-link">{{ $l->product?->sku }}</a>
                                        @if ($l->alternative_of_id)<span class="badge badge-info">Alt. to #{{ $quote->lines->firstWhere('id', $l->alternative_of_id)?->line_no }}</span>@endif
                                        @if ($l->below_floor)<span class="badge badge-danger" title="Floor {{ number_format((float) $l->floor_price, 2) }}">Below floor</span>@endif
                                        <div class="muted small">{{ $l->product?->name }}@if ($l->description) · {{ $l->description }}@endif</div>
                                    </td>
                                    <td>{{ Qty::show($l->quantity) }} <span class="muted small">{{ $l->product?->baseUnit?->code }}</span></td>
                                    <td>{{ number_format((float) $l->unit_price, 2) }}@if ((float) $l->reference_price && abs((float) $l->unit_price - (float) $l->reference_price) > 0.004)<div class="muted small">ref {{ number_format((float) $l->reference_price, 2) }}</div>@endif</td>
                                    <td>{{ (float) $l->discount_percent ? Qty::show($l->discount_percent) . '%' : '—' }}</td>
                                    <td>{{ number_format((float) $l->net_price, 2) }}</td>
                                    @if ($showCost)
                                        @php $cost = app(\App\Services\Pricing\PricingService::class)->cost($l->product); @endphp
                                        <td>{!! $cost && (float) $l->net_price > 0 ? '<span class="' . ((float) $l->net_price < $cost ? 'text-danger strong' : '') . '">' . round(((float) $l->net_price - $cost) / (float) $l->net_price * 100, 1) . '%</span>' : '—' !!}</td>
                                    @endif
                                    <td>{{ number_format((float) $l->line_total, 2) }}<div class="muted small" title="Incl. VAT {{ number_format((float) $l->tax_amount, 2) }}">gross {{ number_format((float) $l->gross_total, 2) }}</div></td>
                                    <td class="small">{{ $l->lead_time }}@if ($l->valid_until)<div class="muted">valid to {{ $l->valid_until->format('d M') }}</div>@endif</td>
                                    <td>{!! $l->statusBadge() !!}
                                        @if ($l->orderLine?->order)<div class="small"><a href="{{ route('orders.show', $l->orderLine->order) }}">{{ $l->orderLine->order->number }}</a></div>@endif
                                        @if ($l->decision_note && ($l->status !== 'accepted' || $l->accepted_quantity !== null && (float) $l->accepted_quantity < (float) $l->quantity))<div class="muted small">{{ $l->decision_note }}</div>@endif
                                        @if ($l->isOpen())<div class="small {{ $l->isExpired() ? 'text-danger' : 'muted' }}">open · valid to {{ $l->validUntil()->format('d M') }}</div>@endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer-bar totals-bar">
                        @if ((float) $quote->discount_total > 0)<span class="muted">Discount given KES {{ number_format((float) $quote->discount_total, 2) }}</span>@endif
                        <span>Subtotal <strong>KES {{ number_format((float) $quote->subtotal, 2) }}</strong></span>
                        <span>VAT <strong>{{ number_format((float) $quote->tax_total, 2) }}</strong></span>
                        <span>Total <strong>KES {{ number_format((float) $quote->total, 2) }}</strong></span>
                    </div>
                </div>
            @endif

            @if ($canAccept && $openLines->isNotEmpty())
                <form method="POST" action="{{ route('quotations.accept', $quote) }}" enctype="multipart/form-data" class="card" data-loading novalidate id="accept-form">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
                    <div class="card-header">
                        <h2 class="card-title">Record the customer's decision</h2>
                        <div class="actions">
                            <button type="button" class="btn btn-ghost btn-sm" data-set-all="accepted">Accept all</button>
                            <button type="button" class="btn btn-ghost btn-sm" data-set-all="pending">Clear</button>
                        </div>
                    </div>
                    <div class="card-body stack">
                        <p class="muted small mb-0">Only lines marked <strong>Accepted</strong> go on the order, for the quantity the customer takes (it can be less than quoted; the balance is recorded as a lost sale). <strong>Deferred</strong> lines stay open on this quotation until they expire; <strong>Not taken</strong> closes them. The quotation itself is not changed.</p>
                        <table class="table table-sm fs-sm">
                            <thead><tr><th>#</th><th>Product</th><th class="text-end">Quoted</th><th class="text-end">Gross</th><th>Valid until</th><th>Customer's decision</th><th class="text-end">Qty taken</th></tr></thead>
                            <tbody>
                            @foreach ($openLines as $l)
                                <tr>
                                    <td>{{ $l->line_no }}</td>
                                    <td>{{ $l->product?->sku }} — {{ $l->product?->name }}@if ($l->alternative_of_id) <span class="badge badge-info">Alt. to #{{ $quote->lines->firstWhere('id', $l->alternative_of_id)?->line_no }}</span>@endif</td>
                                    <td class="text-end">{{ Qty::show($l->quantity) }}</td>
                                    <td class="text-end">{{ number_format((float) $l->gross_total, 2) }}</td>
                                    <td class="{{ $l->isExpired() ? 'text-danger' : '' }}">{{ $l->validUntil()->format('d M Y') }}@if ($l->isExpired()) <span class="badge badge-danger">Expired</span>@endif</td>
                                    <td>
                                        <select name="decisions[{{ $l->id }}]" class="input input-sm" aria-label="Decision for line {{ $l->line_no }}" data-decision @disabled($l->isExpired())>
                                            <option value="pending" @selected(old("decisions.{$l->id}", $l->status) === 'pending')>No decision yet</option>
                                            <option value="accepted" @selected(old("decisions.{$l->id}") === 'accepted')>Accepted</option>
                                            <option value="deferred" @selected(old("decisions.{$l->id}", $l->status) === 'deferred')>Deferred (maybe later)</option>
                                            <option value="rejected" @selected(old("decisions.{$l->id}") === 'rejected')>Not taken</option>
                                        </select>
                                    </td>
                                    <td class="text-end">
                                        <input type="number" name="quantities[{{ $l->id }}]" class="input input-sm text-end" style="max-width:6rem" step="any" min="0"
                                               max="{{ (float) $l->quantity }}" value="{{ old("quantities.{$l->id}", (float) $l->quantity) }}" aria-label="Quantity taken on line {{ $l->line_no }}">
                                        @error("quantities.{$l->id}")<span class="error">{{ $message }}</span>@enderror
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>

                        <div class="form-grid">
                            @include('partials.forms.field', ['name' => 'accepted_by_name', 'label' => 'Accepted by (customer)', 'required' => true, 'maxlength' => 120, 'value' => $quote->contact_name])
                            @include('partials.forms.select', ['name' => 'channel', 'label' => 'How', 'options' => $channels, 'required' => true, 'value' => 'in_person'])
                            @include('partials.forms.field', ['name' => 'reference', 'label' => 'Their LPO / message ref.', 'maxlength' => 120])
                            @include('partials.forms.field', ['name' => 'accepted_at', 'label' => 'When', 'type' => 'datetime-local', 'value' => now()->format('Y-m-d\TH:i')])
                            <div class="form-group span-2">
                                <label class="label" for="acc_evidence">Evidence (signed copy, LPO, screenshot)</label>
                                <input id="acc_evidence" type="file" name="evidence" class="input" accept=".pdf,.jpg,.jpeg,.png,.eml,.msg">
                                @error('evidence')<span class="error">{{ $message }}</span>@enderror
                            </div>
                            @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'maxlength' => 500, 'full' => true])
                        </div>

                        <h3 class="h-sub">Order</h3>
                        <div class="form-grid">
                            @include('partials.forms.select', ['name' => 'warehouse_id', 'label' => 'Supply from', 'options' => $warehouses, 'value' => $quote->warehouse_id, 'required' => true])
                            @include('partials.forms.field', ['name' => 'required_date', 'label' => 'Required by', 'type' => 'date'])
                            @include('partials.forms.field', ['name' => 'customer_reference', 'label' => 'Customer LPO no.', 'maxlength' => 60, 'value' => $quote->customer_reference])
                            @include('partials.forms.field', ['name' => 'delivery_address', 'label' => 'Deliver to', 'maxlength' => 255, 'value' => $quote->customer->party?->address])
                            @include('partials.forms.switch', ['name' => 'confirm', 'label' => 'Confirm the order and reserve stock now', 'checked' => true,
                                'hint' => 'Credit customers over their limit go to credit approval instead.'])
                        </div>
                    </div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm" data-loading-text="Recording…"><x-icon name="check"/> Record acceptance and create order</button></div>
                </form>
            @elseif (in_array($quote->status, ['sent', 'partially_accepted'], true) && ! $quote->isOpenForAcceptance())
                <div class="notice notice-warning"><x-icon name="clock"/><span>Validity ended {{ $quote->valid_until->format('d M Y') }} — revise the quotation to re-price it before accepting.</span></div>
            @endif

            @if ($quote->acceptances->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Acceptances</h2></div>
                    <div class="dt-wrap">
                        <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-searching="false" data-order='[]'>
                            <thead><tr><th>When</th><th>By</th><th>How</th><th>Lines</th><th>Order</th><th>Evidence</th><th>Recorded by</th></tr></thead>
                            <tbody>
                            @foreach ($quote->acceptances as $a)
                                <tr>
                                    <td data-order="{{ $a->accepted_at->timestamp }}">{{ local_datetime($a->accepted_at) }}</td>
                                    <td>{{ $a->accepted_by_name }}@if ($a->reference)<div class="muted small">{{ $a->reference }}</div>@endif</td>
                                    <td>{{ $a->channelLabel() }}</td>
                                    <td>{{ $quote->lines->where('acceptance_id', $a->id)->pluck('line_no')->implode(', ') }}</td>
                                    <td>@if ($a->order)<a href="{{ route('orders.show', $a->order) }}" class="sku-link">{{ $a->order->number }}</a>@endif</td>
                                    <td>@if ($a->evidence)<a href="{{ route('quotations.evidence', [$quote, $a->id]) }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($a->evidence->original_name, 24) }}</a> {!! $a->evidence->integrityBadge() !!}@else — @endif</td>
                                    <td>{{ $a->recorder?->name }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <aside class="stack">
            @include('workflow.panel', ['subject' => $quote, 'workflow' => 'quotation'])

            <div class="card">
                <div class="card-header"><h2 class="card-title">Summary</h2></div>
                <div class="card-body">
                    <dl class="kv">
                        <dt>Customer</dt><dd>{{ $quote->customer->name }}<div class="muted small">{{ $quote->customer->termsLabel() }}</div></dd>
                        @if ($quote->vehicle)<dt>Vehicle</dt><dd>{{ $quote->vehicle->label() }}@if ($quote->vehicle->vin)<div class="muted small mono">{{ $quote->vehicle->vin }}</div>@endif</dd>@endif
                        <dt>Supply from</dt><dd>{{ $quote->warehouse->code }} · {{ $quote->branch->name }}</dd>
                        <dt>Prices</dt><dd>{{ $quote->priceList?->name ?? 'Typed in' }}</dd>
                        <dt>Quote date</dt><dd>{{ $quote->quote_date->format('d M Y') }}</dd>
                        <dt>Valid until</dt><dd class="{{ $quote->valid_until->isPast() ? 'text-danger' : '' }}">{{ $quote->valid_until->format('d M Y') }}</dd>
                        @if ($quote->customer_reference)<dt>Their ref.</dt><dd>{{ $quote->customer_reference }}</dd>@endif
                        <dt>Prepared by</dt><dd>{{ $quote->creator?->name }}<div class="muted small">{{ local_datetime($quote->created_at) }}</div></dd>
                        @if ($quote->sent_at)<dt>Sent</dt><dd>{{ $quote->sender?->name }}<div class="muted small">{{ local_datetime($quote->sent_at) }}</div></dd>@endif
                        @if ($quote->internal_notes && ! $canEdit)<dt>Internal</dt><dd class="small">{{ $quote->internal_notes }}</dd>@endif
                    </dl>
                </div>
            </div>

            @if ($versions->count() > 1)
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Versions</h2></div>
                    <div class="card-body stack-sm">
                        @foreach ($versions as $v)
                            <div class="{{ $v->id === $quote->id ? 'strong' : '' }}">
                                <a href="{{ route('quotations.show', $v) }}">v{{ $v->version }}</a> {!! $v->statusBadge() !!}
                                <span class="muted small">KES {{ number_format((float) $v->total, 2) }} · {{ $v->created_at->format('d M Y') }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </aside>
    </div>
@endsection

@push('scripts')
    @include('quotations.partials.script')
    <script>
        document.addEventListener('click', function (e) {
            var b = e.target.closest('[data-set-all]');
            if (!b) return;
            b.closest('form').querySelectorAll('[data-decision]').forEach(function (s) { s.value = b.getAttribute('data-set-all'); });
        });
    </script>
@endpush
