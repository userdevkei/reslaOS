{{-- Supplier master form: party identity + supplier terms (+ bank details for suppliers.bank). --}}
@php $ro = ! empty($readonly); $canBank = auth()->user()->can('suppliers.bank'); @endphp
<div class="card">
    <div class="card-header"><h2 class="card-title">Organisation</h2><span class="muted small">Stored on the shared party record — the same details are used wherever this organisation appears.</span></div>
    <div class="card-body">
        <div class="form-grid" data-party-check>
            @include('partials.forms.field', ['name' => 'display_name', 'label' => 'Trading name', 'value' => $party->display_name, 'required' => true, 'maxlength' => 190, 'disabled' => $ro, 'placeholder' => 'Isuzu East Africa'])
            @include('partials.forms.field', ['name' => 'legal_name', 'label' => 'Registered (legal) name', 'value' => $party->legal_name, 'maxlength' => 190, 'disabled' => $ro, 'placeholder' => 'Isuzu East Africa Ltd'])
            @include('partials.forms.field', ['name' => 'kra_pin', 'label' => 'KRA PIN', 'value' => $party->kra_pin, 'maxlength' => 11, 'disabled' => $ro, 'placeholder' => 'P051234567X', 'hint' => 'Letter, 9 digits, letter.'])
            @include('partials.forms.field', ['name' => 'registration_no', 'label' => 'Registration no.', 'value' => $party->registration_no, 'maxlength' => 50, 'disabled' => $ro, 'placeholder' => 'PVT-…'])
            @include('partials.forms.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'value' => $party->phone, 'disabled' => $ro, 'placeholder' => '0712 345 678'])
            @include('partials.forms.field', ['name' => 'phone_alt', 'label' => 'Other phone', 'type' => 'tel', 'value' => $party->phone_alt, 'disabled' => $ro])
            @include('partials.forms.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $party->email, 'maxlength' => 150, 'disabled' => $ro])
            @include('partials.forms.field', ['name' => 'website', 'label' => 'Website', 'value' => $party->website, 'maxlength' => 150, 'disabled' => $ro])
            @include('partials.forms.field', ['name' => 'address', 'label' => 'Physical / postal address', 'value' => $party->address, 'maxlength' => 255, 'disabled' => $ro])
            @include('partials.forms.field', ['name' => 'city', 'label' => 'Town / city', 'value' => $party->city, 'maxlength' => 80, 'disabled' => $ro])
            @include('partials.forms.field', ['name' => 'country', 'label' => 'Country', 'value' => $party->country ?? 'Kenya', 'maxlength' => 80, 'disabled' => $ro])
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Supplier terms</h2></div>
    <div class="card-body">
        <div class="form-grid">
            @include('partials.forms.field', ['name' => 'code', 'label' => 'Supplier code', 'value' => $supplier->code, 'required' => true, 'maxlength' => 20, 'disabled' => $ro, 'placeholder' => 'IEA'])
            @include('partials.forms.select', ['name' => 'type', 'label' => 'Type', 'options' => $types, 'value' => $supplier->type, 'required' => true, 'disabled' => $ro,
                'hint' => 'Decides which onboarding documents are required.'])
            @include('partials.forms.select', ['name' => 'category', 'label' => 'Category', 'options' => $categories, 'value' => $supplier->category, 'empty' => 'Not set', 'disabled' => $ro])
            @include('partials.forms.select', ['name' => 'currency', 'label' => 'Currency', 'options' => $currencies, 'value' => $supplier->currency, 'required' => true, 'disabled' => $ro])
            @include('partials.forms.field', ['name' => 'payment_terms_days', 'label' => 'Payment terms (days)', 'type' => 'number', 'value' => $supplier->payment_terms_days, 'required' => true, 'disabled' => $ro, 'step' => 1])
            @include('partials.forms.field', ['name' => 'lead_time_days', 'label' => 'Quoted lead time (days)', 'type' => 'number', 'value' => $supplier->lead_time_days, 'disabled' => $ro, 'step' => 1])
            @include('partials.forms.field', ['name' => 'credit_limit', 'label' => 'Credit they extend to us', 'type' => 'number', 'value' => $supplier->credit_limit, 'disabled' => $ro, 'step' => '0.01'])
            @include('partials.forms.switch', ['name' => 'vat_registered', 'label' => 'VAT registered', 'checked' => $supplier->vat_registered, 'disabled' => $ro])
            @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'value' => $supplier->notes, 'maxlength' => 500, 'disabled' => $ro, 'full' => true])
            @if ($supplier->exists)
                @include('partials.forms.switch', ['name' => 'is_active', 'label' => 'Active', 'checked' => $supplier->is_active, 'disabled' => $ro,
                    'hint' => 'Inactive suppliers keep their history but cannot be put on new LPOs.'])
            @endif
        </div>
    </div>
</div>

@if ($canBank)
    <div class="card">
        <div class="card-header"><h2 class="card-title">Payment details</h2><span class="muted small">Account number is encrypted and only shown masked.</span></div>
        <div class="card-body">
            <div class="form-grid">
                @include('partials.forms.field', ['name' => 'bank_name', 'label' => 'Bank', 'value' => $supplier->bank_name, 'maxlength' => 80, 'disabled' => $ro])
                @include('partials.forms.field', ['name' => 'bank_branch', 'label' => 'Branch', 'value' => $supplier->bank_branch, 'maxlength' => 80, 'disabled' => $ro])
                @include('partials.forms.field', ['name' => 'bank_account_name', 'label' => 'Account name', 'value' => $supplier->bank_account_name, 'maxlength' => 120, 'disabled' => $ro])
                @include('partials.forms.field', ['name' => 'bank_account_no', 'label' => 'Account number', 'value' => '', 'maxlength' => 40, 'disabled' => $ro, 'autocomplete' => 'off',
                    'placeholder' => $supplier->maskedAccount() ?? '', 'hint' => $supplier->bank_account_no ? 'Leave blank to keep ' . $supplier->maskedAccount() . '.' : null])
                @include('partials.forms.field', ['name' => 'mpesa_paybill', 'label' => 'M-Pesa paybill / till', 'value' => $supplier->mpesa_paybill, 'maxlength' => 10, 'disabled' => $ro])
            </div>
        </div>
    </div>
@endif
