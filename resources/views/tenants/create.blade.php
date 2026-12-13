@extends('layouts.app')
@section('title', 'New tenant')
@section('content')
    <div class="page-header"><div><a href="{{ route('tenants.index') }}" class="back-link"><x-icon name="arrow-left"/> Tenants</a><h1>New tenant</h1>
        <p>Creates the company's own database, loads reference data and its first administrator. Takes up to a minute.</p></div></div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    <form method="POST" action="{{ route('tenants.store') }}" class="stack" data-loading novalidate autocomplete="off">@csrf
        <div class="card"><div class="card-header"><h2 class="card-title">Company</h2></div><div class="card-body"><div class="form-grid">
            @include('partials.forms.field', ['name' => 'name', 'label' => 'Company name', 'required' => true, 'maxlength' => 150, 'placeholder' => 'Mombasa Motors Ltd'])
            @include('partials.forms.field', ['name' => 'slug', 'label' => 'Short name', 'required' => true, 'maxlength' => 40, 'placeholder' => 'mombasa_motors',
                'hint' => 'Lower-case letters, digits and _. Database: ' . config('tenancy.database_prefix') . '<short name>. Cannot be changed later.'])
            @include('partials.forms.field', ['name' => 'domains', 'label' => 'Domain(s)', 'required' => true, 'full' => true, 'placeholder' => 'erp.mombasamotors.co.ke',
                'hint' => 'The address(es) their staff will open. Separate several with a space or comma; the first is the primary one. Point their DNS to this server and add them to the SSL certificate.'])
        </div></div></div>
        <div class="card"><div class="card-header"><h2 class="card-title">Modules</h2><span class="muted small">Can be changed at any time</span></div>
            <div class="card-body">@include('tenants.partials.modules', ['modules' => $modules, 'selected' => ['inventory', 'sales', 'finance']])</div></div>
        <div class="card"><div class="card-header"><h2 class="card-title">First administrator</h2><span class="muted small">Manages their own users and roles</span></div>
            <div class="card-body"><div class="form-grid">@include('tenants.partials.admin-fields')</div></div>
            <div class="card-footer-bar doc-actions"><span class="small muted">Their administrator can never see or create other tenants.</span>
                <div class="doc-actions-buttons"><a href="{{ route('tenants.index') }}" class="btn btn-secondary btn-sm">Cancel</a>
                    <button type="submit" class="btn btn-primary btn-sm" data-loading-text="Setting up…"><x-icon name="check"/> Create tenant</button></div></div>
        </div>
    </form>
@endsection
