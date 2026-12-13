@extends('layouts.portal')
@section('title', 'Account')

@section('content')
    <div class="page-header"><div><h1>Account</h1><p>Your company details on file, your vehicles and your password.</p></div></div>
    <div class="grid grid-2">
        <div class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">{{ $customer->name }}</h2></div>
                <div class="card-body">
                    <dl class="kv">
                        <dt>Account</dt><dd>{{ $customer->code }}</dd>
                        <dt>KRA PIN</dt><dd>{{ $customer->kra_pin ?: '—' }}</dd>
                        <dt>Phone</dt><dd>{{ $customer->phone ?: '—' }}</dd>
                        <dt>Email</dt><dd>{{ $customer->email ?: '—' }}</dd>
                        <dt>Address</dt><dd>{{ trim(($customer->party?->address ?? '') . ' ' . ($customer->party?->city ?? '')) ?: '—' }}</dd>
                        <dt>Terms</dt><dd>{{ $customer->payment_mode === 'credit' ? $customer->credit_days . ' days credit' : 'Cash' }}</dd>
                        <dt>Branch</dt><dd>{{ $customer->branch?->name ?? '—' }}</dd>
                        @if ($customer->accountManager)<dt>Your contact</dt><dd>{{ $customer->accountManager->name }}@if ($customer->accountManager->phone)<div class="small muted">{{ $customer->accountManager->phone }}</div>@endif</dd>@endif
                    </dl>
                    <p class="hint mt-2">To change these details, contact us — they appear on your tax invoices.</p>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h2 class="card-title">Your vehicles</h2></div>
                @if ($vehicles->isEmpty())<div class="empty">No vehicles on file.</div>@else
                    <ul class="activity-list">@foreach ($vehicles as $v)<li><span class="activity-text strong">{{ $v->registration }}</span><span class="muted small">{{ $v->label() }}</span></li>@endforeach</ul>
                @endif
            </div>
        </div>
        <form method="POST" action="{{ route('profile.password') }}" class="card" novalidate autocomplete="off">@csrf @method('PUT')
            <div class="card-header"><h2 class="card-title">Change password</h2></div>
            <div class="card-body">
                <p class="muted small">Signed in as {{ auth()->user()->email }}.</p>
                <div class="form-group"><label class="label" for="current_password">Current password</label><input id="current_password" type="password" name="current_password" class="input @error('current_password') is-invalid @enderror" autocomplete="current-password" required>@error('current_password')<span class="error">{{ $message }}</span>@enderror</div>
                <div class="form-group"><label class="label" for="password">New password</label><input id="password" type="password" name="password" class="input @error('password') is-invalid @enderror" autocomplete="new-password" required>@error('password')<span class="error">{{ $message }}</span>@enderror
                    <span class="hint">At least 10 characters with upper and lower case, a number and a symbol.</span></div>
                <div class="form-group"><label class="label" for="password_confirmation">Confirm new password</label><input id="password_confirmation" type="password" name="password_confirmation" class="input" autocomplete="new-password" required></div>
            </div>
            <div class="card-footer-bar card-actions"><button class="btn btn-primary btn-sm"><x-icon name="lock"/> Update password</button></div>
        </form>
    </div>
@endsection
