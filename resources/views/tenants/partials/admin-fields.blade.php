@include('partials.forms.field', ['name' => 'admin_first_name', 'label' => 'First name', 'required' => true, 'maxlength' => 60])
@include('partials.forms.field', ['name' => 'admin_middle_name', 'label' => 'Middle name', 'maxlength' => 60])
@include('partials.forms.field', ['name' => 'admin_last_name', 'label' => 'Last name', 'required' => true, 'maxlength' => 60])
@include('partials.forms.field', ['name' => 'admin_email', 'label' => 'Email (login)', 'type' => 'email', 'required' => true, 'maxlength' => 190, 'autocomplete' => 'off'])
@include('partials.forms.field', ['name' => 'admin_password', 'label' => 'Password (optional)', 'type' => 'password', 'autocomplete' => 'new-password',
    'hint' => 'Leave blank: they get a welcome email and a link to set their own password. If you set one: at least 10 characters with upper and lower case, a digit and a symbol.'])
