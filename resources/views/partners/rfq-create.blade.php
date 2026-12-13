@extends('layouts.app')
@section('title', 'New RFQ')

@section('content')
    @php $p = $line?->product ?? $lost?->product ?? $product; @endphp
    <div class="page-header">
        <div>
            <a href="{{ route('partners.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to partners</a>
            <h1>New request for quotation</h1>
            <p>@if ($line)For {{ $line->order->number }} line {{ $line->line_no }} (backorder). @elseif ($lost)From a lost sale on {{ $lost->occurred_at->format('d M') }}. @endif Next: invite partners and record their offers.</p>
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    <form method="POST" action="{{ route('partners.rfqs.store') }}" class="card form-narrow" data-loading novalidate>
        @csrf
        <input type="hidden" name="sales_order_line_id" value="{{ $line?->id }}"><input type="hidden" name="lost_sale_id" value="{{ $lost?->id }}">
        <div class="card-body"><div class="form-grid">
            <div class="form-group span-2"><label class="label" for="rfq_product">Product</label>
                <select id="rfq_product" name="product_id" data-remote="{{ route('products.search') }}" data-placeholder="SKU, OEM no. or name…">
                    @if ($p)<option value="{{ $p->id }}" selected>{{ $p->sku }} — {{ $p->name }}</option>@else<option value="">SKU, OEM no. or name…</option>@endif</select>
                <span class="hint">Leave empty for a part not in the catalogue (add it before awarding).</span></div>
            @include('partials.forms.field', ['name' => 'part_number', 'label' => 'Part number', 'maxlength' => 60, 'value' => $p?->oem_number ?? $lost?->part_number])
            @include('partials.forms.field', ['name' => 'description', 'label' => 'Description', 'maxlength' => 255, 'value' => $p?->name ?? $lost?->description])
            @include('partials.forms.field', ['name' => 'quantity', 'label' => 'Quantity', 'type' => 'number', 'required' => true, 'value' => $line ? $line->backordered() : ($lost ? (float) $lost->quantity : 1)])
            @include('partials.forms.field', ['name' => 'needed_by', 'label' => 'Needed by', 'type' => 'date', 'value' => $line?->order?->required_date?->toDateString()])
            @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'For branch', 'options' => $branches, 'value' => $line?->order?->branch_id ?? $lost?->branch_id, 'empty' => 'Not set'])
        </div></div>
        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="check"/> Open RFQ</button></div>
    </form>
@endsection
