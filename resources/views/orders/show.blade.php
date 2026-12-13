@extends('layouts.app')
@section('title', $order->number)
@use('App\Services\Stock\Qty')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('orders.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to orders</a>
            <h1><span class="mono">{{ $order->number }}</span> {!! $order->statusBadge() !!} {!! $order->fulfilmentBadge() !!}</h1>
            <p><a href="{{ route('customers.show', $order->customer) }}">{{ $order->customer->name }}</a> · @if ($order->quotation)from <a href="{{ route('quotations.show', $order->quotation) }}">{{ $order->quotation->reference() }}</a>@else<span class="badge badge-info">Counter sale</span>@endif
                @if ($order->payment_method) · paid by {{ config("sales.counter.payment_methods.{$order->payment_method}", $order->payment_method) }}{{ $order->payment_reference ? ' (' . $order->payment_reference . ')' : '' }}@endif
                · supply from {{ $order->warehouse->code }}@if ($order->customer_reference) · LPO {{ $order->customer_reference }}@endif</p>
        </div>
        <div class="header-actions">
            <a href="{{ route('orders.print', $order) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm"><x-icon name="file-text"/> Order PDF</a>
            @if ($order->status === 'confirmed' && in_array($order->fulfilment, ['unallocated', 'partially_allocated', 'partially_delivered'], true))
                @can('orders.create')
                    <form method="POST" action="{{ route('orders.allocate', $order) }}">@csrf<button type="submit" class="btn btn-secondary btn-sm"><x-icon name="lock"/> Allocate stock</button></form>
                @endcan
            @endif
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>
    @endif
    @if (session('open_pdf'))
        <div class="notice"><x-icon name="file-text"/><span><a href="{{ session('open_pdf') }}" target="_blank" rel="noopener" class="strong">Open the delivery note</a> to print and sign.</span></div>
    @endif
    @if ($errors->allocation->any())
        <div class="alert alert-error" role="alert"><x-icon name="alert"/><span><span class="strong">Not enough stock to hold everything:</span><br>@foreach ($errors->allocation->all() as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>
    @endif
    @php $short = $order->status === 'confirmed' ? $order->lines->filter(fn ($l) => $l->backordered() > 0) : collect(); @endphp
    @if ($short->isNotEmpty())
        <div class="notice notice-warning">
            <x-icon name="alert"/>
            <div class="stack-sm">
                <span><span class="strong">Backorder — nothing to deliver yet for {{ $short->count() }} line(s).</span>
                    Only stock that is <em>available</em> in {{ $order->warehouse->code }} can be held, and only held stock can be delivered.</span>
                <ul class="mb-0">
                    @foreach ($short as $l)
                        <li>Line {{ $l->line_no }} · {{ $l->product?->sku }}: {{ Qty::show($l->backordered()) }} short in {{ $order->warehouse->code }}.
                            @if (! empty($elsewhere[$l->id]))
                                Available in {{ collect($elsewhere[$l->id])->map(fn ($w) => $w['code'] . ' (' . Qty::show($w['available']) . ')')->implode(', ') }}.
                            @else
                                None available in any warehouse.
                            @endif
                        </li>
                    @endforeach
                </ul>
                <span class="small">Next: receive it (GRN against an LPO), transfer it into {{ $order->warehouse->code }}, or post opening stock — then press <strong>Allocate stock</strong> (it also runs automatically every 15 minutes).
                    @if ($canMove && collect($elsewhere)->flatten(1)->isNotEmpty()) Or change <strong>Supply from</strong> on the right to a warehouse that has it.@endif</span>
                <div class="actions">
                    @can('stock.transfer')<a href="{{ route('stock.documents.create', 'transfer') }}" class="btn btn-secondary btn-sm"><x-icon name="truck"/> New transfer</a>@endcan
                    @can('purchase_orders.create')<a href="{{ route('purchase-orders.create') }}" class="btn btn-secondary btn-sm"><x-icon name="file-text"/> New LPO</a>@endcan
                    @can('products.view')<a href="{{ route('products.show', $short->first()->product_id) }}" class="btn btn-ghost btn-sm">Stock of {{ $short->first()->product?->sku }}</a>@endcan
                </div>
            </div>
        </div>
    @endif
    @if ($order->status === 'draft')
        <div class="notice"><x-icon name="alert"/><span>Not confirmed yet — no stock is held. Confirm it from the panel on the right{{ (float) $order->credit_excess > 0 ? ' (over credit by KES ' . number_format((float) $order->credit_excess, 2) . ' — it needs credit approval)' : '' }}.</span></div>
    @endif

    <div class="product-layout">
        <div class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Lines</h2><span class="muted small">{{ $order->quotation ? 'Accepted quotation lines — prices as quoted' : 'Counter sale — prices at the time of sale' }}</span></div>
                <div class="dt-wrap">
                    <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-order='[]'>
                        <thead><tr>
                            <th>Line</th><th>Product</th><th data-class="text-end">Ordered</th><th data-class="text-end">Held</th><th data-class="text-end">Delivered</th><th data-class="text-end">Backorder</th>
                            <th data-class="text-end">Net price</th><th data-class="text-end">Total</th><th data-orderable="false" data-class="text-end"></th>
                        </tr></thead>
                        <tbody>
                        @foreach ($order->lines as $l)
                            <tr>
                                <td>{{ $l->line_no }}</td>
                                <td><a href="{{ route('products.show', $l->product_id) }}" class="sku-link">{{ $l->product?->sku }}</a><div class="muted small">{{ $l->product?->name }} @if ($l->quotationLine) · quote line {{ $l->quotationLine->line_no }}@endif</div></td>
                                <td>{{ Qty::show($l->quantity) }} <span class="muted small">{{ $l->product?->baseUnit?->code }}</span></td>
                                <td>{{ Qty::show($l->quantity_reserved) }}</td>
                                <td>{{ Qty::show($l->quantity_delivered) }}@if ((float) $l->quantity_cancelled > 0)<div class="muted small">{{ Qty::show($l->quantity_cancelled) }} cancelled</div>@endif</td>
                                <td class="{{ $l->backordered() > 0 && $order->status === 'confirmed' ? 'text-danger strong' : 'muted' }}">{{ Qty::show($l->backordered()) }}</td>
                                <td>{{ number_format((float) $l->net_price, 2) }}</td>
                                <td>{{ number_format((float) $l->line_total, 2) }}</td>
                                <td>
                                    @if ((float) $l->quantity_reserved > 0 && $order->status === 'confirmed')
                                        @can('orders.create')
                                            <form method="POST" action="{{ route('orders.release', [$order, $l]) }}" data-confirm="Release the stock held for line {{ $l->line_no }}? It goes back to available and the line becomes a backorder." data-confirm-button="Release" class="actions">
                                                @csrf <button type="submit" class="btn btn-ghost btn-sm">Release</button>
                                            </form>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-footer-bar totals-bar">
                    <span>Subtotal <strong>KES {{ number_format((float) $order->subtotal, 2) }}</strong></span>
                    <span>VAT <strong>{{ number_format((float) $order->tax_total, 2) }}</strong></span>
                    <span>Total <strong>KES {{ number_format((float) $order->total, 2) }}</strong></span>
                </div>
            </div>

            @if ($canDeliver)
                <form method="POST" action="{{ route('orders.deliver', $order) }}" class="card" data-loading novalidate
                      data-confirm="Post the delivery? Stock leaves the warehouse and a delivery note is created." data-confirm-button="Deliver" data-confirm-tone="primary">
                    @csrf
                    <div class="card-header"><h2 class="card-title">Deliver</h2><span class="muted small">Only held stock can be delivered</span></div>
                    <div class="card-body stack">
                        <table class="table table-sm fs-sm">
                            <thead><tr><th>#</th><th>Product</th><th class="text-end">Held</th><th class="text-end" style="width:140px">Deliver now</th></tr></thead>
                            <tbody>
                            @foreach ($order->lines->filter(fn ($l) => (float) $l->quantity_reserved > 0) as $l)
                                <tr>
                                    <td>{{ $l->line_no }}</td>
                                    <td>{{ $l->product?->sku }} — {{ $l->product?->name }}</td>
                                    <td class="text-end">{{ Qty::show($l->quantity_reserved) }}</td>
                                    <td><input type="number" step="any" min="0" max="{{ (float) $l->quantity_reserved }}" name="quantities[{{ $l->id }}]" value="{{ old("quantities.{$l->id}", (float) $l->quantity_reserved) }}" class="input input-sm" aria-label="Deliver line {{ $l->line_no }}">
                                        @error("quantities.{$l->id}")<span class="error">{{ $message }}</span>@enderror</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                        <div class="form-grid">
                            @include('partials.forms.field', ['name' => 'delivery_date', 'label' => 'Date', 'type' => 'date', 'value' => today()->toDateString(), 'required' => true])
                            @include('partials.forms.select', ['name' => 'method', 'label' => 'How', 'options' => ['delivery' => 'Delivered to the customer', 'collection' => 'Collected by the customer'], 'value' => $order->delivery_address ? 'delivery' : 'collection', 'required' => true])
                            @include('partials.forms.field', ['name' => 'received_by', 'label' => 'Collected / received by', 'maxlength' => 120])
                            @include('partials.forms.field', ['name' => 'vehicle_reg', 'label' => 'Vehicle reg. (collection / dispatch)', 'maxlength' => 15])
                            @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'maxlength' => 500])
                        </div>
                    </div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="truck"/> Post delivery note</button></div>
                </form>
            @endif

            @if ($order->deliveries->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Delivery notes</h2></div>
                    <div class="dt-wrap">
                        <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-searching="false" data-order='[]'>
                            <thead><tr><th>Delivery note</th><th>Date</th><th>Received by</th><th data-class="text-end">Units</th><th>By</th><th data-orderable="false" data-class="text-end"></th></tr></thead>
                            <tbody>
                            @foreach ($order->deliveries as $d)
                                <tr>
                                    <td class="mono">{{ $d->number }}</td>
                                    <td data-order="{{ $d->delivery_date->timestamp }}">{{ $d->delivery_date->format('d M Y') }}</td>
                                    <td>{{ $d->received_by ?? '—' }}@if ($d->vehicle_reg)<div class="muted small">{{ $d->vehicle_reg }}</div>@endif</td>
                                    <td>{{ Qty::show($d->lines->sum('quantity')) }}</td>
                                    <td>{{ $d->creator?->name }}</td>
                                    <td><div class="actions"><a href="{{ route('orders.delivery', [$order, $d]) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">PDF</a>@can('orders.deliver')<form method="POST" action="{{ route('gate.passes.delivery', $d) }}" target="_blank" class="d-inline">@csrf<button class="btn btn-ghost btn-sm" title="Pass the gate officer checks on dispatch">Gate pass</button></form>@endcan</div></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @php $orderInvoices = \App\Models\Invoice::where('sales_order_id', $order->id)->orderBy('invoice_date')->get(); $uninvoiced = $order->lines->sum(fn ($l) => max(0, (float) $l->quantity_delivered - (float) $l->quantity_invoiced)); @endphp
            @if ($orderInvoices->isNotEmpty() || $uninvoiced > 0)
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Invoices</h2>
                        @if ($uninvoiced > 0)@can('invoices.issue')<form method="POST" action="{{ route('invoices.from-order', $order) }}">@csrf<button class="btn btn-primary btn-sm">Invoice delivered goods</button></form>@endcan @endif</div>
                    <div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
                        <thead><tr><th>Number</th><th>Date</th><th class="text-end">Total</th><th class="text-end">Balance</th><th>Status</th><th>eTIMS</th></tr></thead>
                        <tbody>@foreach ($orderInvoices as $i)<tr><td><a href="{{ route('invoices.show', $i) }}" class="mono">{{ $i->number }}</a></td><td>{{ $i->invoice_date->format('d M Y') }}</td>
                            <td class="text-end">{{ ($i->isCredit() ? '−' : '') . number_format((float) $i->total, 2) }}</td><td class="text-end">{{ number_format((float) $i->balance, 2) }}</td><td>{!! $i->statusBadge() !!}</td><td>{!! $i->etimsBadge() !!}</td></tr>@endforeach</tbody></table></div>
                </div>
            @endif
        </div>

        <aside class="stack">
            @include('workflow.panel', ['subject' => $order, 'workflow' => 'sales_order'])

            @if ($canEdit)
                <form method="POST" action="{{ route('orders.update', $order) }}" class="card" data-loading novalidate>
                    @csrf @method('PUT')
                    <div class="card-header"><h2 class="card-title">Order details</h2></div>
                    <div class="card-body stack-sm">
                        @if ($canMove)
                            @include('partials.forms.select', ['name' => 'warehouse_id', 'label' => 'Supply from', 'options' => $warehouses, 'value' => $order->warehouse_id,
                                'hint' => $order->status === 'confirmed' ? 'Changing it reserves stock in the new warehouse straight away.' : null])
                        @endif
                        @include('partials.forms.field', ['name' => 'required_date', 'label' => 'Required by', 'type' => 'date', 'value' => $order->required_date?->toDateString()])
                        @include('partials.forms.field', ['name' => 'customer_reference', 'label' => 'Customer LPO no.', 'value' => $order->customer_reference, 'maxlength' => 60])
                        @include('partials.forms.field', ['name' => 'delivery_address', 'label' => 'Deliver to', 'value' => $order->delivery_address, 'maxlength' => 255])
                        @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'value' => $order->notes, 'maxlength' => 2000])
                    </div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Save</button></div>
                </form>
            @endif

            <div class="card">
                <div class="card-body">
                    <dl class="kv">
                        <dt>Terms</dt><dd>{{ $order->payment_mode === 'credit' ? 'Credit, ' . $order->credit_days . ' days' : 'Cash' }}</dd>
                        @if ($order->payment_mode === 'credit')
                            <dt>Credit limit</dt><dd>KES {{ number_format((float) $order->customer->credit_limit, 2) }}</dd>
                            <dt>Other open orders</dt><dd>KES {{ number_format($exposure, 2) }}</dd>
                        @endif
                        <dt>Order date</dt><dd>{{ $order->order_date->format('d M Y') }}</dd>
                        <dt>Required</dt><dd>{{ $order->required_date?->format('d M Y') ?? '—' }}</dd>
                        @if ($order->acceptance)<dt>Accepted by</dt><dd>{{ $order->acceptance->accepted_by_name }}<div class="muted small">{{ $order->acceptance->channelLabel() }} · {{ local_datetime($order->acceptance->accepted_at) }}</div></dd>@endif
                        <dt>Created by</dt><dd>{{ $order->creator?->name }}<div class="muted small">{{ local_datetime($order->created_at) }}</div></dd>
                        @if ($order->confirmed_at)<dt>Confirmed</dt><dd>{{ $order->confirmer?->name }}<div class="muted small">{{ local_datetime($order->confirmed_at) }}</div></dd>@endif
                        @if ($order->cancel_reason)<dt>{{ $order->status === 'closed' ? 'Closed' : 'Cancelled' }}</dt><dd>{{ $order->cancel_reason }}</dd>@endif
                    </dl>
                </div>
            </div>
        </aside>
    </div>
@endsection
