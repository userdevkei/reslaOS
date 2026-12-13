@extends('layouts.app')
@section('title', $po->number)

@php
    $me = auth()->user();
    $isMaker = in_array($me->id, array_filter([$po->created_by, $po->submitted_by]), true);
    $oldLines = old('lines');
    if (is_array($oldLines)) {
        $labels = \App\Models\Product::whereIn('id', array_filter(array_column($oldLines, 'product_id')))->get()->mapWithKeys(fn ($p) => [$p->id => $p->sku . ' — ' . $p->name]);
        $editLines = array_map(fn ($l) => $l + ['product_label' => $labels[$l['product_id'] ?? ''] ?? null], array_values($oldLines));
    } else {
        $editLines = $po->lines->all();
    }
@endphp

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('purchase-orders.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to LPOs</a>
            <h1><span class="mono">{{ $po->number }}</span> {!! $po->statusBadge() !!}</h1>
            <p>{{ $po->supplier->name }} · deliver to {{ $po->warehouse->code }} — {{ $po->warehouse->name }}</p>
        </div>
        <div class="header-actions">
            <a href="{{ route('purchase-orders.print', $po) }}" target="_blank" rel="noopener" class="btn btn-secondary"><x-icon name="file-text"/> PDF</a>
            @if ($po->status === 'draft' && $canEdit && ! $canApproveNow)
                <form method="POST" action="{{ route('purchase-orders.action', [$po, 'submit']) }}" data-confirm="Submit {{ $po->number }} for approval? You can't edit it while it waits." data-confirm-button="Submit" data-confirm-tone="primary">
                    @csrf <button type="submit" class="btn btn-primary"><x-icon name="send"/> Submit for approval</button>
                </form>
            @endif
            @if ($canApproveNow)
                <form method="POST" action="{{ route('purchase-orders.action', [$po, 'approve']) }}"
                      data-confirm="Approve {{ $po->number }} for {{ $po->currency }} {{ number_format((float) $po->total, 2) }}?{{ $po->status === 'draft' ? ' (Super admin: no second approval needed.)' : '' }}" data-confirm-button="Approve" data-confirm-tone="primary">
                    @csrf <button type="submit" class="btn btn-primary"><x-icon name="check"/> Approve</button>
                </form>
                @if ($po->status === 'submitted')
                    <details class="inline-pop">
                        <summary class="btn btn-secondary">Return</summary>
                        <form method="POST" action="{{ route('purchase-orders.action', [$po, 'reject']) }}" class="inline-pop-body">
                            @csrf
                            <input type="text" name="note" class="input" maxlength="200" required placeholder="What needs to change?" aria-label="Reason">
                            <button type="submit" class="btn btn-danger btn-sm">Return</button>
                        </form>
                    </details>
                @endif
            @elseif ($po->status === 'submitted' && $isMaker)
                <span class="muted small">Awaiting another approver</span>
            @endif
            @if ($po->isReceivable())
                @can('stock.receive')
                    <form method="POST" action="{{ route('purchase-orders.action', [$po, 'receive']) }}">
                        @csrf <button type="submit" class="btn btn-primary"><x-icon name="download"/> Receive goods</button>
                    </form>
                @endcan
            @endif
            @can('purchase_orders.cancel')
                @if (in_array($po->status, ['draft', 'submitted', 'approved', 'partially_received'], true))
                    @php $closing = $po->status === 'partially_received'; @endphp
                    <details class="inline-pop">
                        <summary class="btn btn-ghost-danger">{{ $closing ? 'Close short' : 'Cancel' }}</summary>
                        <form method="POST" action="{{ route('purchase-orders.action', [$po, $closing ? 'close' : 'cancel']) }}" class="inline-pop-body">
                            @csrf
                            <input type="text" name="reason" class="input" maxlength="255" required placeholder="Reason" aria-label="Reason">
                            <button type="submit" class="btn btn-danger btn-sm">{{ $closing ? 'Close LPO' : 'Cancel LPO' }}</button>
                        </form>
                    </details>
                @endif
            @endcan
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>
    @endif
    @if ($po->approval_note && $po->status === 'draft')
        <div class="notice"><x-icon name="alert"/><span>{{ $po->approval_note }}</span></div>
    @endif

    <div class="product-layout">
        <div class="stack">
            @if ($canEdit)
                <form method="POST" action="{{ route('purchase-orders.update', $po) }}" class="stack" data-loading novalidate autocomplete="off">
                    @csrf @method('PUT')
                    <div class="card">
                        <div class="card-header"><h2 class="card-title">LPO details</h2></div>
                        <div class="card-body">@include('purchase-orders.partials.header-fields')</div>
                    </div>

                    <div class="card" data-repeater data-repeater-next="{{ count($editLines) }}">
                        <div class="card-header">
                            <h2 class="card-title">Lines</h2>
                            <button type="button" class="btn btn-secondary btn-sm" data-repeater-add><x-icon name="plus"/> Add line</button>
                        </div>
                        <div class="card-body">
                            <div class="repeater-head po-line" data-repeater-head @if (! $editLines) hidden @endif>
                                <span>Product</span><span>Quantity</span><span>Unit price ({{ $po->currency }})</span><span>Disc. %</span><span>VAT</span><span></span>
                            </div>
                            <div class="repeater-list" data-repeater-list>
                                @foreach ($editLines as $i => $l)
                                    @include('purchase-orders.partials.line-row', ['i' => $i, 'l' => $l])
                                @endforeach
                            </div>
                            <p class="muted small mb-0" data-repeater-empty @if ($editLines) hidden @endif>No lines yet — add the parts to order. Superseded or discontinued parts are refused with the replacement to order instead.</p>
                            <template data-repeater-template>@include('purchase-orders.partials.line-row', ['i' => '__i__', 'l' => []])</template>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-secondary" data-loading-text="Saving…"><x-icon name="check"/> Save draft</button>
                        @if ($canApproveNow)
                            <button type="submit" name="then" value="submit" class="btn btn-primary"><x-icon name="check"/> Save and approve</button>
                        @else
                            <button type="submit" name="then" value="submit" class="btn btn-primary"><x-icon name="send"/> Save and submit</button>
                        @endif
                    </div>
                </form>
            @endif

            @if (! $canEdit || $po->lines->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">{{ $canEdit ? 'Saved lines' : 'Lines' }}</h2></div>
                    <div class="dt-wrap">
                        <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false">
                            <thead>
                                <tr>
                                    <th>Product</th><th data-class="text-end">Ordered</th><th data-class="text-end">Received</th><th data-class="text-end">Outstanding</th>
                                    <th data-class="text-end">Unit price</th><th data-class="text-end">Disc.</th><th>VAT</th><th data-class="text-end">Line total</th>
                                </tr>
                            </thead>
                            <tbody>
                            @foreach ($po->lines as $l)
                                <tr>
                                    <td><a href="{{ route('products.show', $l->product_id) }}" class="sku-link">{{ $l->product?->sku }}</a><div class="muted small">{{ $l->product?->name }}@if ($l->description) · {{ $l->description }}@endif</div></td>
                                    <td class="text-end">{{ \App\Services\Stock\Qty::show($l->quantity) }} <span class="muted small">{{ $l->product?->baseUnit?->code }}</span></td>
                                    @php $overBy = round((float) $l->quantity_received - (float) $l->quantity, 4); @endphp
                                    <td class="text-end">{{ \App\Services\Stock\Qty::show($l->quantity_received) }}@if ($overBy > 0) <span class="badge badge-warning" title="Received more than ordered">+{{ \App\Services\Stock\Qty::show($overBy) }} over</span>@endif</td>
                                    <td class="text-end {{ $l->outstanding() > 0 && $po->isReceivable() ? 'strong' : 'muted' }}">{{ \App\Services\Stock\Qty::show($l->outstanding()) }}</td>
                                    <td class="text-end">{{ number_format((float) $l->unit_price, 2) }}</td>
                                    <td class="text-end">{{ (float) $l->discount_percent ? \App\Services\Stock\Qty::show($l->discount_percent) . '%' : '—' }}</td>
                                    <td>{{ $l->taxClass?->code }}</td>
                                    <td class="text-end">{{ number_format((float) $l->line_total, 2) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer-bar totals-bar">
                        <span>Subtotal <strong>{{ $po->currency }} {{ number_format((float) $po->subtotal, 2) }}</strong></span>
                        <span>VAT <strong>{{ number_format((float) $po->tax_total, 2) }}</strong></span>
                        <span>Total <strong>{{ $po->currency }} {{ number_format((float) $po->total, 2) }}</strong></span>
                        @if ($po->currency !== 'KES')<span class="muted">≈ KES {{ number_format((float) $po->total_base, 2) }} @ {{ \App\Services\Stock\Qty::show($po->exchange_rate, 6) }}</span>@endif
                    </div>
                </div>
            @endif

            @if ($receipts->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Goods received against this LPO</h2></div>
                    <div class="dt-wrap">
                        <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-searching="false">
                            <thead><tr><th>GRN</th><th>Date</th><th>Status</th><th>By</th><th data-class="text-end">Value (KES)</th></tr></thead>
                            <tbody>
                            @foreach ($receipts as $grn)
                                <tr>
                                    <td><a href="{{ route('stock.documents.show', $grn) }}" class="sku-link">{{ $grn->number }}</a>@if ($grn->reference)<div class="muted small">{{ $grn->reference }}</div>@endif</td>
                                    <td data-order="{{ $grn->document_date->timestamp }}">{{ $grn->document_date->format('d M Y') }}</td>
                                    <td>{!! $grn->statusBadge() !!}</td>
                                    <td>{{ $grn->poster?->name ?? '—' }}</td>
                                    <td class="text-end">{{ $grn->status === 'posted' ? number_format((float) $grn->value, 2) : '—' }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <aside class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Summary</h2></div>
                <div class="card-body">
                    <dl class="kv">
                        <dt>Supplier</dt><dd>{{ $po->supplier->name }}<div class="muted small">{{ $po->supplier->code }} · {{ $po->supplier->payment_terms_days }} days</div></dd>
                        <dt>Deliver to</dt><dd>{{ $po->warehouse->code }}</dd>
                        <dt>Order date</dt><dd>{{ $po->order_date->format('d M Y') }}</dd>
                        <dt>Expected</dt><dd>{{ $po->expected_date?->format('d M Y') ?? '—' }}</dd>
                        <dt>Total</dt><dd>{{ $po->currency }} {{ number_format((float) $po->total, 2) }}</dd>
                        <dt>Raised by</dt><dd>{{ $po->creator?->name ?? '—' }}<div class="muted small">{{ local_datetime($po->created_at) }}</div></dd>
                        @if ($po->submitted_at)<dt>Submitted</dt><dd>{{ $po->submitter?->name }}<div class="muted small">{{ local_datetime($po->submitted_at) }}</div></dd>@endif
                        @if ($po->approved_at)<dt>Approved</dt><dd>{{ $po->approver?->name }}<div class="muted small">{{ local_datetime($po->approved_at) }}</div></dd>@endif
                        @if ($po->cancel_reason)<dt>{{ $po->status === 'closed' ? 'Closed' : 'Cancelled' }}</dt><dd>{{ $po->cancel_reason }}<div class="muted small">{{ local_datetime($po->cancelled_at) }}</div></dd>@endif
                    </dl>
                </div>
            </div>
        </aside>
    </div>
@endsection
