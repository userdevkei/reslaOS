@php $ro = ! empty($readonly); $kind = old('kind', $party->kind ?? 'organization'); @endphp
<div class="form-grid">
    @include('partials.forms.select', ['name' => 'kind', 'label' => 'Kind', 'options' => \App\Models\Party::KINDS, 'value' => $kind, 'required' => true, 'disabled' => $ro])
    @include('partials.forms.select', ['name' => 'roles[]', 'label' => 'Roles', 'options' => \App\Models\Party::ROLES, 'value' => old('roles', $party->roles ?? []), 'multiple' => true, 'disabled' => $ro, 'errorKey' => 'roles'])
    <div class="form-group" data-show-if="kind:person">
        <label class="label" for="f_first_name">First name <span class="req">*</span></label>
        <input id="f_first_name" name="first_name" class="input @error('first_name') is-invalid @enderror" value="{{ old('first_name', $party->first_name) }}" maxlength="60" @disabled($ro)>
        @error('first_name')<span class="error">{{ $message }}</span>@enderror
    </div>
    <div class="form-group" data-show-if="kind:person">
        <label class="label" for="f_last_name">Last name</label>
        <input id="f_last_name" name="last_name" class="input" value="{{ old('last_name', $party->last_name) }}" maxlength="60" @disabled($ro)>
    </div>
    @include('partials.forms.field', ['name' => 'display_name', 'label' => 'Display / trading name', 'value' => $party->display_name, 'maxlength' => 190, 'disabled' => $ro, 'hint' => 'Blank for a person = first and last name.'])
    @include('partials.forms.field', ['name' => 'legal_name', 'label' => 'Legal name', 'value' => $party->legal_name, 'maxlength' => 190, 'disabled' => $ro])
    @include('partials.forms.field', ['name' => 'kra_pin', 'label' => 'KRA PIN', 'value' => $party->kra_pin, 'maxlength' => 11, 'disabled' => $ro, 'placeholder' => 'P051234567X'])
    @include('partials.forms.field', ['name' => 'registration_no', 'label' => 'Registration / ID no.', 'value' => $party->registration_no, 'maxlength' => 50, 'disabled' => $ro])
    @include('partials.forms.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'value' => $party->phone, 'disabled' => $ro])
    @include('partials.forms.field', ['name' => 'phone_alt', 'label' => 'Other phone', 'type' => 'tel', 'value' => $party->phone_alt, 'disabled' => $ro])
    @include('partials.forms.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $party->email, 'maxlength' => 150, 'disabled' => $ro])
    @include('partials.forms.field', ['name' => 'website', 'label' => 'Website', 'value' => $party->website, 'maxlength' => 150, 'disabled' => $ro])
    @include('partials.forms.field', ['name' => 'address', 'label' => 'Address', 'value' => $party->address, 'maxlength' => 255, 'disabled' => $ro])
    @include('partials.forms.field', ['name' => 'city', 'label' => 'Town / city', 'value' => $party->city, 'maxlength' => 80, 'disabled' => $ro])
    @include('partials.forms.field', ['name' => 'country', 'label' => 'Country', 'value' => $party->country ?? 'Kenya', 'maxlength' => 80, 'disabled' => $ro])
    @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'value' => $party->notes, 'maxlength' => 2000, 'disabled' => $ro, 'full' => true])
</div>
