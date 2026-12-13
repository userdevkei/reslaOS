@extends('layouts.app')
@section('title', 'New ' . strtolower($cfg['singular']))

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('stock.documents.index', $type) }}" class="back-link"><x-icon name="arrow-left"/> Back to {{ strtolower($cfg['plural']) }}</a>
            <h1>New {{ strtolower($cfg['singular']) }}{{ $type === 'receipt' ? ' (no LPO)' : '' }}</h1>
            <p>{{ $cfg['description'] }}</p>
        </div>
    </div>

    <form method="POST" action="{{ route('stock.documents.store', $type) }}" class="stack form-narrow" data-loading novalidate>
        @csrf
        <div class="card">
            <div class="card-header"><h2 class="card-title">Details</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    @php $whOptions = $warehouses->mapWithKeys(fn ($w) => [$w->id => $w->code . ' — ' . $w->name . ($w->uses_bins ? ' · bins' : '')]); @endphp
                    @include('partials.forms.select', ['name' => 'warehouse_id', 'label' => match ($type) { 'transfer' => 'From warehouse', 'receipt' => 'Receiving warehouse', 'count' => 'Warehouse to count', default => 'Warehouse' },
                        'required' => true, 'empty' => 'Choose…', 'options' => $whOptions])
                    @if ($type === 'transfer')
                        @include('partials.forms.select', ['name' => 'to_warehouse_id', 'label' => 'To warehouse', 'required' => true, 'empty' => 'Choose…', 'options' => $whOptions])
                    @endif
                    @if ($type === 'receipt')
                        @include('partials.forms.select', ['name' => 'supplier_id', 'label' => 'Supplier', 'required' => true, 'empty' => 'Choose…', 'options' => $suppliers, 'attrs' => 'data-search'])
                    @endif
                    @include('partials.forms.field', ['name' => 'document_date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'value' => now()->toDateString()])
                    @if ($type === 'adjustment')
                        @include('partials.forms.select', ['name' => 'reason', 'label' => 'Reason', 'required' => true, 'empty' => 'Choose…', 'options' => config('inventory.adjustment_reasons')])
                    @elseif ($type === 'issue')
                        @include('partials.forms.select', ['name' => 'reason', 'label' => 'Issued for', 'required' => true, 'empty' => 'Choose…', 'options' => config('inventory.issue_reasons')])
                    @endif
                    @include('partials.forms.field', ['name' => 'reference', 'label' => match ($type) { 'receipt' => 'Supplier delivery note / invoice no.', 'issue' => 'Job card / requisition no.', 'transfer' => 'Request / waybill no.', default => 'Reference' }, 'maxlength' => 60])
                    @if ($type === 'count')
                        <div class="span-2">@include('partials.forms.switch', ['name' => 'blind', 'label' => 'Blind count', 'checked' => true, 'hint' => 'Counters do not see system quantities (recommended).'])</div>
                    @endif
                    @include('partials.forms.field', ['name' => 'notes', 'label' => $type === 'receipt' ? 'Why is there no LPO?' : 'Notes', 'type' => 'textarea', 'full' => true, 'maxlength' => 2000, 'required' => $type === 'receipt'])
                </div>
            </div>
        </div>
        <div class="form-actions">
            <a href="{{ route('stock.documents.index', $type) }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary" data-loading-text="Creating…"><x-icon name="check"/> Create</button>
        </div>
    </form>
@endsection
