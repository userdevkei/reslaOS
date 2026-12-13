@extends('layouts.app')
@section('title', $connector->label())

@section('content')
    @php
        $def      = $connector->definition();
        $canEdit  = auth()->user()->can('integrations.manage');
        $driverDf = $connector->driverDefinition();
    @endphp

    <div class="page-header">
        <div>
            <a href="{{ route('integrations.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to integrations</a>
            <h1>{{ $connector->label() }}</h1>
            <p>{{ $def['description'] }}</p>
        </div>
        <div class="header-actions">
            @if ($connector->enabled)<span class="badge badge-success">Enabled</span>@else<span class="badge">Disabled</span>@endif
            <span class="badge badge-{{ ['ok' => 'success', 'error' => 'danger'][$connector->status] ?? 'neutral' }}">{{ ['ok' => 'Healthy', 'error' => 'Failing'][$connector->status] ?? 'Not tested' }}</span>
        </div>
    </div>

    @if ($connector->key === 'etims')
        <div class="notice"><x-icon name="alert"/><span>
            @if ($connector->driver === 'oscu' && $connector->isLive())
                Live OSCU: invoices are signed by KRA. Only switch to Live after KRA has certified the integration in the sandbox.
            @elseif ($connector->driver === 'oscu')
                Sandbox OSCU: KRA test environment. Signed numbers are not valid tax invoices.
            @elseif ($connector->driver === 'simulator')
                Simulator: dummy CU numbers for development. Never use for real customers.
            @else
                Manual: invoices are signed on the KRA eTIMS portal and the CU number is typed back in. Switch to OSCU once the GavaConnect app and device are ready.
            @endif
            @unless ($connector->enabled) Connector disabled: the <code>ETIMS_DRIVER</code> value in .env applies ({{ config('finance.etims.driver') }}).@endunless
        </span></div>
    @endif

    <div class="settings-grid">
        <form method="POST" action="{{ route('integrations.update', $connector->key) }}" class="stack" data-loading novalidate autocomplete="off">
            @csrf
            @method('PUT')

            <div class="card">
                <div class="card-header"><h2 class="card-title">Connection</h2></div>
                <div class="card-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="label" for="f_driver">Provider / driver</label>
                            <select id="f_driver" name="driver" @disabled(! $canEdit)>
                                @foreach ($def['drivers'] as $key => $driver)
                                    <option value="{{ $key }}" @selected(old('driver', $connector->driver) === $key)>{{ $driver['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        @php $envDrivers = collect($def['drivers'])->filter(fn ($d) => ! empty($d['environments']))->keys()->implode('|'); @endphp
                        @if ($envDrivers)
                            <div class="form-group" data-show-if="driver:{{ $envDrivers }}">
                                <label class="label" for="f_environment">Environment</label>
                                <select id="f_environment" name="environment" @disabled(! $canEdit)>
                                    <option value="sandbox" @selected(old('environment', $connector->environment) === 'sandbox')>Sandbox (test)</option>
                                    <option value="live" @selected(old('environment', $connector->environment) === 'live')>Live (real money / messages)</option>
                                </select>
                            </div>
                        @endif
                    </div>
                    @include('partials.forms.switch', ['name' => 'enabled', 'label' => 'Enabled', 'checked' => $connector->enabled, 'disabled' => ! $canEdit,
                             'hint' => 'When disabled, modules using this connector show a clear "not configured" message instead of failing silently.'])
                </div>
            </div>

            @foreach ($def['drivers'] as $driverKey => $driver)
                @php $saved = $connector->driverSettings($driverKey); @endphp
                <div class="card" data-show-if="driver:{{ $driverKey }}">
                    <div class="card-header"><h2 class="card-title">{{ $driver['label'] }} settings</h2></div>
                    <div class="card-body">
                        @if (empty($driver['fields']))
                            <p class="muted mb-0">No settings needed. Calls are simulated and logged; nothing leaves the server.</p>
                        @else
                            <div class="form-grid">
                                @foreach ($driver['fields'] as $name => $field)
                                    @php
                                        $input    = "settings[{$driverKey}][{$name}]";
                                        $errorKey = "settings.{$driverKey}.{$name}";
                                        $id       = "f_{$driverKey}_{$name}";
                                        $isSecret = ! empty($field['secret']);
                                        $value    = $isSecret ? '' : old($errorKey, $saved[$name] ?? (! empty($field['generate']) ? \Illuminate\Support\Str::random(32) : ($field['default'] ?? '')));
                                    @endphp
                                    <div class="form-group">
                                        <label class="label" for="{{ $id }}">{{ $field['label'] }}@if (! empty($field['required'])) <span class="req">*</span>@endif</label>
                                        @if (($field['type'] ?? 'text') === 'select')
                                            <select id="{{ $id }}" name="{{ $input }}" @disabled(! $canEdit)>
                                                @foreach ($field['options'] as $optValue => $optLabel)
                                                    <option value="{{ $optValue }}" @selected((string) old($errorKey, $saved[$name] ?? ($field['default'] ?? '')) === (string) $optValue)>{{ $optLabel }}</option>
                                                @endforeach
                                            </select>
                                        @else
                                            <input id="{{ $id }}" name="{{ $input }}" class="input @error($errorKey) is-invalid @enderror"
                                                   type="{{ $isSecret ? 'password' : (($field['type'] ?? 'text') === 'number' ? 'number' : (($field['type'] ?? 'text') === 'email' ? 'email' : 'text')) }}"
                                                   value="{{ $value }}"
                                                   placeholder="{{ $isSecret && filled($saved[$name] ?? null) ? '•••••••• saved — leave blank to keep' : ($field['placeholder'] ?? '') }}"
                                                   autocomplete="{{ $isSecret ? 'new-password' : 'off' }}" @disabled(! $canEdit)>
                                        @endif
                                        @if (! empty($field['hint']))<span class="hint">{{ $field['hint'] }}</span>@endif
                                        @error($errorKey)<span class="error">{{ $message }}</span>@enderror
                                    </div>
                                @endforeach
                            </div>
                            <p class="hint mt-2">Secrets are encrypted with the application key and never shown again.</p>
                        @endif
                    </div>
                    @if ($canEdit)
                        <div class="card-footer-bar card-actions">
                            <a href="{{ route('integrations.index') }}" class="btn btn-secondary btn-sm">Cancel</a>
                            <button type="submit" class="btn btn-primary btn-sm" data-loading-text="Saving…"><x-icon name="check"/> Save</button>
                        </div>
                    @endif
                </div>
            @endforeach

        </form>

        <div class="stack">
            @if ($canEdit)
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Test connection</h2></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('integrations.test', $connector->key) }}" data-loading>
                            @csrf
                            @if ($connector->key === 'email')
                                @include('partials.forms.field', ['name' => 'email', 'label' => 'Send test email to', 'type' => 'email', 'value' => auth()->user()->email])
                            @elseif ($connector->key === 'sms')
                                @include('partials.forms.field', ['name' => 'phone', 'label' => 'Send test SMS to', 'type' => 'tel', 'placeholder' => '0712 345 678',
                                    'hint' => $connector->driver === 'brevo' ? 'Checks the API key and SMS credits first. Leave blank to check only (nothing is sent).' : "Sandbox: use Africa's Talking simulator numbers."])
                            @elseif ($connector->key === 'maps')
                                @include('partials.forms.field', ['name' => 'address', 'label' => 'Geocode address', 'value' => 'Kitengela, Kenya'])
                            @else
                                <p class="muted small">{{ ['whatsapp' => 'Reads your WhatsApp phone number profile. Nothing is sent.', 'daraja' => 'Requests a Daraja access token. No money moves.', 'etims' => 'OSCU: gets a GavaConnect token, then calls selectCodeList with an initialised device. Nothing is invoiced.'][$connector->key] ?? '' }}</p>
                            @endif
                            <p class="hint">Uses the <strong>saved</strong> settings — save first.</p>
                            <button type="submit" class="btn btn-secondary btn-block" data-loading-text="Testing…"><x-icon name="send"/> Run test</button>
                        </form>
                        @if ($connector->last_checked_at)
                            <p class="muted small mt-2 mb-0">Last test {{ local_datetime($connector->last_checked_at) }}: {{ $connector->status === 'ok' ? 'passed' : 'failed' }}@if ($connector->last_error) — {{ $connector->last_error }}@endif</p>
                        @endif
                    </div>
                </div>
            @endif

            @if (! empty($driverDf['webhooks']))
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Webhook URLs</h2></div>
                    <div class="card-body stack">
                        <p class="hint mb-0">Register these with the provider. Each contains a secret token; requests with a wrong token get 404. Must be reachable over public HTTPS.</p>
                        @foreach ($driverDf['webhooks'] as $event => $label)
                            <div class="form-group mb-0">
                                <span class="label">{{ $label }}</span>
                                <div class="copy-field">
                                    <input class="input mono" readonly value="{{ $connector->webhookUrl($event) }}" aria-label="{{ $label }}">
                                    <button type="button" class="btn btn-secondary btn-icon" data-copy="{{ $connector->webhookUrl($event) }}" aria-label="Copy"><x-icon name="copy"/></button>
                                </div>
                            </div>
                        @endforeach
                        @if ($connector->key === 'whatsapp')
                            <p class="hint mb-0">Meta also asks for the <strong>verify token</strong> shown in the settings. Subscribe to the <code>messages</code> field.</p>
                        @endif
                        @if ($connector->driver === 'brevo' && $connector->key === 'email')
                            <div class="hint mb-0">In Brevo: <strong>Transactional → Settings → Webhook → Add a new webhook</strong>, paste the URL and tick
                                <em>Hard bounced, Soft bounced, Blocked, Invalid email, Complaint (spam), Unsubscribed, Delivered</em>.
                                Bounces and complaints go to <a href="{{ route('integrations.email-suppressions.index') }}">Email suppressions</a>; spam complaints and unsubscribes also stop marketing to that person.
                                Authenticate your sending domain (SPF, DKIM, DMARC) in Brevo → Senders & IP first, or mail lands in spam.</div>
                        @elseif ($connector->driver === 'brevo' && $connector->key === 'sms')
                            <div class="hint mb-0">Each SMS carries this URL to Brevo, so delivery reports arrive without setup once the system is on public HTTPS.
                                You can also add it in Brevo as a transactional <strong>SMS</strong> webhook (events Sent, Delivered, Hard bounce, Soft bounce, Unsubscribed).</div>
                        @endif
                        @if ($canEdit)
                            @if ($connector->key === 'daraja')
                                <form method="POST" action="{{ route('integrations.daraja.register-c2b') }}"
                                      data-confirm="Register the C2B confirmation and validation URLs with Safaricom for short code {{ $connector->setting('shortcode') ?: '(not set)' }}?" data-confirm-button="Register" data-confirm-tone="primary">
                                    @csrf
                                    <button type="submit" class="btn btn-secondary btn-block"><x-icon name="link"/> Register C2B URLs with Safaricom</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('integrations.rotate-token', $connector->key) }}"
                                  data-confirm="Generate new webhook URLs? The current URLs stop working immediately and must be updated at the provider." data-confirm-button="Rotate token">
                                @csrf
                                <button type="submit" class="btn btn-ghost-danger btn-block"><x-icon name="refresh"/> Rotate webhook token</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif

            @can('integrations.logs')
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">Recent calls</h2>
                        <a href="{{ route('integrations.logs') }}" class="small">All logs</a>
                    </div>
                    @if ($logs->isEmpty())
                        <div class="empty">No calls yet.</div>
                    @else
                        <ul class="activity-list" data-paginate="5">
                            @foreach ($logs as $log)
                                <li>
                                    <span class="badge badge-{{ $log->status === 'success' ? 'success' : 'danger' }}">{{ $log->http_status ?? ucfirst($log->status) }}</span>
                                    <a href="{{ route('integrations.logs.show', $log) }}" class="activity-text mono">{{ $log->operation }}</a>
                                    <span class="muted small">{{ local_datetime($log->created_at) }}@if ($log->duration_ms !== null) · {{ $log->duration_ms }} ms @endif</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endcan
        </div>
    </div>

    @if ($connector->key === 'etims')
        @include('integrations.partials.etims-devices')
    @endif
@endsection
