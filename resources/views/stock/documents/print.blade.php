@use('App\Services\Stock\Qty')
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $doc->number }}</title>
    <style>
        body{font:13px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#111;margin:24px}
        h1{font-size:19px;margin:0}.muted{color:#555}.right{text-align:right}.mono{font-family:ui-monospace,Consolas,monospace}
        .head{display:flex;justify-content:space-between;gap:24px;margin-bottom:16px;border-bottom:2px solid #111;padding-bottom:12px}
        table{width:100%;border-collapse:collapse;margin-top:12px}
        th,td{border-bottom:1px solid #ccc;padding:6px 8px;text-align:left;vertical-align:top}
        th{background:#f3f4f6;font-size:12px;text-transform:uppercase}
        .sign{margin-top:48px;display:grid;grid-template-columns:repeat(3,1fr);gap:36px}.sign div{border-top:1px solid #111;padding-top:6px}
        .blank{display:inline-block;min-width:70px;border-bottom:1px solid #999}
        @media print{.noprint{display:none}body{margin:0}}
    </style>
</head>
<body>
    <p class="noprint"><button onclick="window.print()">Print</button></p>
    <div class="head">
        <div>@include('partials.print-org')</div>
        <div class="right">
            <h1>{{ strtoupper($cfg['singular']) }}</h1>
            <div class="mono">{{ $doc->number }}</div>
            <div>Date: {{ $doc->document_date->format('d M Y') }}</div>
            <div>Status: {{ \App\Models\StockDocument::STATUSES[$doc->status][0] ?? $doc->status }}</div>
            @if ($doc->reference)<div>Ref: {{ $doc->reference }}</div>@endif
        </div>
    </div>
    <div>
        @if ($doc->type === 'transfer')
            <strong>From</strong> {{ $doc->warehouse->code }} — {{ $doc->warehouse->name }} &nbsp; <strong>To</strong> {{ $doc->toWarehouse->code }} — {{ $doc->toWarehouse->name }}
        @elseif ($doc->type === 'receipt')
            <strong>Supplier</strong> {{ $doc->supplier?->name }} &nbsp; <strong>Into</strong> {{ $doc->warehouse->code }} &nbsp; @if ($doc->purchaseOrder)<strong>LPO</strong> {{ $doc->purchaseOrder->number }}@endif
        @else
            <strong>Warehouse</strong> {{ $doc->warehouse->code }} — {{ $doc->warehouse->name }}
            @if ($doc->reason) &nbsp; <strong>Reason</strong> {{ config('inventory.adjustment_reasons.' . $doc->reason) ?? config('inventory.issue_reasons.' . $doc->reason) ?? $doc->reason }}@endif
        @endif
    </div>
    <table>
        <thead>
            <tr>
                <th>#</th><th>Part</th><th>Bin</th><th>Batch / serial</th>
                @if ($doc->type === 'count')<th class="right">Counted</th>@else<th class="right">Qty</th>@endif
                @if ($doc->type === 'transfer')<th>To bin</th><th class="right">Received</th>@endif
                @if (in_array($doc->type, ['receipt', 'opening'], true))<th class="right">Unit cost</th>@endif
            </tr>
        </thead>
        <tbody>
        @foreach ($doc->lines as $line)
            <tr>
                <td>{{ $line->line_no }}</td>
                <td><span class="mono">{{ $line->product->sku }}</span><br>{{ $line->product->name }}</td>
                <td class="mono">{{ $line->bin?->code }}</td>
                <td class="mono">{{ $line->lot }}</td>
                @if ($doc->type === 'count')
                    <td class="right">{!! $doc->blind || $line->counted_quantity === null ? '<span class="blank"></span>' : e(Qty::show($line->counted_quantity)) !!}</td>
                @else
                    <td class="right">{{ Qty::show($line->quantity) }} {{ $line->product->baseUnit?->code }}</td>
                @endif
                @if ($doc->type === 'transfer')
                    <td class="mono">{{ $line->toBin?->code }}</td>
                    <td class="right">{!! $line->received_quantity === null ? '<span class="blank"></span>' : e(Qty::show($line->received_quantity)) !!}</td>
                @endif
                @if (in_array($doc->type, ['receipt', 'opening'], true))<td class="right">{{ $line->unit_cost !== null ? number_format((float) $line->unit_cost, 2) : '' }}</td>@endif
            </tr>
        @endforeach
        </tbody>
    </table>
    @if ($doc->notes)<p style="white-space:pre-line">{{ $doc->notes }}</p>@endif
    <div class="sign">
        <div>Prepared: {{ $doc->creator?->name }}</div>
        <div>{{ $doc->type === 'transfer' ? 'Dispatched' : ($doc->approved_at ? 'Approved' : 'Posted') }}: {{ ($doc->approver ?? $doc->poster)?->name }}</div>
        <div>{{ $doc->type === 'transfer' ? 'Received' : 'Checked' }}: {{ $doc->receiver?->name }}</div>
    </div>
</body>
</html>
