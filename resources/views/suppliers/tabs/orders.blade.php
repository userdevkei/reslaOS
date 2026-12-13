<div class="card">
    <div class="card-header"><h2 class="card-title">LPOs</h2><span class="muted small">Latest 200</span></div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"desc"]]'>
            <thead><tr><th>LPO</th><th>Date</th><th>Expected</th><th data-class="text-end">Total</th><th>Status</th></tr></thead>
            <tbody>
            @foreach ($orders as $po)
                <tr>
                    <td><a href="{{ route('purchase-orders.show', $po) }}" class="sku-link">{{ $po->number }}</a></td>
                    <td data-order="{{ $po->order_date->timestamp }}">{{ $po->order_date->format('d M Y') }}</td>
                    <td data-order="{{ $po->expected_date?->timestamp ?? 0 }}">{{ $po->expected_date?->format('d M Y') ?? '—' }}</td>
                    <td data-order="{{ $po->total_base }}">{{ $po->currency }} {{ number_format((float) $po->total, 2) }}</td>
                    <td>{!! $po->statusBadge() !!}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Goods received</h2><span class="muted small">Latest 200</span></div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"desc"]]'>
            <thead><tr><th>GRN</th><th>Date</th><th>LPO</th><th>Delivery note</th><th data-class="text-end">Value (KES)</th><th>Status</th></tr></thead>
            <tbody>
            @foreach ($receipts as $grn)
                <tr>
                    <td><a href="{{ route('stock.documents.show', $grn) }}" class="sku-link">{{ $grn->number }}</a></td>
                    <td data-order="{{ $grn->document_date->timestamp }}">{{ $grn->document_date->format('d M Y') }}</td>
                    <td>{{ $grn->purchaseOrder?->number ?? '—' }}</td>
                    <td>{{ $grn->reference ?? '—' }}</td>
                    <td data-order="{{ $grn->value }}">{{ number_format((float) $grn->value, 2) }}</td>
                    <td>{!! $grn->statusBadge() !!}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
