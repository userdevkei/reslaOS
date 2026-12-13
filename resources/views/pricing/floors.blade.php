@extends('layouts.app')
@section('title', 'Price floors')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('pricing.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to pricing</a>
            <h1>Price floors</h1>
            <p>The lowest net price (excl. VAT) a quotation may carry without approval from someone allowed to sell below floor. The most specific rule wins: product, then category, then all products; a branch rule beats an all-branch rule.
                With no rule, the floor is cost + {{ config('sales.default_min_margin_percent') ?? '—' }}%.</p>
        </div>
    </div>

    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <div class="card">
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-order='[]'>
                <thead><tr><th>#</th><th>Applies to</th><th>Branch</th><th>Rule</th><th>Valid</th><th>Lost on price (90d)</th><th>Notes</th><th data-orderable="false" data-searchable="false" data-class="text-end"></th></tr></thead>
                <tbody>
                @foreach ($floors as $f)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td class="strong">{{ $f->scopeLabel() }}</td>
                        <td>{{ $f->branch?->code ?? 'All' }}</td>
                        <td>{{ $f->ruleLabel() }}</td>
                        <td>{{ $f->valid_from?->format('d M Y') ?? 'Always' }} → {{ $f->valid_to?->format('d M Y') ?? 'open' }}</td>
                        @php $sig = $f->product_id ? ($lostDemand[$f->product_id] ?? null) : null; @endphp
                        <td class="small">@if ($sig && $sig->price_gap_count)<span class="badge badge-warning">×{{ $sig->price_gap_count }}</span>@if ($sig->avg_gap_pct !== null) we were {{ abs($sig->avg_gap_pct) }}% {{ $sig->avg_gap_pct >= 0 ? 'dearer' : 'cheaper' }}@endif @else<span class="muted">—</span>@endif</td>
                        <td class="cell-wrap small">{{ $f->notes }}</td>
                        <td>@can('pricing.manage')
                            <form method="POST" action="{{ route('pricing.floors.destroy', $f) }}" data-confirm="Remove this floor rule?" data-confirm-button="Remove" class="actions">
                                @csrf @method('DELETE')<button type="submit" class="btn btn-ghost-danger btn-sm" aria-label="Remove"><x-icon name="trash"/></button>
                            </form>
                        @endcan</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @can('pricing.manage')
        <form method="POST" action="{{ route('pricing.floors.store') }}" class="card" data-loading novalidate>
            @csrf
            <div class="card-header"><h2 class="card-title">New floor rule</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    @include('partials.forms.select', ['name' => 'scope', 'label' => 'Applies to', 'options' => ['product' => 'One product', 'category' => 'A category', 'all' => 'All products'], 'value' => 'category', 'required' => true])
                    <div class="form-group" data-show-if="scope:product">
                        <label class="label" for="fl_product">Product</label>
                        <select id="fl_product" name="product_id" data-remote="{{ route('products.search') }}" data-placeholder="SKU, OEM no. or name…"><option value="">SKU, OEM no. or name…</option></select>
                        @error('product_id')<span class="error">{{ $message }}</span>@enderror
                    </div>
                    @include('partials.forms.select', ['name' => 'category_id', 'label' => 'Category', 'options' => $categories, 'empty' => 'Choose…', 'showIf' => 'scope:category'])
                    @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'Branch', 'options' => $branches, 'empty' => 'All branches'])
                    @include('partials.forms.field', ['name' => 'min_margin_percent', 'label' => 'Minimum margin over cost (%)', 'type' => 'number', 'step' => '0.01', 'placeholder' => '15'])
                    @include('partials.forms.field', ['name' => 'floor_price', 'label' => 'or fixed minimum price (KES)', 'type' => 'number', 'step' => '0.01', 'hint' => 'If both are set, the higher one applies.'])
                    @include('partials.forms.field', ['name' => 'valid_from', 'label' => 'Valid from', 'type' => 'date'])
                    @include('partials.forms.field', ['name' => 'valid_to', 'label' => 'Valid to', 'type' => 'date'])
                    @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'maxlength' => 255, 'full' => true])
                </div>
            </div>
            <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="plus"/> Save rule</button></div>
        </form>
    @endcan
@endsection
