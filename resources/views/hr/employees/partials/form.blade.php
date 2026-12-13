{{-- Employee form. $emp (new or existing). Position, salary and bank details of an existing employee change through HR events / approvals, not here. --}}
@php $new = ! $emp->exists; $sens = auth()->user()->can('hr.sensitive'); @endphp
<div class="card">
    <div class="card-header"><h2 class="card-title">Personal</h2></div>
    <div class="card-body"><div class="form-grid">
        @include('partials.forms.field', ['name' => 'first_name', 'label' => 'First name', 'value' => $emp->first_name, 'required' => true, 'maxlength' => 60])
        @include('partials.forms.field', ['name' => 'middle_name', 'label' => 'Middle name', 'value' => $emp->middle_name, 'maxlength' => 60])
        @include('partials.forms.field', ['name' => 'last_name', 'label' => 'Last name', 'value' => $emp->last_name, 'required' => true, 'maxlength' => 60])
        @include('partials.forms.select', ['name' => 'sex', 'label' => 'Sex', 'options' => ['male' => 'Male', 'female' => 'Female'], 'value' => $emp->sex, 'empty' => '—', 'hint' => 'Used for maternity / paternity eligibility.'])
        @include('partials.forms.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'value' => $emp->phone])
        @include('partials.forms.field', ['name' => 'work_email', 'label' => 'Work email', 'type' => 'email', 'value' => $emp->work_email, 'hint' => 'Payslips are emailed here.'])
        @include('partials.forms.field', ['name' => 'personal_email', 'label' => 'Personal email', 'type' => 'email', 'value' => $emp->personal_email])
        @include('partials.forms.field', ['name' => 'address', 'label' => 'Address', 'value' => $emp->address, 'maxlength' => 255])
    </div></div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Employment</h2></div>
    <div class="card-body"><div class="form-grid">
        @if ($new)
            @include('partials.forms.field', ['name' => 'number', 'label' => 'Payroll number', 'value' => '', 'maxlength' => 20, 'placeholder' => 'Automatic (EMP-0001)', 'hint' => 'Leave blank to number automatically.'])
            @include('partials.forms.field', ['name' => 'hire_date', 'label' => 'Date of hire', 'type' => 'date', 'value' => $emp->hire_date?->toDateString(), 'required' => true])
            @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'Branch', 'options' => $branches, 'value' => $emp->branch_id, 'empty' => '—'])
            @include('partials.forms.select', ['name' => 'department_id', 'label' => 'Department', 'options' => $departments, 'value' => $emp->department_id, 'empty' => '—'])
            @include('partials.forms.select', ['name' => 'supervisor_id', 'label' => 'Reports to', 'options' => $staff, 'value' => $emp->supervisor_id, 'empty' => '—', 'hint' => 'Approves this person\'s leave.'])
        @endif
        @include('partials.forms.field', ['name' => 'job_title', 'label' => 'Job title', 'value' => $emp->job_title, 'maxlength' => 120, 'disabled' => ! $new, 'hint' => $new ? null : 'Change through a promotion event.'])
        @include('partials.forms.field', ['name' => 'grade', 'label' => 'Grade', 'value' => $emp->grade, 'maxlength' => 30, 'disabled' => ! $new])
        @include('partials.forms.select', ['name' => 'employment_type', 'label' => 'Employment type', 'options' => config('hr.employment_types'), 'value' => $emp->employment_type, 'required' => true])
        @include('partials.forms.field', ['name' => 'probation_end', 'label' => 'Probation ends', 'type' => 'date', 'value' => $emp->probation_end?->toDateString(), 'hint' => $new ? 'Blank = ' . config('hr.probation_months') . ' months from hire.' : null])
        @include('partials.forms.field', ['name' => 'contract_end', 'label' => 'Contract ends', 'type' => 'date', 'value' => $emp->contract_end?->toDateString(), 'showIf' => 'employment_type:contract|casual|intern|attachment'])
        @if ($new)
            @include('partials.forms.switch', ['name' => 'skip_probation', 'label' => 'No probation', 'checked' => false])
            @can('hr.link_users')
                @php($canCreateLogin = auth()->user()->can('users.create'))
                @include('partials.forms.select', ['name' => 'login_mode', 'label' => 'Login (user account)', 'options' => ['none' => 'No login yet', 'link' => 'Link an existing login'] + ($canCreateLogin ? ['create' => 'Create a new login'] : []), 'value' => 'none'])
                @include('partials.forms.select', ['name' => 'user_id', 'label' => 'Existing login', 'showIf' => 'login_mode:link', 'options' => \App\Models\User::where('is_active', true)->whereNotIn('id', \App\Models\Employee::whereNotNull('user_id')->pluck('user_id'))->orderBy('first_name')->get()->mapWithKeys(fn ($u) => [$u->id => $u->name . ' — ' . $u->email]), 'value' => null, 'empty' => 'Choose…'])
                @if ($canCreateLogin)
                    @include('partials.forms.field', ['name' => 'login_email', 'label' => 'Login email', 'type' => 'email', 'maxlength' => 150, 'showIf' => 'login_mode:create', 'hint' => 'Usually the work email. Name and phone come from this form.'])
                    @include('partials.forms.select', ['name' => 'login_roles', 'label' => 'Roles', 'multiple' => true, 'showIf' => 'login_mode:create', 'options' => \App\Models\Role::whereIn('id', app(\App\Services\Access\AccessService::class)->assignableRoleIds(auth()->user()))->orderBy('name')->pluck('name', 'id')])
                    @include('partials.forms.field', ['name' => 'login_password', 'label' => 'Password (optional)', 'type' => 'password', 'showIf' => 'login_mode:create', 'hint' => 'Leave blank to email a set-password link.'])
                @endif
            @endcan
        @endif
        @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'value' => $emp->notes, 'maxlength' => 4000, 'full' => true])
    </div></div>
</div>

@if ($sens)
    <div class="card">
        <div class="card-header"><h2 class="card-title"><x-icon name="lock"/> Identity & statutory</h2><span class="small muted">Visible to HR (sensitive) only. ID and account numbers are encrypted.</span></div>
        <div class="card-body"><div class="form-grid">
            @include('partials.forms.field', ['name' => 'national_id', 'label' => 'National ID / passport', 'value' => $emp->national_id, 'maxlength' => 20, 'autocomplete' => 'off'])
            @include('partials.forms.field', ['name' => 'date_of_birth', 'label' => 'Date of birth', 'type' => 'date', 'value' => $emp->date_of_birth?->toDateString()])
            @include('partials.forms.field', ['name' => 'kra_pin', 'label' => 'KRA PIN', 'value' => $emp->kra_pin, 'maxlength' => 11, 'placeholder' => 'A012345678Z', 'hint' => 'Also the payslip PDF password.'])
            @include('partials.forms.field', ['name' => 'nssf_no', 'label' => 'NSSF number', 'value' => $emp->nssf_no, 'maxlength' => 20])
            @include('partials.forms.field', ['name' => 'shif_no', 'label' => 'SHA / SHIF number', 'value' => $emp->shif_no, 'maxlength' => 20])
            @include('partials.forms.switch', ['name' => 'on_payroll', 'label' => 'On payroll', 'checked' => $emp->on_payroll])
            @include('partials.forms.switch', ['name' => 'is_resident', 'label' => 'Kenyan tax resident', 'checked' => $emp->is_resident, 'hint' => 'Non-residents get no personal relief.'])
            @include('partials.forms.switch', ['name' => 'disability_exempt', 'label' => 'Disability exemption certificate', 'checked' => $emp->disability_exempt, 'hint' => 'First KES 150,000/month exempt while the certificate is valid.'])
            @include('partials.forms.field', ['name' => 'disability_cert_expiry', 'label' => 'Certificate valid to', 'type' => 'date', 'value' => $emp->disability_cert_expiry?->toDateString(), 'showIf' => 'disability_exempt:1'])
            @include('partials.forms.switch', ['name' => 'nssf_exempt', 'label' => 'NSSF exempt', 'checked' => $emp->nssf_exempt, 'hint' => 'E.g. above retirement age.'])
            @include('partials.forms.switch', ['name' => 'nssf_tier2_contracted_out', 'label' => 'NSSF Tier II contracted out', 'checked' => $emp->nssf_tier2_contracted_out, 'hint' => 'Tier II goes to an RBA-approved scheme.'])
        </div></div>
    </div>
    @if ($new)
        <div class="card">
            <div class="card-header"><h2 class="card-title"><x-icon name="credit-card"/> Pay</h2><span class="small muted">After creation, salary changes need an approved HR event and bank changes need a second person.</span></div>
            <div class="card-body"><div class="form-grid">
                @include('partials.forms.field', ['name' => 'basic_salary', 'label' => 'Basic salary (KES / month)', 'type' => 'number', 'value' => $emp->basic_salary, 'required' => true])
                @include('partials.forms.select', ['name' => 'payment_method', 'label' => 'Paid by', 'options' => ['bank' => 'Bank transfer', 'mpesa' => 'M-Pesa', 'cash' => 'Cash'], 'value' => $emp->payment_method, 'required' => true])
                @include('partials.forms.select', ['name' => 'bank_name', 'label' => 'Bank', 'options' => array_combine(config('hr.payroll.banks'), config('hr.payroll.banks')), 'value' => $emp->bank_name, 'empty' => '—', 'showIf' => 'payment_method:bank'])
                @include('partials.forms.field', ['name' => 'bank_branch', 'label' => 'Branch', 'value' => $emp->bank_branch, 'showIf' => 'payment_method:bank'])
                @include('partials.forms.field', ['name' => 'bank_code', 'label' => 'Bank / branch code', 'value' => $emp->bank_code, 'showIf' => 'payment_method:bank'])
                @include('partials.forms.field', ['name' => 'account_no', 'label' => 'Account number', 'value' => '', 'autocomplete' => 'off', 'showIf' => 'payment_method:bank'])
                @include('partials.forms.field', ['name' => 'account_name', 'label' => 'Account name', 'value' => $emp->account_name, 'showIf' => 'payment_method:bank'])
                @include('partials.forms.field', ['name' => 'mpesa_phone', 'label' => 'M-Pesa number', 'type' => 'tel', 'value' => $emp->mpesa_phone, 'showIf' => 'payment_method:mpesa'])
            </div></div>
        </div>
    @endif
@endif
