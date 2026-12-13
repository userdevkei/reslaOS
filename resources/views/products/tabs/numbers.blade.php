<div class="card">
    <div class="card-header">
        <h2 class="card-title">Part numbers</h2>
        <span class="muted small">Every number a customer, supplier or catalogue may quote for this part. Lookup ignores dashes and spaces.</span>
    </div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"asc"]]'>
            <thead>
                <tr><th>Type</th><th>Number</th><th>Brand</th><th>Notes</th><th data-orderable="false" data-searchable="false" data-class="text-end">Actions</th></tr>
            </thead>
            <tbody>
                <tr>
                    <td data-order="0"><span class="badge badge-info">Primary OEM</span></td>
                    <td class="mono strong">{{ $product->oem_number ?: '—' }}</td>
                    <td>{{ $product->brand?->name ?? '—' }}</td>
                    <td class="muted">Edit on the Details tab</td>
                    <td></td>
                </tr>
                <tr>
                    <td data-order="0"><span class="badge">SKU</span></td>
                    <td class="mono strong">{{ $product->sku }}</td>
                    <td>—</td><td class="muted">Internal stock code</td><td></td>
                </tr>
                @foreach ($numbers as $n)
                    <tr>
                        <td data-order="1">{{ $n->typeLabel() }}</td>
                        <td class="mono">{{ $n->number }}</td>
                        <td>{{ $n->brand?->name ?? '—' }}</td>
                        <td>{{ $n->notes ?? '' }}</td>
                        <td>
                            @if ($canEdit)
                                <div class="actions">
                                    <form method="POST" action="{{ route('products.numbers.destroy', [$product, $n]) }}" data-confirm="Remove {{ $n->typeLabel() }} {{ $n->number }}?" data-confirm-button="Remove">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-ghost-danger btn-sm" aria-label="Remove"><x-icon name="trash"/></button>
                                    </form>
                                </div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

@if ($canEdit)
    <form method="POST" action="{{ route('products.numbers.store', $product) }}" class="card" data-loading novalidate autocomplete="off">
        @csrf
        <div class="card-header"><h2 class="card-title">Add a number</h2></div>
        <div class="card-body">
            <div class="form-grid">
                @include('partials.forms.select', ['name' => 'type', 'label' => 'Type', 'required' => true, 'options' => $types, 'value' => 'oem_alt'])
                @include('partials.forms.field', ['name' => 'number', 'label' => 'Number', 'required' => true, 'maxlength' => 60, 'placeholder' => '8-98012-345-0'])
                @include('partials.forms.select', ['name' => 'brand_id', 'label' => 'Brand (whose number)', 'options' => $brands, 'empty' => 'Not brand-specific'])
                @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'maxlength' => 190, 'placeholder' => 'e.g. from Sakura price list 2026'])
            </div>
        </div>
        <div class="card-footer-bar">
            <button type="submit" class="btn btn-primary" data-loading-text="Adding…"><x-icon name="plus"/> Add number</button>
        </div>
    </form>
@endif

@if ($duplicates->isNotEmpty())
    <div class="card key-reveal">
        <div class="card-header"><h2 class="card-title"><x-icon name="alert"/> Other products with the same numbers</h2></div>
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false">
                <thead><tr><th>SKU</th><th>Name</th><th>Status</th><th>Match</th></tr></thead>
                <tbody>
                @foreach ($duplicates as $dup)
                    <tr>
                        <td><a href="{{ route('products.show', $dup['product']) }}" class="mono strong">{{ $dup['product']->sku }}</a></td>
                        <td>{{ $dup['product']->name }}</td>
                        <td>{!! $dup['product']->statusBadge() !!}</td>
                        <td class="muted">{{ $dup['reason'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer-bar muted small">Normal for a genuine part and its aftermarket equivalents. If it is the same part entered twice, discontinue one, or link them on the Supersession tab.</div>
    </div>
@endif
