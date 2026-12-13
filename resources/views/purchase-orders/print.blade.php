<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $po->number }}</title>
    <style>
        body{font:13px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#111;margin:24px}
        h1{font-size:20px;margin:0}
        .head{display:flex;justify-content:space-between;gap:24px;margin-bottom:18px;border-bottom:2px solid #111;padding-bottom:12px}
        .muted{color:#555}.right{text-align:right}.mono{font-family:ui-monospace,Consolas,monospace}
        table{width:100%;border-collapse:collapse;margin-top:12px}
        th,td{border-bottom:1px solid #ccc;padding:6px 8px;text-align:left;vertical-align:top}
        th{background:#f3f4f6;font-size:12px;text-transform:uppercase}
        .grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}
        .totals td{border:0}.sign{margin-top:48px;display:grid;grid-template-columns:1fr 1fr;gap:48px}
        .sign div{border-top:1px solid #111;padding-top:6px}
        @media print{.noprint{display:none}body{margin:0}}
    </style>
</head>
<body>
    <p class="noprint"><button onclick="window.print()">Print</button></p>
    <div class="head">
        <div>
            @include('partials.print-org')
        </div>
        <div class="right">
            <h1>LOCAL PURCHASE ORDER</h1>
            <div class="mono">{{ $po->number }}</div>
            <div>Date: {{ $po->order_date->format('d M Y') }}</div>
            @if ($po->expected_date)<div>Delivery by: {{ $po->expected_date->format('d M Y') }}</div>@endif
            @if ($po->status !== 'approved' && ! in_array($po->status, ['partially_received', 'received', 'closed'], true))<div style="color:#b91c1c;font-weight:700">NOT APPROVED — {{ strtoupper(\App\Models\PurchaseOrder::STATUSES[$po->status][0]) }}</div>@endif
        </div>
    </div>
    <div class="grid">
        <div><strong>Supplier</strong><br>{{ $po->supplier->name }}<br>
            @if ($po->supplier->kra_pin)PIN {{ $po->supplier->kra_pin }}<br>@endif
            {{ $po->supplier->address }}<br>{{ $po->supplier->phone }} {{ $po->supplier->email }}</div>
        <div><strong>Deliver to</strong><br>{{ $po->warehouse->name }} ({{ $po->warehouse->code }})<br>{{ $po->warehouse->branch?->name }}<br>{{ $po->warehouse->branch?->address }}
            @if ($po->supplier_reference)<br>Your ref: {{ $po->supplier_reference }}@endif</div>
    </div>
    <table>
        <thead><tr><th>#</th><th>Part no.</th><th>Description</th><th class="right">Qty</th><th class="right">Unit price</th><th class="right">Disc.</th><th class="right">VAT</th><th class="right">Amount</th></tr></thead>
        <tbody>
        @foreach ($po->lines as $l)
            <tr>
                <td>{{ $l->line_no }}</td>
                <td class="mono">{{ $l->product->oem_number ?: $l->product->sku }}</td>
                <td>{{ $l->product->name }}@if ($l->description)<br><span class="muted">{{ $l->description }}</span>@endif</td>
                <td class="right">{{ \App\Services\Stock\Qty::show($l->quantity) }} {{ $l->product->baseUnit?->code }}</td>
                <td class="right">{{ number_format((float) $l->unit_price, 2) }}</td>
                <td class="right">{{ (float) $l->discount_percent ? \App\Services\Stock\Qty::show($l->discount_percent) . '%' : '' }}</td>
                <td class="right">{{ \App\Services\Stock\Qty::show($l->tax_rate) }}%</td>
                <td class="right">{{ number_format((float) $l->line_total, 2) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <table class="totals" style="width:320px;margin-left:auto">
        <tr><td>Subtotal</td><td class="right">{{ $po->currency }} {{ number_format((float) $po->subtotal, 2) }}</td></tr>
        <tr><td>VAT</td><td class="right">{{ number_format((float) $po->tax_total, 2) }}</td></tr>
        <tr><td><strong>Total</strong></td><td class="right"><strong>{{ $po->currency }} {{ number_format((float) $po->total, 2) }}</strong></td></tr>
    </table>
    @if ($po->terms)<p><strong>Terms:</strong> {{ $po->terms }}</p>@endif
    @if ($po->notes)<p>{{ $po->notes }}</p>@endif
    <div class="sign">
        <div>Prepared by: {{ $po->creator?->name }}</div>
        <div>Approved by: {{ $po->approver?->name ?? '________________' }} {{ $po->approved_at ? '· ' . $po->approved_at->format('d M Y') : '' }}</div>
    </div>
</body>
</html>
