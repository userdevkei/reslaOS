@php $disabled = ! ($canEdit ?? true); @endphp
<div class="form-grid">
    @include('partials.forms.select', ['name' => 'supplier_id', 'label' => 'Supplier', 'required' => true, 'value' => $po->supplier_id, 'empty' => 'Choose a supplier',
        'options' => $suppliers->mapWithKeys(fn ($s) => [$s->id => $s->name . ' (' . $s->code . ')']), 'attrs' => 'data-search', 'disabled' => $disabled])
    @include('partials.forms.select', ['name' => 'warehouse_id', 'label' => 'Deliver to', 'required' => true, 'value' => $po->warehouse_id, 'empty' => 'Choose a warehouse',
        'options' => $warehouses->mapWithKeys(fn ($w) => [$w->id => $w->code . ' — ' . $w->name . ($w->branch ? ' (' . $w->branch->code . ')' : '')]), 'disabled' => $disabled])
    @include('partials.forms.field', ['name' => 'order_date', 'label' => 'Order date', 'type' => 'date', 'required' => true, 'value' => $po->order_date?->toDateString(), 'disabled' => $disabled])
    @include('partials.forms.field', ['name' => 'expected_date', 'label' => 'Expected delivery', 'type' => 'date', 'value' => $po->expected_date?->toDateString(), 'disabled' => $disabled])
    @include('partials.forms.select', ['name' => 'currency', 'label' => 'Currency', 'required' => true, 'value' => $po->currency ?? 'KES',
        'options' => array_combine($currencies, $currencies), 'disabled' => $disabled])
    @include('partials.forms.field', ['name' => 'exchange_rate', 'label' => 'Exchange rate to KES', 'type' => 'number', 'value' => (float) ($po->exchange_rate ?? 1),
        'hint' => '1 unit of the LPO currency = this many KES. Used for approval limits and stock cost.', 'disabled' => $disabled])
    @include('partials.forms.field', ['name' => 'supplier_reference', 'label' => 'Supplier quote / proforma no.', 'value' => $po->supplier_reference, 'maxlength' => 60, 'disabled' => $disabled])
    @include('partials.forms.field', ['name' => 'terms', 'label' => 'Delivery & payment terms', 'value' => $po->terms, 'maxlength' => 1000, 'disabled' => $disabled])
    @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'value' => $po->notes, 'full' => true, 'maxlength' => 2000, 'disabled' => $disabled])
</div>
