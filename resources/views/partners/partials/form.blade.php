@php $ro = ! empty($readonly); @endphp
<div class="card">
    <div class="card-header"><h2 class="card-title">Organisation</h2><span class="muted small">Shared party record</span></div>
    <div class="card-body"><div class="form-grid">
        @include('partials.forms.field', ['name' => 'display_name', 'label' => 'Name', 'value' => $party->display_name, 'required' => true, 'maxlength' => 190, 'disabled' => $ro])
        @include('partials.forms.field', ['name' => 'legal_name', 'label' => 'Registered name', 'value' => $party->legal_name, 'maxlength' => 190, 'disabled' => $ro])
        @include('partials.forms.field', ['name' => 'kra_pin', 'label' => 'KRA PIN', 'value' => $party->kra_pin, 'maxlength' => 11, 'disabled' => $ro])
        @include('partials.forms.field', ['name' => 'phone', 'label' => 'Phone (RFQ messages go here)', 'type' => 'tel', 'value' => $party->phone, 'disabled' => $ro])
        @include('partials.forms.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $party->email, 'maxlength' => 150, 'disabled' => $ro])
        @include('partials.forms.field', ['name' => 'address', 'label' => 'Address', 'value' => $party->address, 'maxlength' => 255, 'disabled' => $ro])
        @include('partials.forms.field', ['name' => 'city', 'label' => 'Town', 'value' => $party->city, 'maxlength' => 80, 'disabled' => $ro])
    </div></div>
</div>
<div class="card">
    <div class="card-header"><h2 class="card-title">Partnership</h2></div>
    <div class="card-body"><div class="form-grid">
        @include('partials.forms.select', ['name' => 'type', 'label' => 'Type', 'options' => $types, 'value' => $partner->type, 'required' => true, 'disabled' => $ro])
        @include('partials.forms.select', ['name' => 'capabilities[]', 'label' => 'Capabilities', 'options' => $capabilities, 'value' => old('capabilities', $partner->capabilities ?? []), 'multiple' => true, 'disabled' => $ro, 'errorKey' => 'capabilities'])
        @include('partials.forms.field', ['name' => 'regions', 'label' => 'Regions / towns covered', 'value' => $partner->regions, 'maxlength' => 190, 'disabled' => $ro])
        @include('partials.forms.select', ['name' => 'supplier_id', 'label' => 'Supplier record (for LPOs)', 'options' => $suppliers, 'value' => $partner->supplier_id, 'empty' => 'Not linked yet', 'disabled' => $ro,
            'hint' => 'Onboard the partner under Suppliers too; awarded RFQs become LPOs to that supplier.'])
        @include('partials.forms.field', ['name' => 'agreement_ref', 'label' => 'Agreement ref.', 'value' => $partner->agreement_ref, 'maxlength' => 60, 'disabled' => $ro])
        @include('partials.forms.field', ['name' => 'agreement_start', 'label' => 'Agreement from', 'type' => 'date', 'value' => $partner->agreement_start?->toDateString(), 'disabled' => $ro])
        @include('partials.forms.field', ['name' => 'agreement_end', 'label' => 'Agreement to', 'type' => 'date', 'value' => $partner->agreement_end?->toDateString(), 'disabled' => $ro])
        @include('partials.forms.field', ['name' => 'terms', 'label' => 'Commercial terms', 'type' => 'textarea', 'value' => $partner->terms, 'maxlength' => 500, 'disabled' => $ro, 'full' => true])
    </div></div>
</div>
