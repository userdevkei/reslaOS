{{-- Customer form: identity (shared party) + account settings. --}}
@php $ro = ! empty($readonly); $kind = old('kind', $party->kind ?? 'organization'); @endphp
<div class="card">
    <div class="card-header"><h2 class="card-title">Identity</h2><span class="muted small">Shared party record — one per real person or organisation.</span></div>
    <div class="card-body">
        <div class="form-grid">
            @include('partials.forms.select', ['name' => 'kind', 'label' => 'Customer is a', 'options' => ['organization' => 'Company / organisation', 'person' => 'Individual'], 'value' => $kind, 'required' => true, 'disabled' => $ro])
            <div class="form-group" data-show-if="kind:organization">
                <label class="label" for="f_display_name">Name <span class="req">*</span></label>
                <input id="f_display_name" name="display_name" class="input @error('display_name') is-invalid @enderror" value="{{ old('display_name', $party->display_name) }}" maxlength="190" @disabled($ro)>
                @error('display_name')<span class="error">{{ $message }}</span>@enderror
            </div>
            <div class="form-group" data-show-if="kind:person">
                <label class="label" for="f_first_name">First name <span class="req">*</span></label>
                <input id="f_first_name" name="first_name" class="input @error('first_name') is-invalid @enderror" value="{{ old('first_name', $party->first_name) }}" maxlength="60" @disabled($ro)>
                @error('first_name')<span class="error">{{ $message }}</span>@enderror
            </div>
            <div class="form-group" data-show-if="kind:person">
                <label class="label" for="f_last_name">Last name</label>
                <input id="f_last_name" name="last_name" class="input" value="{{ old('last_name', $party->last_name) }}" maxlength="60" @disabled($ro)>
            </div>
            @include('partials.forms.field', ['name' => 'legal_name', 'label' => 'Registered name', 'value' => $party->legal_name, 'maxlength' => 190, 'disabled' => $ro])
            @include('partials.forms.field', ['name' => 'kra_pin', 'label' => 'KRA PIN', 'value' => $party->kra_pin, 'maxlength' => 11, 'disabled' => $ro, 'placeholder' => 'A001234567Z', 'hint' => 'Needed for eTIMS invoices to businesses.'])
            @include('partials.forms.field', ['name' => 'registration_no', 'label' => 'Reg. / ID no.', 'value' => $party->registration_no, 'maxlength' => 50, 'disabled' => $ro])
            @include('partials.forms.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'value' => $party->phone, 'disabled' => $ro, 'placeholder' => '0712 345 678'])
            @include('partials.forms.field', ['name' => 'phone_alt', 'label' => 'Other phone', 'type' => 'tel', 'value' => $party->phone_alt, 'disabled' => $ro])
            @include('partials.forms.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $party->email, 'maxlength' => 150, 'disabled' => $ro])
            @include('partials.forms.field', ['name' => 'address', 'label' => 'Address', 'value' => $party->address, 'maxlength' => 255, 'disabled' => $ro])
            @include('partials.forms.field', ['name' => 'city', 'label' => 'Town', 'value' => $party->city, 'maxlength' => 80, 'disabled' => $ro])
            @include('partials.forms.field', ['name' => 'country', 'label' => 'Country', 'value' => $party->country ?? 'Kenya', 'maxlength' => 80, 'disabled' => $ro])
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Account</h2></div>
    <div class="card-body">
        <div class="form-grid">
            @include('partials.forms.select', ['name' => 'type', 'label' => 'Customer type', 'options' => $types, 'value' => $customer->type, 'required' => true, 'disabled' => $ro])
            @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'Home branch', 'options' => $branches, 'value' => $customer->branch_id, 'empty' => 'Not set', 'disabled' => $ro])
            @include('partials.forms.select', ['name' => 'account_manager_id', 'label' => 'Account manager', 'options' => $managers, 'value' => $customer->account_manager_id, 'empty' => 'Unassigned', 'disabled' => $ro])
            @include('partials.forms.select', ['name' => 'price_list_id', 'label' => 'Price list (tier)', 'options' => $priceLists, 'value' => $customer->price_list_id, 'empty' => 'Default prices',
                'disabled' => $ro || ! (auth()->user()->can('pricing.manage') || auth()->user()->is_platform_admin), 'hint' => 'Changed by pricing.'])
            @include('partials.forms.select', ['name' => 'source', 'label' => 'Source', 'options' => $sources, 'value' => $customer->source, 'empty' => 'Not recorded', 'disabled' => $ro])
            @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'value' => $customer->notes, 'maxlength' => 1000, 'disabled' => $ro, 'full' => true])
        </div>
        <div class="form-grid mt-1">
            <div class="span-2"><span class="label">Marketing consent</span> <span class="muted small">Only these channels may be used for promotions. Service messages (order, delivery) are always allowed.</span></div>
            @include('partials.forms.switch', ['name' => 'consent_sms', 'label' => 'SMS', 'checked' => $customer->consent_sms, 'disabled' => $ro])
            @include('partials.forms.switch', ['name' => 'consent_whatsapp', 'label' => 'WhatsApp', 'checked' => $customer->consent_whatsapp, 'disabled' => $ro])
            @include('partials.forms.switch', ['name' => 'consent_email', 'label' => 'Email', 'checked' => $customer->consent_email, 'disabled' => $ro])
            @include('partials.forms.field', ['name' => 'consent_source', 'label' => 'Consent given via', 'value' => $customer->consent_source, 'maxlength' => 60, 'disabled' => $ro, 'placeholder' => 'Signed form, WhatsApp reply…',
                'hint' => $customer->consent_updated_at ? 'Last changed ' . local_datetime($customer->consent_updated_at) : null])
        </div>
    </div>
</div>
