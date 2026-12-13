@extends('layouts.portal')
@section('title', $order->number)

@section('content')
    <div class="page-header">
        <div>
            <h1>Order {{ $order->number }}</h1>
            <p>{{ $order->order_date?->format('d/m/Y') }}@if ($order->customer_reference) · your ref {{ $order->customer_reference }}@endif ·
                {!! $order->status === 'draft' ? '<span class="badge badge-warning">Awaiting our confirmation</span>' : $order->statusBadge() !!} {!! $order->fulfilmentBadge() !!}</p>
        </div>
        <div class="header-actions">
            <a href="{{ route('portal.orders.index') }}" class="btn btn-secondary btn-sm"><x-icon name="arrow-left"/> Back</a>
            @if ($order->status !== 'draft')<a href="{{ route('portal.orders.pdf', $order->id) }}" target="_blank" class="btn btn-secondary btn-sm"><x-icon name="download"/> PDF</a>@endif
        </div>
    </div>

    <div class="grid grid-2">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Items</h2></div>
            <div class="dt-wrap"><table class="table table-sm fs-sm">
                <thead><tr><th>#</th><th>Item</th><th class="text-end">Ordered</th><th class="text-end">Delivered</th><th class="text-end">Total (excl. VAT)</th></tr></thead>
                <tbody>@foreach ($order->lines as $l)
                    @php($qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'))
                    <tr><td>{{ $l->line_no }}</td><td class="cell-wrap">{{ $l->description }}</td><td class="text-end">{{ $qty($l->quantity) }}</td>
                        <td class="text-end">{{ $qty($l->quantity_delivered) }}@if ((float) $l->quantity_cancelled > 0)<div class="small muted">{{ $qty($l->quantity_cancelled) }} cancelled</div>@endif</td>
                        <td class="text-end">{{ format_money($l->line_total) }}</td></tr>
                @endforeach</tbody>
                <tfoot><tr><td colspan="4" class="text-end strong">Total incl. VAT</td><td class="text-end strong">{{ format_money($order->total) }}</td></tr></tfoot>
            </table></div>
        </div>
        <div class="stack">
            <div class="card"><div class="card-body">
                <dl class="kv">
                    <dt>From quotation</dt><dd>@if ($order->quotation)<a href="{{ route('portal.quotes.show', $order->quotation_id) }}">{{ $order->quotation->reference() }}</a>@else — @endif</dd>
                    <dt>Branch</dt><dd>{{ $order->branch?->name ?? '—' }}</dd>
                    <dt>Needed by</dt><dd>{{ $order->required_date?->format('d/m/Y') ?? '—' }}</dd>
                    <dt>Delivery address</dt><dd>{{ $order->delivery_address ?: 'Collect from branch' }}</dd>
                    <dt>Terms</dt><dd>{{ $order->payment_mode === 'credit' ? $order->credit_days . ' days credit' : 'Cash' }}</dd>
                </dl>
            </div></div>
            <div class="card">
                <div class="card-header"><h2 class="card-title">Deliveries</h2></div>
                @if ($order->deliveries->isEmpty())<div class="empty">Nothing delivered yet.</div>@else
                    <ul class="activity-list">@foreach ($order->deliveries as $d)
                        <li><span class="activity-text strong">{{ $d->number }}</span><span class="muted small">{{ $d->delivery_date?->format('d/m/Y') }}@if ($d->received_by) · received by {{ $d->received_by }}@endif</span></li>
                    @endforeach</ul>
                @endif
            </div>
            <div class="card">
                <div class="card-header"><h2 class="card-title">Invoices</h2></div>
                @if ($invoices->isEmpty())<div class="empty">Not invoiced yet.</div>@else
                    <ul class="activity-list">@foreach ($invoices as $inv)
                        <li><a href="{{ route('portal.invoices.pdf', $inv->id) }}" target="_blank" class="activity-text strong">{{ $inv->number }}</a> {!! $inv->statusBadge() !!}
                            <span class="muted small">{{ format_money($inv->total) }}@if ((float) $inv->balance > 0) · {{ format_money($inv->balance) }} due @endif</span></li>
                    @endforeach</ul>
                @endif
            </div>
        </div>
    </div>
@endsection
