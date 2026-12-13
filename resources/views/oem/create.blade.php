@extends('layouts.app')
@section('title', 'Build distributor order')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('oem.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to Isuzu EA orders</a>
            <h1>Build a distributor order</h1>
            <p>Suggested from customer back-orders and items below their reorder level at the chosen warehouse (stock on hand + open LPOs). Tick what to order; quantities can be changed.</p>
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <form method="GET" class="card"><div class="filters-inline">
        @include('partials.forms.select', ['name' => 'warehouse_id', 'label' => 'For warehouse', 'options' => $warehouses, 'value' => $warehouse?->id, 'attrs' => 'onchange="this.form.submit()"'])
    </div></form>

    @if ($distributors->isEmpty())
        <div class="notice notice-warning"><x-icon name="alert"/><span>No approved supplier of type "OEM distributor". Onboard Isuzu East Africa under Suppliers (type OEM distributor) first.</span></div>
    @endif

    <form method="POST" action="{{ route('oem.store') }}" class="stack" data-loading novalidate>
        @csrf
        <input type="hidden" name="warehouse_id" value="{{ $warehouse?->id }}">
        <div class="card"><div class="card-body"><div class="form-grid">
            @include('partials.forms.select', ['name' => 'supplier_id', 'label' => 'Distributor', 'options' => $distributors->pluck('name', 'id'), 'required' => true])
            @include('partials.forms.select', ['name' => 'order_type', 'label' => 'Order type', 'options' => config('crm.oem.order_types'), 'value' => 'stock', 'required' => true])
            @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes to the distributor', 'maxlength' => 1000, 'full' => true])
        </div></div></div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">Suggested lines ({{ $rows->count() }})</h2>
                <label class="check small"><input type="checkbox" data-check-all="[data-pick]"> Tick all</label></div>
            <div class="dt-wrap">
                <table class="table table-striped table-sm fs-sm">
                    <thead><tr><th></th><th>Part</th><th>Why</th><th>Customer</th><th class="text-end" style="width:130px">Quantity</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $i => $r)
                        <tr>
                            <td><input type="hidden" name="lines[{{ $i }}][pick]" value="0"><input type="checkbox" name="lines[{{ $i }}][pick]" value="1" data-pick @checked($r['sales_order_line_id']) aria-label="Order {{ $r['product']->sku }}"></td>
                            <td><span class="sku-link">{{ $r['product']->sku }}</span> {{ $r['product']->name }}<div class="muted small mono">{{ $r['product']->oem_number }}</div>
                                <input type="hidden" name="lines[{{ $i }}][product_id]" value="{{ $r['product']->id }}">
                                <input type="hidden" name="lines[{{ $i }}][sales_order_line_id]" value="{{ $r['sales_order_line_id'] }}"></td>
                            <td class="small">{{ $r['reason'] }}</td>
                            <td class="small">{{ $r['customer'] ?? '—' }}</td>
                            <td><input type="number" step="any" min="0" name="lines[{{ $i }}][quantity]" value="{{ $r['qty'] }}" class="input input-sm" aria-label="Quantity"></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted">Nothing to suggest for this warehouse: no customer back-orders and nothing below its reorder level. Use a normal LPO for other items.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="form-actions"><button type="submit" class="btn btn-primary btn-sm" @disabled($distributors->isEmpty() || $rows->isEmpty())><x-icon name="file-text"/> Create draft LPO</button></div>
    </form>
@endsection

@push('scripts')
<script>
    document.addEventListener('change', function (e) {
        if (!e.target.matches('[data-check-all]')) return;
        document.querySelectorAll(e.target.getAttribute('data-check-all')).forEach(function (c) { c.checked = e.target.checked; });
    });
</script>
@endpush
