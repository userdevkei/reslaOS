@extends('layouts.app')
@section('title', $client->exists ? $client->name : 'New API client')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('api-clients.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to API clients</a>
            <h1>{{ $client->exists ? $client->name : 'New API client' }}</h1>
            <p>{{ $client->exists ? 'Key prefix ' . $client->key_prefix . ' · ' . $client->statusLabel() : 'The key is shown once after saving.' }}</p>
        </div>
    </div>

    @if (session('new_api_key'))
        <div class="card key-reveal">
            <div class="card-body">
                <h2 class="card-title mb-2"><x-icon name="key"/> Copy this key now</h2>
                <p class="muted small">It is stored only as a hash and will never be shown again. Send it as <code>Authorization: Bearer &lt;key&gt;</code>.</p>
                <div class="copy-field">
                    <input class="input mono" readonly value="{{ session('new_api_key') }}" aria-label="API key">
                    <button type="button" class="btn btn-primary" data-copy="{{ session('new_api_key') }}"><x-icon name="copy"/> Copy</button>
                </div>
            </div>
        </div>
    @endif

    <div class="settings-grid mt-3">
        <form method="POST" action="{{ $client->exists ? route('api-clients.update', $client) : route('api-clients.store') }}" class="stack" data-loading novalidate>
            @csrf
            @if ($client->exists) @method('PUT') @endif

            <div class="card">
                <div class="card-header"><h2 class="card-title">Client</h2></div>
                <div class="card-body">
                    <div class="form-grid">
                        @include('partials.forms.field', ['name' => 'name', 'label' => 'Name', 'value' => $client->name, 'required' => true, 'maxlength' => 120, 'placeholder' => 'e.g. Website checkout'])
                        @include('partials.forms.field', ['name' => 'rate_limit_per_minute', 'label' => 'Rate limit (requests / minute)', 'type' => 'number', 'value' => $client->rate_limit_per_minute, 'required' => true])
                        @include('partials.forms.field', ['name' => 'expires_at', 'label' => 'Expires on', 'type' => 'date', 'value' => $client->expires_at?->setTimezone(setting('preferences.timezone'))->format('Y-m-d'), 'hint' => 'Optional. Leave blank for no expiry.'])
                        @include('partials.forms.field', ['name' => 'allowed_ips', 'label' => 'Allowed IPs / CIDR ranges', 'type' => 'textarea', 'full' => true,
                                 'value' => implode("\n", $client->allowed_ips ?? []), 'hint' => 'One per line, e.g. 41.90.12.7 or 10.0.0.0/24. Leave blank to allow any IP.'])
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h2 class="card-title">Scopes</h2></div>
                <div class="card-body">
                    @php $selected = old('scopes', $client->scopes ?? []); @endphp
                    <div class="check-grid">
                        @foreach (config('integrations.api_scopes') as $scope => $label)
                            <label class="check">
                                <input type="checkbox" name="scopes[]" value="{{ $scope }}" @checked(in_array($scope, $selected, true))>
                                <span><span class="mono">{{ $scope }}</span> — {{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('scopes')<span class="error">{{ $message }}</span>@enderror
                </div>
            </div>

            <div class="form-actions">
                <a href="{{ route('api-clients.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary" data-loading-text="Saving…"><x-icon name="check"/> {{ $client->exists ? 'Save' : 'Create and show key' }}</button>
            </div>
        </form>

        @if ($client->exists)
            <div class="stack">
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Usage</h2></div>
                    <div class="card-body">
                        <dl class="kv">
                            <dt>Status</dt><dd>{{ $client->statusLabel() }}</dd>
                            <dt>Last used</dt><dd>{{ local_datetime($client->last_used_at) }}</dd>
                            <dt>Last IP</dt><dd class="mono">{{ $client->last_used_ip ?? '—' }}</dd>
                            <dt>Created</dt><dd>{{ local_datetime($client->created_at) }}</dd>
                        </dl>
                    </div>
                </div>
                @unless ($client->revoked_at)
                    <div class="card">
                        <div class="card-header"><h2 class="card-title">Key</h2></div>
                        <div class="card-body stack">
                            <form method="POST" action="{{ route('api-clients.rotate', $client) }}" data-confirm="Issue a new key? The current key stops working immediately." data-confirm-button="Rotate key">
                                @csrf
                                <button type="submit" class="btn btn-secondary btn-block"><x-icon name="refresh"/> Rotate key</button>
                            </form>
                            <form method="POST" action="{{ route('api-clients.revoke', $client) }}" data-confirm="Revoke {{ $client->name }}? This cannot be undone." data-confirm-button="Revoke">
                                @csrf
                                <button type="submit" class="btn btn-ghost-danger btn-block"><x-icon name="trash"/> Revoke</button>
                            </form>
                        </div>
                    </div>
                @endunless
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Try it</h2></div>
                    <div class="card-body">
                        <pre class="code-block">curl {{ url('/api/v1/ping') }} \
  -H "Authorization: Bearer {{ $client->key_prefix }}_…"</pre>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection
