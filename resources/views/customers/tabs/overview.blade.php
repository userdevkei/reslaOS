<div class="grid grid-stats">
    @foreach ([
        ['Open quotations', $stats['quotes_open'], 'file-text'],
        ['Open orders', $stats['orders_open'], 'box'],
        ['Ordered (12 months)', 'KES ' . number_format($stats['ordered_12m'], 0), 'activity'],
        ['Quote win rate', $stats['win_rate'] !== null ? $stats['win_rate'] . '%' : '—', 'check'],
    ] as [$label, $value, $icon])
        <div class="card stat"><div class="stat-icon"><x-icon :name="$icon"/></div><div><div class="stat-label">{{ $label }}</div><div class="stat-value">{{ $value }}</div></div></div>
    @endforeach
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Recent quotations</h2>@can('quotations.view')<a href="{{ route('quotations.index') }}" class="btn btn-ghost btn-sm">All</a>@endcan</div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-searching="false" data-order='[]'>
            <thead><tr><th>Quotation</th><th>Date</th><th>Valid until</th><th data-class="text-end">Total (KES)</th><th>Status</th></tr></thead>
            <tbody>
            @foreach ($quotes as $q)
                <tr>
                    <td><a href="{{ route('quotations.show', $q) }}" class="sku-link">{{ $q->reference() }}</a></td>
                    <td data-order="{{ $q->quote_date->timestamp }}">{{ $q->quote_date->format('d M Y') }}</td>
                    <td data-order="{{ $q->valid_until->timestamp }}">{{ $q->valid_until->format('d M Y') }}</td>
                    <td>{{ number_format((float) $q->total, 2) }}</td>
                    <td>{!! $q->statusBadge() !!}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Recent orders</h2></div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-searching="false" data-order='[]'>
            <thead><tr><th>Order</th><th>Date</th><th data-class="text-end">Total (KES)</th><th>Status</th><th>Fulfilment</th></tr></thead>
            <tbody>
            @foreach ($orders as $o)
                <tr>
                    <td><a href="{{ route('orders.show', $o) }}" class="sku-link">{{ $o->number }}</a></td>
                    <td data-order="{{ $o->order_date->timestamp }}">{{ $o->order_date->format('d M Y') }}</td>
                    <td>{{ number_format((float) $o->total, 2) }}</td>
                    <td>{!! $o->statusBadge() !!}</td>
                    <td>{!! $o->fulfilmentBadge() !!}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

@if ($notes->isNotEmpty())
    <div class="card">
        <div class="card-header"><h2 class="card-title">Latest notes</h2><a href="{{ route('customers.show', [$customer, 'timeline']) }}" class="btn btn-ghost btn-sm">Timeline</a></div>
        <div class="card-body stack-sm">
            @foreach ($notes as $n)
                <div><span class="badge">{{ config("sales.note_kinds.{$n->kind}", $n->kind) }}</span> {{ \Illuminate\Support\Str::limit($n->body, 160) }}
                    <div class="muted small">{{ $n->author?->name }} · {{ local_datetime($n->created_at) }}</div></div>
            @endforeach
        </div>
    </div>
@endif
