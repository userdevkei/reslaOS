<div class="card">
    <div class="card-header"><h2 class="card-title">Customer-specific prices</h2>
        <span class="muted small">Contract / tender prices (excl. VAT). They beat the {{ $customer->priceList?->name ?? 'default' }} list while valid.</span></div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable>
            <thead><tr><th>Product</th><th data-class="text-end">Price (KES)</th><th>Valid</th><th>Reference</th><th data-orderable="false" data-searchable="false" data-class="text-end"></th></tr></thead>
            <tbody>
            @foreach ($prices as $p)
                @php $live = (! $p->valid_from || $p->valid_from->lte(today())) && (! $p->valid_to || $p->valid_to->gte(today())); @endphp
                <tr class="{{ $live ? '' : 'row-muted' }}">
                    <td><a href="{{ route('products.show', $p->product_id) }}" class="sku-link">{{ $p->product?->sku }}</a><div class="muted small">{{ $p->product?->name }}</div></td>
                    <td class="strong">{{ number_format((float) $p->price, 2) }}</td>
                    <td>{{ $p->valid_from?->format('d M Y') ?? 'Always' }} → {{ $p->valid_to?->format('d M Y') ?? 'open' }}</td>
                    <td>{{ $p->reference ?? '—' }}</td>
                    <td>@can('pricing.manage')
                        <form method="POST" action="{{ route('customers.prices.destroy', [$customer, $p]) }}" data-confirm="Remove this price?" data-confirm-button="Remove" class="actions">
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
    <form method="POST" action="{{ route('customers.prices.store', $customer) }}" class="card" data-loading novalidate>
        @csrf
        <div class="card-header"><h2 class="card-title">Add a customer price</h2></div>
        <div class="card-body">
            <div class="form-grid">
                <div class="form-group span-2">
                    <label class="label" for="cp_product">Product <span class="req">*</span></label>
                    <select id="cp_product" name="product_id" data-remote="{{ route('products.search') }}" data-placeholder="SKU, OEM no. or name…"><option value="">SKU, OEM no. or name…</option></select>
                    @error('product_id')<span class="error">{{ $message }}</span>@enderror
                </div>
                @include('partials.forms.field', ['name' => 'price', 'label' => 'Price excl. VAT (KES)', 'type' => 'number', 'step' => '0.01', 'required' => true])
                @include('partials.forms.field', ['name' => 'reference', 'label' => 'Contract / tender ref.', 'maxlength' => 80])
                @include('partials.forms.field', ['name' => 'valid_from', 'label' => 'Valid from', 'type' => 'date'])
                @include('partials.forms.field', ['name' => 'valid_to', 'label' => 'Valid to', 'type' => 'date'])
            </div>
        </div>
        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="plus"/> Save price</button></div>
    </form>
@endcan
