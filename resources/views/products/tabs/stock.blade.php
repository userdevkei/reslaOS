@use('App\Services\Stock\Qty')
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Stock by warehouse</h2>
        <span class="muted small">
            Avg cost KES {{ number_format((float) ($cost?->avg_cost ?? 0), 2) }}
            @if ($cost?->last_cost) · last received at {{ number_format((float) $cost->last_cost, 2) }}@endif
            · value KES {{ number_format((float) ($cost?->value ?? 0), 2) }}
        </span>
    </div>
    @if ($availability->isEmpty())
        <div class="empty">No stock movements yet. Stock arrives through goods received (against an LPO), opening stock or transfers.</div>
    @else
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-searching="false">
                <thead>
                    <tr><th>Warehouse</th>@foreach ($states as $k => $label)<th data-class="text-end">{{ $label }}</th>@endforeach<th data-class="text-end">On hand</th></tr>
                </thead>
                <tbody>
                @foreach ($availability as $row)
                    <tr>
                        <td class="strong">{{ $row['warehouse']->code }}<div class="muted small">{{ $row['warehouse']->name }}</div></td>
                        @foreach ($states as $k => $label)
                            @php $v = $row['states'][$k] ?? 0; @endphp
                            <td class="text-end {{ $v == 0 ? 'muted' : ($k === 'available' ? 'strong' : '') }} {{ $v < 0 ? 'text-danger' : '' }}">{{ Qty::show($v) }}</td>
                        @endforeach
                        <td class="text-end strong">{{ Qty::show($row['on_hand']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer-bar">
            <a href="{{ route('stock.reports.show', ['stock-card', 'product' => $product->id]) }}" class="btn btn-secondary btn-sm"><x-icon name="file-text"/> Stock card</a>
            <a href="{{ route('stock.ledger', ['product' => $product->id]) }}" class="btn btn-secondary btn-sm"><x-icon name="activity"/> Full ledger</a>
            @if ($product->reorder_level !== null)<span class="muted small">Reorder level {{ Qty::show($product->reorder_level) }}{{ $product->reorder_qty ? ' · reorder qty ' . Qty::show($product->reorder_qty) : '' }}</span>@endif
        </div>
    @endif
</div>

@if ($onOrder->isNotEmpty())
    <div class="card">
        <div class="card-header"><h2 class="card-title">On order</h2></div>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-searching="false">
                <thead><tr><th>LPO</th><th>Status</th><th>Expected</th><th data-class="text-end">Outstanding</th></tr></thead>
                <tbody>
                @foreach ($onOrder as $l)
                    <tr>
                        <td><a href="{{ route('purchase-orders.show', $l->purchase_order_id) }}" class="sku-link">{{ $l->order->number }}</a></td>
                        <td>{!! $l->order->statusBadge() !!}</td>
                        <td>{{ $l->order->expected_date?->format('d M Y') ?? '—' }}</td>
                        <td class="text-end">{{ Qty::show($l->outstanding()) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@if ($reservations->isNotEmpty())
    <div class="card">
        <div class="card-header"><h2 class="card-title">Active reservations</h2></div>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-searching="false">
                <thead><tr><th>Reservation</th><th>Warehouse</th><th data-class="text-end">Open</th><th>For</th><th>Expires</th></tr></thead>
                <tbody>
                @foreach ($reservations as $r)
                    <tr>
                        <td class="mono">{{ $r->number }}<div class="muted small">{{ $r->creator?->name ?? 'API' }}</div></td>
                        <td>{{ $r->warehouse?->code }}</td>
                        <td class="text-end">{{ Qty::show($r->open()) }}</td>
                        <td>{{ \App\Models\StockReservation::SOURCES[$r->source_type] ?? $r->source_type }} {{ $r->source_reference }}<div class="muted small">{{ $r->customer_name }}</div></td>
                        <td>{{ $r->expires_at ? local_datetime($r->expires_at) : 'Never' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<div class="card">
    <div class="card-header"><h2 class="card-title">Recent movements</h2><span class="muted small">Last 25</span></div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"desc"]]' data-searching="false">
            <thead><tr><th>Seq</th><th>Date</th><th>Movement</th><th>Where</th><th data-class="text-end">Qty</th><th data-class="text-end">Unit cost</th><th>Reference</th></tr></thead>
            <tbody>
            @foreach ($recentMoves as $m)
                <tr>
                    <td class="mono muted" data-order="{{ $m->seq }}">{{ $m->seq }}</td>
                    <td data-order="{{ $m->occurred_on->timestamp }}">{{ $m->occurred_on->format('d M Y') }}</td>
                    <td>{!! $m->typeBadge() !!}</td>
                    <td>{{ $m->warehouse?->code }}{{ $m->bin ? ' · ' . $m->bin->code : '' }}{{ $m->lot ? ' · ' . $m->lot : '' }} <span class="muted small">{{ $states[$m->state] ?? $m->state }}</span></td>
                    <td class="text-end {{ (float) $m->quantity < 0 ? 'text-danger' : 'text-success' }}">{{ (float) $m->quantity > 0 ? '+' : '' }}{{ Qty::show($m->quantity) }}</td>
                    <td class="text-end">{{ number_format((float) $m->unit_cost, 2) }}</td>
                    <td>@if ($m->source_type === 'stock_document')<a href="{{ route('stock.documents.show', $m->source_id) }}" class="sku-link">{{ $m->reference }}</a>@else<span class="mono">{{ $m->reference }}</span>@endif
                        <div class="muted small">{{ $m->user?->name ?? 'System' }}</div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

{{-- RC-27 lost demand (90 days) + FR-12 open holds --}}
<div class="card">
    <div class="card-header"><h2 class="card-title">Demand turned away — last 90 days</h2>
        @can('lost_sales.view')<a href="{{ route('lost-sales.index', ['product' => $product->id]) }}" class="btn btn-sm">Lost sales</a>@endcan</div>
    @if ($lostDemand->isEmpty())
        <div class="empty">No lost sales recorded for this part.</div>
    @else
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
            <thead><tr><th>#</th><th>Reason</th><th class="text-end">Times</th><th class="text-end">Qty</th><th class="text-end">Value (KES)</th><th>Price signal</th></tr></thead>
            <tbody>@foreach ($lostDemand as $d)
                @php $gap = $d->comp && $d->ours ? round(((float) $d->ours - (float) $d->comp) / (float) $d->ours * 100, 1) : null; @endphp
                <tr><td>{{ $loop->iteration }}</td><td>{{ config("crm.lost_sales.reasons.{$d->reason}", $d->reason) }}</td><td class="text-end">{{ $d->cnt }}</td>
                    <td class="text-end">{{ Qty::show($d->qty) }}</td><td class="text-end">{{ number_format((float) $d->value, 2) }}</td>
                    <td>@if ($gap !== null)<span class="badge {{ $gap > 10 ? 'badge-danger' : ($gap > 0 ? 'badge-warning' : '') }}">We are {{ abs($gap) }}% {{ $gap >= 0 ? 'dearer' : 'cheaper' }}</span>@else — @endif</td></tr>
            @endforeach</tbody>
            <tfoot><tr><td></td><td class="strong">Total</td><td class="text-end">{{ $lostDemand->sum('cnt') }}</td><td class="text-end strong">{{ Qty::show($lostDemand->sum('qty')) }}</td><td class="text-end">{{ number_format((float) $lostDemand->sum('value'), 2) }}</td><td></td></tr></tfoot>
        </table></div>
    @endif
</div>
@if ($holds->isNotEmpty())
    <div class="card"><div class="card-header"><h2 class="card-title">On hold (quarantine)</h2><a href="{{ route('stock-holds.index') }}" class="btn btn-sm">Holds</a></div>
        <div class="card-body small">@foreach ($holds as $h)<div>{{ $h->number }} · {{ $h->warehouse?->code }} · {{ Qty::show($h->quantity) }} · {{ \App\Models\StockHold::REASONS[$h->reason] }} · review by {{ $h->review_by->format('d M Y') }} {!! $h->statusBadge() !!}</div>@endforeach</div></div>
@endif
