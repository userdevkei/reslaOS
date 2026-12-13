{{-- Core product fields, shared by Create and the Details tab. Needs $product + formOptions(). --}}
@php $disabled = ! ($canEdit ?? true); @endphp
<div class="form-grid">
    @include('partials.forms.field', ['name' => 'sku', 'label' => 'SKU', 'value' => $product->sku, 'required' => true, 'maxlength' => 40,
        'placeholder' => 'e.g. 8-97123456-0 or POL-FLT-0001', 'hint' => 'Unique stock code. Capitals, digits, - _ . / only.', 'disabled' => $disabled])
    @include('partials.forms.field', ['name' => 'name', 'label' => 'Name', 'value' => $product->name, 'required' => true, 'maxlength' => 190,
        'placeholder' => 'Oil filter element — NPR 4HK1', 'disabled' => $disabled])

    @include('partials.forms.select', ['name' => 'category_id', 'label' => 'Category', 'required' => true, 'value' => $product->category_id, 'empty' => 'Choose a category',
        'options' => $categories->pluck('path', 'id'), 'disabled' => $disabled, 'attrs' => 'data-search data-fill-map=\'' . e(json_encode($categoryDefaults)) . '\'',
        'hint' => 'Sets the default unit, tax class and the specifications this product needs.'])
    @include('partials.forms.select', ['name' => 'product_type', 'label' => 'Type', 'required' => true, 'value' => $product->product_type ?? 'stock',
        'options' => \App\Models\Product::TYPES, 'disabled' => $disabled])

    @include('partials.forms.select', ['name' => 'brand_id', 'label' => 'Brand', 'value' => $product->brand_id, 'empty' => 'No brand',
        'options' => $brands->mapWithKeys(fn ($b) => [$b->id => $b->name . ($b->type === 'aftermarket' ? ' (aftermarket)' : ($b->type === 'oem' ? ' (OEM)' : ''))]), 'disabled' => $disabled])
    @include('partials.forms.select', ['name' => 'genuineness', 'label' => 'Genuine / equivalent', 'value' => $product->genuineness, 'empty' => 'From brand (OEM brand = genuine)',
        'options' => \App\Models\Product::GENUINENESS, 'disabled' => $disabled])

    @include('partials.forms.field', ['name' => 'oem_number', 'label' => 'OEM part number', 'value' => $product->oem_number, 'maxlength' => 60,
        'placeholder' => '8-97123-456-0', 'hint' => 'As printed. Matching ignores dashes and spaces. Add alternates on the Part numbers tab.', 'disabled' => $disabled])
    @include('partials.forms.select', ['name' => 'tracking', 'label' => 'Tracking', 'required' => true, 'value' => $product->tracking ?? 'none',
        'options' => \App\Models\Product::TRACKING, 'disabled' => $disabled])

    @include('partials.forms.select', ['name' => 'base_unit_id', 'label' => 'Base unit', 'value' => $product->base_unit_id, 'empty' => 'Category default',
        'options' => $units->mapWithKeys(fn ($u) => [$u->id => "{$u->code} — {$u->name}"]), 'disabled' => $disabled])
    @include('partials.forms.select', ['name' => 'tax_class_id', 'label' => 'Tax class', 'value' => $product->tax_class_id, 'empty' => 'Category default',
        'options' => $taxClasses->mapWithKeys(fn ($t) => [$t->id => "{$t->code} — {$t->name}"]), 'disabled' => $disabled])

    @include('partials.forms.field', ['name' => 'reorder_level', 'label' => 'Reorder level', 'type' => 'number', 'value' => $product->reorder_level === null ? null : (float) $product->reorder_level,
        'hint' => 'Default for all warehouses (base units).', 'disabled' => $disabled])
    @include('partials.forms.field', ['name' => 'reorder_qty', 'label' => 'Reorder quantity', 'type' => 'number', 'value' => $product->reorder_qty === null ? null : (float) $product->reorder_qty, 'disabled' => $disabled])

    @include('partials.forms.field', ['name' => 'effective_from', 'label' => 'Effective from', 'type' => 'date', 'value' => $product->effective_from?->toDateString(), 'disabled' => $disabled])
    @include('partials.forms.field', ['name' => 'effective_to', 'label' => 'Effective to', 'type' => 'date', 'value' => $product->effective_to?->toDateString(),
        'hint' => 'Leave blank while the part is current.', 'disabled' => $disabled])

    @include('partials.forms.select', ['name' => 'source', 'label' => 'Data source', 'value' => $product->source ?? 'manual', 'options' => \App\Models\Product::SOURCES, 'disabled' => $disabled])
    @include('partials.forms.field', ['name' => 'source_reference', 'label' => 'Source reference', 'value' => $product->source_reference, 'maxlength' => 190,
        'placeholder' => 'EPC page, supplier price list, catalogue no.', 'disabled' => $disabled])

    @include('partials.forms.field', ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'value' => $product->description, 'full' => true, 'maxlength' => 5000, 'disabled' => $disabled])
</div>
