<form method="POST" action="{{ route('profile.update') }}" class="stack" data-loading novalidate>
    @csrf @method('PUT')
    <div class="card">
        <div class="card-header"><h2 class="card-title">Personal details</h2></div>
        <div class="card-body">
            <div class="form-grid">
                @include('partials.forms.field', ['name' => 'first_name', 'label' => 'First name', 'value' => $user->first_name, 'required' => true, 'maxlength' => 60, 'autocomplete' => 'given-name'])
                @include('partials.forms.field', ['name' => 'middle_name', 'label' => 'Middle name', 'value' => $user->middle_name, 'maxlength' => 60, 'autocomplete' => 'additional-name'])
                @include('partials.forms.field', ['name' => 'last_name', 'label' => 'Last name', 'value' => $user->last_name, 'required' => true, 'maxlength' => 60, 'autocomplete' => 'family-name'])
                @include('partials.forms.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'value' => $user->phone, 'maxlength' => 20, 'placeholder' => '+254 7XX XXX XXX', 'autocomplete' => 'tel'])
                @include('partials.forms.field', ['name' => 'email', 'label' => 'Email (sign-in)', 'type' => 'email', 'value' => $user->email, 'required' => true, 'maxlength' => 150, 'autocomplete' => 'email',
                    'hint' => 'Changing it needs your current password.'])
                <div data-email-confirm @if (! $errors->has('current_password_for_email')) hidden @endif>
                    @include('partials.forms.password', ['name' => 'current_password_for_email', 'label' => 'Current password', 'autocomplete' => 'current-password'])
                </div>
            </div>
        </div>
    </div>
    <div class="form-actions">
        <button type="submit" class="btn btn-primary" data-loading-text="Saving…"><x-icon name="check"/> Save</button>
    </div>
</form>

@push('scripts')
<script>
    (function () {
        var email = document.getElementById('f_email');
        var box = document.querySelector('[data-email-confirm]');
        if (!email || !box) return;
        var original = email.defaultValue.trim().toLowerCase();
        email.addEventListener('input', function () { box.hidden = email.value.trim().toLowerCase() === original; });
    })();
</script>
@endpush
