@extends('pdf.layout')
@use('App\Services\Stock\Qty')

@section('title', strtoupper($cfg['singular']))

@section('number', $doc->number)

@section('meta')
    <tr><td class="k">Date</td><td class="right">{{ $doc->document_date->format('d M Y') }}</td></tr>
    <tr><td class="k">Status</td><td class="right">{{ \App\Models\StockDocument::STATUSES[$doc->status][0] ?? $doc->status }}</td></tr>
    @if ($doc->reference)<tr><td class="k">Reference</td><td class="right">{{ $doc->reference }}</td></tr>@endif
@endsection

@section('content')
@php
    $states = config('inventory.stock_states');
    $reason = $doc->reason ? (config('inventory.adjustment_reasons.' . $doc->reason) ?? config('inventory.issue_reasons.' . $doc->reason) ?? $doc->reason) : null;
    $showCost = in_array($doc->type, ['receipt', 'opening', 'adjustment'], true);
@endphp
<table width="100%">
    <tr>
        @if ($doc->type === 'transfer')
            <td width="49%" class="box"><div class="box-title">From</div><span class="strong">{{ $doc->warehouse->code }}</span> — {{ $doc->warehouse->name }}<br>{{ $doc->warehouse->branch?->name }}</td>
            <td width="2%"></td>
            <td width="49%" class="box"><div class="box-title">To</div><span class="strong">{{ $doc->toWarehouse->code }}</span> — {{ $doc->toWarehouse->name }}<br>{{ $doc->toWarehouse->branch?->name }}</td>
        @elseif ($doc->type === 'receipt')
            <td width="49%" class="box"><div class="box-title">Supplier</div><span class="strong">{{ $doc->supplier?->name }}</span>@if ($doc->purchaseOrder)<br>LPO {{ $doc->purchaseOrder->number }}@else<br>No LPO @endif</td>
            <td width="2%"></td>
            <td width="49%" class="box"><div class="box-title">Received into</div><span class="strong">{{ $doc->warehouse->code }}</span> — {{ $doc->warehouse->name }}<br>{{ $doc->warehouse->branch?->name }}</td>
        @else
            <td width="49%" class="box"><div class="box-title">Warehouse</div><span class="strong">{{ $doc->warehouse->code }}</span> — {{ $doc->warehouse->name }}<br>{{ $doc->warehouse->branch?->name }}</td>
            <td width="2%"></td>
            <td width="49%" class="box"><div class="box-title">{{ $doc->type === 'issue' ? 'Issued for' : ($doc->type === 'count' ? 'Count' : 'Reason') }}</div>
                {{ $reason ?? ($doc->type === 'count' ? ($doc->blind ? 'Blind count' : 'Open count') : '—') }}</td>
        @endif
    </tr>
</table>

<table class="lines">
    <thead>
        <tr>
            <th width="5%">#</th><th>Part</th><th width="10%">Bin</th><th width="15%">Batch / serial</th>
            @if ($doc->type === 'adjustment')<th width="14%">Status</th>@endif
            @if ($doc->type === 'count')
                @unless ($doc->blind)<th width="10%" class="right">System</th>@endunless
                <th width="11%" class="right">Counted</th>
                @unless ($doc->blind)<th width="10%" class="right">Variance</th>@endunless
            @else
                <th width="11%" class="right">Qty</th>
            @endif
            @if ($doc->type === 'transfer')<th width="9%">To bin</th><th width="11%" class="right">Received</th>@endif
            @if ($showCost)<th width="12%" class="right">Unit cost</th>@endif
        </tr>
    </thead>
    <tbody>
    @foreach ($doc->lines as $line)
        <tr class="{{ $loop->even ? 'alt' : '' }}">
            <td>{{ $line->line_no }}</td>
            <td><span class="mono">{{ $line->product->sku }}</span><br>{{ $line->product->name }}@if ($line->notes)<br><span class="muted small">{{ $line->notes }}</span>@endif</td>
            <td class="mono">{{ $line->bin?->code }}</td>
            <td class="mono small">{{ $line->lot }}</td>
            @if ($doc->type === 'adjustment')<td>{{ $line->from_state ? ($states[$line->from_state] ?? $line->from_state) . ' → ' : '' }}{{ $states[$line->state] ?? $line->state }}</td>@endif
            @if ($doc->type === 'count')
                @unless ($doc->blind)<td class="right">{{ Qty::show($line->system_quantity) }}</td>@endunless
                <td class="right {{ $line->counted_quantity === null ? 'blank' : '' }}">{{ $line->counted_quantity === null ? '' : Qty::show($line->counted_quantity) }}</td>
                @unless ($doc->blind)<td class="right">{{ $line->variance() === null ? '' : Qty::show($line->variance()) }}</td>@endunless
            @else
                <td class="right">{{ Qty::show($line->quantity) }} {{ $line->product->baseUnit?->code }}</td>
            @endif
            @if ($doc->type === 'transfer')
                <td class="mono">{{ $line->toBin?->code }}</td>
                <td class="right {{ $line->received_quantity === null ? 'blank' : '' }}">{{ $line->received_quantity === null ? '' : Qty::show($line->received_quantity) }}</td>
            @endif
            @if ($showCost)<td class="right">{{ $line->unit_cost !== null ? number_format((float) $line->unit_cost, 2) : '' }}</td>@endif
        </tr>
    @endforeach
    </tbody>
</table>

@if (in_array($doc->status, ['posted', 'submitted'], true) && $doc->type !== 'transfer')
    <table width="100%" class="totals"><tr><td width="60%"></td><td width="40%"><table width="100%"><tr class="grand"><td>Value (KES)</td><td class="right">{{ number_format((float) $doc->value, 2) }}</td></tr></table></td></tr></table>
@endif
@if ($doc->notes)<p><span class="box-title">Notes</span><br>{!! nl2br(e($doc->notes)) !!}</p>@endif

<table width="100%" class="sign">
    <tr>
        <td width="30%"><div class="line">Prepared<br><span class="strong">{{ $doc->creator?->name }}</span><br><span class="muted small">{{ $doc->created_at?->format('d M Y') }}</span></div></td>
        <td width="5%"></td>
        <td width="30%"><div class="line">{{ $doc->type === 'transfer' ? 'Dispatched' : ($doc->approved_at ? 'Approved' : 'Posted') }}<br><span class="strong">{{ ($doc->type === 'transfer' ? $doc->poster : ($doc->approver ?? $doc->poster))?->name ?? ' ' }}</span><br><span class="muted small">{{ ($doc->approved_at ?? $doc->posted_at)?->format('d M Y') }}</span></div></td>
        <td width="5%"></td>
        <td width="30%"><div class="line">{{ $doc->type === 'transfer' ? 'Received' : ($doc->type === 'receipt' ? 'Delivered by (driver)' : 'Checked') }}<br><span class="strong">{{ $doc->receiver?->name ?? ' ' }}</span><br><span class="muted small">{{ $doc->received_at?->format('d M Y') }}</span></div></td>
    </tr>
</table>
@endsection
