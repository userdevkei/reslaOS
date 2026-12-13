@extends('layouts.app')
@section('title', $tenant->name)
@section('content')
    <div class="page-header">
        <div><a href="{{ route('tenants.index') }}" class="back-link"><x-icon name="arrow-left"/> Tenants</a>
            <h1>{{ $tenant->name }} {!! $tenant->statusBadge() !!} @if ($tenant->is_landlord)<span class="badge badge-info">Landlord</span>@endif</h1>
            <p><span class="mono">{{ $tenant->slug }}</span> · database <span class="mono">{{ $tenant->database }}</span> · created {{ local_datetime($tenant->created_at) }}{{ $tenant->created_by ? ' by ' . $tenant->created_by : '' }}</p></div>
        @if ($tenant->primaryDomain() && $tenant->status === 'active')
            <div class="header-actions"><a href="{{ config('tenancy.scheme', 'https') }}://{{ $tenant->primaryDomain() }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm"><x-icon name="link"/> Open site</a></div>
        @endif
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    @if ($tenant->status === 'suspended')<div class="notice notice-warning"><x-icon name="lock"/><span><span class="strong">Suspended</span> {{ local_datetime($tenant->suspended_at) }} — {{ $tenant->suspended_reason }}. Its site is closed and its scheduled jobs are paused; data is untouched.</span></div>@endif

    <div class="product-layout">
        <div class="stack">
            @if ($tenant->status === 'failed')
                <form method="POST" action="{{ route('tenants.retry', $tenant) }}" class="card" data-loading novalidate autocomplete="off"
                      data-confirm="Retry setup for {{ $tenant->name }}? Its (incomplete) database {{ $tenant->database }} is dropped and created again." data-confirm-button="Retry setup">@csrf
                    <div class="card-header"><h2 class="card-title"><x-icon name="alert"/> Setup failed</h2></div>
                    <div class="card-body"><pre class="code-block small">{{ $tenant->last_error }}</pre>
                        <p class="small muted">Fix the cause (usually database rights: the DB user needs CREATE on {{ config('tenancy.database_prefix') }}* databases), then retry.</p>
                        <div class="form-grid">@include('tenants.partials.admin-fields')</div></div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm" data-loading-text="Setting up…"><x-icon name="refresh"/> Retry setup</button></div>
                </form>
            @endif

            <form method="POST" action="{{ route('tenants.update', $tenant) }}" class="card" novalidate>@csrf @method('PUT')
                <div class="card-header"><h2 class="card-title">Company & modules</h2><span class="muted small">Database <span class="mono">{{ $tenant->database }}</span> cannot be changed</span></div>
                <div class="card-body stack">
                    <div class="form-grid">@include('partials.forms.field', ['name' => 'name', 'label' => 'Company name (in this list)', 'required' => true, 'maxlength' => 150, 'value' => $tenant->name])</div>
                    @if ($company)
                        <div>
                            <div class="label mb-1">Organisation details <span class="muted small">— printed on their quotations, invoices and statements</span></div>
                            <div class="form-grid">
                                @include('partials.forms.field', ['name' => 'org[legal_name]', 'id' => 'org_legal_name', 'label' => 'Legal name', 'maxlength' => 150, 'value' => old('org.legal_name', $company['legal_name'])])
                                @include('partials.forms.field', ['name' => 'org[trading_name]', 'id' => 'org_trading_name', 'label' => 'Trading name', 'maxlength' => 150, 'value' => old('org.trading_name', $company['trading_name'])])
                                @include('partials.forms.field', ['name' => 'org[registration_no]', 'id' => 'org_reg', 'label' => 'Registration number', 'maxlength' => 50, 'value' => old('org.registration_no', $company['registration_no'])])
                                @include('partials.forms.field', ['name' => 'org[kra_pin]', 'id' => 'org_pin', 'label' => 'KRA PIN', 'maxlength' => 11, 'placeholder' => 'P051234567X', 'value' => old('org.kra_pin', $company['kra_pin'])])
                                @include('partials.forms.field', ['name' => 'org[email]', 'id' => 'org_email', 'label' => 'Company email', 'type' => 'email', 'maxlength' => 150, 'value' => old('org.email', $company['email'])])
                                @include('partials.forms.field', ['name' => 'org[phone]', 'id' => 'org_phone', 'label' => 'Phone', 'maxlength' => 20, 'value' => old('org.phone', $company['phone'])])
                                @include('partials.forms.field', ['name' => 'org[website]', 'id' => 'org_web', 'label' => 'Website', 'maxlength' => 150, 'value' => old('org.website', $company['website'])])
                                @include('partials.forms.field', ['name' => 'org[po_box]', 'id' => 'org_box', 'label' => 'P.O. Box', 'maxlength' => 60, 'value' => old('org.po_box', $company['po_box'])])
                                @include('partials.forms.field', ['name' => 'org[city]', 'id' => 'org_city', 'label' => 'City / town', 'maxlength' => 80, 'value' => old('org.city', $company['city'])])
                                @include('partials.forms.field', ['name' => 'org[country]', 'id' => 'org_country', 'label' => 'Country', 'maxlength' => 80, 'value' => old('org.country', $company['country'])])
                                @include('partials.forms.field', ['name' => 'org[address]', 'id' => 'org_addr', 'label' => 'Physical address', 'type' => 'textarea', 'maxlength' => 500, 'full' => true, 'value' => old('org.address', $company['address'])])
                            </div>
                        </div>
                    @endif
                    @if ($tenant->is_landlord)
                        <p class="small muted mb-0">The landlord always has every module.</p>
                    @else
                        @include('tenants.partials.modules', ['modules' => $modules, 'selected' => (array) $tenant->modules])
                        <p class="small muted mb-0">Switching a module off hides its menus and pages and pauses its scheduled jobs for this tenant. Its data and the permissions on its roles are kept, so switching it back on restores everything.</p>
                    @endif
                </div>
                <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="check"/> Save</button></div>
            </form>

            @if ($admin)
                <form method="POST" action="{{ route('tenants.admin.update', $tenant) }}" class="card" novalidate autocomplete="off">@csrf @method('PUT')
                    <div class="card-header"><h2 class="card-title">Administrator</h2><span class="muted small">Their main login — manages users and roles there</span></div>
                    <div class="card-body"><div class="form-grid">
                        @include('partials.forms.field', ['name' => 'admin_first_name', 'label' => 'First name', 'required' => true, 'maxlength' => 60, 'value' => $admin['first_name']])
                        @include('partials.forms.field', ['name' => 'admin_middle_name', 'label' => 'Middle name', 'maxlength' => 60, 'value' => $admin['middle_name']])
                        @include('partials.forms.field', ['name' => 'admin_last_name', 'label' => 'Last name', 'required' => true, 'maxlength' => 60, 'value' => $admin['last_name']])
                        @include('partials.forms.field', ['name' => 'admin_email', 'label' => 'Email (login)', 'type' => 'email', 'required' => true, 'maxlength' => 190, 'value' => $admin['email'],
                            'hint' => 'Changing it sends a set-password email to the new address.'])
                        <label class="check small" style="align-self:center"><input type="checkbox" name="send_reset" value="1"> Also send a password reset email</label>
                    </div></div>
                    <div class="card-footer-bar doc-actions">
                        <div class="d-flex gap-1">
                            <button type="submit" form="tenant-reset" class="btn btn-secondary btn-sm"><x-icon name="key"/> Send password reset</button>
                            <button type="submit" form="tenant-welcome" class="btn btn-secondary btn-sm"><x-icon name="mail"/> Resend welcome</button>
                        </div>
                        <div class="doc-actions-buttons"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="check"/> Save administrator</button></div>
                    </div>
                </form>
                <form id="tenant-reset" method="POST" action="{{ route('tenants.admin.reset', $tenant) }}" hidden data-confirm="Email a password reset link to {{ $admin['email'] }}?" data-confirm-button="Send" data-confirm-tone="primary">@csrf</form>
                <form id="tenant-welcome" method="POST" action="{{ route('tenants.admin.welcome', $tenant) }}" hidden data-confirm="Resend the welcome email and a set-password link to {{ $admin['email'] }}?" data-confirm-button="Send" data-confirm-tone="primary">@csrf</form>
            @endif

            <div class="card">
                <div class="card-header"><h2 class="card-title">Domains</h2></div>
                <div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
                    <thead><tr><th>Domain</th><th>Primary</th><th></th></tr></thead>
                    <tbody>@foreach ($tenant->domains as $d)
                        <tr><td class="mono">{{ $d->domain }}</td><td>{!! $d->is_primary ? '<span class="badge badge-success">Primary</span>' : '' !!}</td>
                            <td class="text-end">@if ($tenant->domains->count() > 1)
                                <form method="POST" action="{{ route('tenants.domains.destroy', [$tenant, $d]) }}" class="d-inline" data-confirm="Remove {{ $d->domain }}? Staff using this address will get 'site not found'.">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Remove</button></form>
                            @endif</td></tr>
                    @endforeach</tbody></table></div>
                <form method="POST" action="{{ route('tenants.domains.store', $tenant) }}" class="card-footer-bar doc-actions" novalidate>@csrf
                    <div style="flex:1 1 260px">@include('partials.forms.field', ['name' => 'domain', 'label' => 'Add a domain', 'placeholder' => 'erp.company.co.ke'])</div>
                    <label class="check small"><input type="checkbox" name="primary" value="1"> Make primary</label>
                    <div class="doc-actions-buttons"><button type="submit" class="btn btn-secondary btn-sm"><x-icon name="plus"/> Add domain</button></div>
                </form>
            </div>
        </div>

        <aside class="stack">
            @unless ($tenant->is_landlord)
                <div class="card"><div class="card-header"><h2 class="card-title">Access</h2></div>
                    @if ($tenant->status === 'suspended')
                        <form method="POST" action="{{ route('tenants.activate', $tenant) }}" class="card-body" data-confirm="Reactivate {{ $tenant->name }}?" data-confirm-button="Reactivate" data-confirm-tone="primary">@csrf
                            <button class="btn btn-primary btn-sm"><x-icon name="check"/> Reactivate</button></form>
                    @elseif ($tenant->status === 'active')
                        <form method="POST" action="{{ route('tenants.suspend', $tenant) }}" class="card-body" novalidate data-confirm="Suspend {{ $tenant->name }}? Nobody there can sign in until it is reactivated.">@csrf
                            @include('partials.forms.field', ['name' => 'reason', 'label' => 'Reason', 'required' => true, 'maxlength' => 255, 'placeholder' => 'e.g. Subscription unpaid'])
                            <button class="btn btn-danger btn-sm mt-1"><x-icon name="lock"/> Suspend</button></form>
                    @endif
                </div>
            @endunless
            <div class="card"><div class="card-header"><h2 class="card-title">History</h2></div><div class="card-body small stack-sm">
                @forelse ($tenant->events as $e)
                    <div><span class="strong">{{ str_replace('_', ' ', ucfirst($e->event)) }}</span> <span class="muted">· {{ local_datetime($e->created_at) }}{{ $e->by ? ' · ' . $e->by : '' }}</span>
                        @if ($e->event === 'suspended' && ($e->data['reason'] ?? null))<div class="muted">{{ $e->data['reason'] }}</div>@endif</div>
                @empty<div class="muted">Nothing yet.</div>@endforelse
            </div></div>
        </aside>
    </div>
@endsection
