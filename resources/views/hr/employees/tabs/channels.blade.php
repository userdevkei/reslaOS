{{-- M016: the employee's company mailbox and phone. Copies of their customer email, SMS, calls and WhatsApp land in the customer threads. --}}
@php
    $mailboxOn = $mailboxConnector->enabled;
    $waOn = $waConnector->enabled;
    $captureUrl = route('capture.store');
@endphp

@if (! $emp->user_id)
    <div class="alert alert-warning">Link a login to {{ $emp->first_name }} (Overview → Login) first: captured messages are attributed to the employee's user.</div>
@endif

@if (session('device_token'))
    <div class="card border-success">
        <div class="card-header"><h2 class="card-title"><x-icon name="key"/> Device token — shown once</h2></div>
        <div class="card-body stack">
            <div><span class="label">Token</span><input class="input mono" readonly value="{{ session('device_token') }}" onclick="this.select()"></div>
            <div><span class="label">Capture URL (POST)</span><input class="input mono" readonly value="{{ $captureUrl }}" onclick="this.select()"></div>
            <div><span class="label">URL for forwarder apps that cannot set headers</span><input class="input mono" readonly value="{{ $captureUrl }}?token={{ session('device_token') }}" onclick="this.select()"></div>
            <ol class="small mb-0">
                <li>On the phone, install the capture/forwarder app and allow SMS and call-log access.</li>
                <li>Set the webhook URL above, method POST, JSON body. Header <span class="mono">Authorization: Bearer &lt;token&gt;</span> (or use the ?token= URL).</li>
                <li>Restrict it to the company SIM. Messages from any other SIM, short codes (M-PESA, 40404…) and named senders are discarded by RESLA.</li>
                <li>Test: open <span class="mono">{{ route('capture.ping') }}?token=…</span> in the phone's browser — it should answer <span class="mono">"ok": true</span>.</li>
            </ol>
        </div>
    </div>
@endif

<div class="card">
    <div class="card-header"><h2 class="card-title"><x-icon name="message"/> Company channels</h2></div>
    <div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
        <thead><tr><th>Channel</th><th>Ownership</th><th>Capturing</th><th>Status</th><th>Last seen / synced</th><th data-orderable="false"></th></tr></thead>
        <tbody>
        @forelse ($channels as $ch)
            <tr class="{{ $ch->is_active ? '' : 'muted' }}">
                <td data-label="Channel"><span class="strong">{{ $ch->address }}</span>
                    <div class="small muted">{{ $ch->kind === 'mailbox' ? 'Mailbox · ' . (\App\Models\CommChannel::PROVIDERS['mailbox'][$ch->provider] ?? $ch->provider) : 'Phone' . ($ch->wa_phone_number_id ? ' · WhatsApp ' . $ch->wa_phone_number_id : '') }}</div></td>
                <td data-label="Ownership">{{ $ch->kind === 'phone' ? ucfirst($ch->ownership) : 'Company' }}
                    @if ($ch->kind === 'phone' && $ch->ownership === 'personal')
                        <div class="small {{ $ch->consent_at ? 'text-success' : 'text-danger' }}">{{ $ch->consent_at ? 'Acknowledged ' . $ch->consent_at->format('d M Y') : 'No acknowledgement — capture blocked' }}</div>
                    @endif</td>
                <td data-label="Capturing">
                    @if ($ch->kind === 'mailbox') Inbox & sent
                    @else {{ collect(['SMS' => $ch->capture_sms, 'Calls' => $ch->capture_calls, 'WhatsApp' => $ch->capture_whatsapp && $ch->wa_phone_number_id])->filter()->keys()->implode(', ') ?: 'Nothing' }}
                    @endif</td>
                <td data-label="Status">
                    @if (! $ch->is_active)<span class="badge">Inactive</span>
                    @elseif ($ch->last_error)<span class="badge badge-danger" title="{{ $ch->last_error }}">Error</span>
                    @elseif ($ch->kind === 'phone' && ! $ch->device_token_hash)<span class="badge badge-warning">No device token</span>
                    @else<span class="badge badge-success">Active</span>@endif
                    @if ($ch->wa_phone_number_id)<div class="small muted">WhatsApp: {{ str_replace('_', ' ', $ch->wa_status ?? '—') }}</div>@endif
                    @if ($ch->last_error)<div class="small text-danger">{{ \Illuminate\Support\Str::limit($ch->last_error, 90) }}</div>@endif</td>
                <td data-label="Last seen">{{ ($ch->kind === 'mailbox' ? $ch->last_synced_at : $ch->device_seen_at)?->diffForHumans() ?? 'Never' }}</td>
                <td class="text-end text-nowrap">
                    @if ($ch->is_active)
                        @if ($ch->kind === 'mailbox')
                            <form method="POST" action="{{ route('hr.employees.channels.sync', [$emp, $ch]) }}" class="d-inline">@csrf<button class="btn btn-ghost btn-sm" type="submit" @disabled(! $mailboxOn)>Sync now</button></form>
                        @else
                            <form method="POST" action="{{ route('hr.employees.channels.token', [$emp, $ch]) }}" class="d-inline" @if ($ch->device_token_hash) data-confirm="Issue a new token? The phone's current token stops working." @endif>@csrf<button class="btn btn-ghost btn-sm" type="submit">{{ $ch->device_token_hash ? 'New token' : 'Device token' }}</button></form>
                        @endif
                        <button class="btn btn-ghost btn-sm" type="button" data-toggle-target="#ch-edit-{{ $ch->id }}">Edit</button>
                        <form method="POST" action="{{ route('hr.employees.channels.destroy', [$emp, $ch]) }}" class="d-inline" data-confirm="Stop capturing {{ $ch->address }}? History stays in the threads.">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm" type="submit">Deactivate</button></form>
                    @endif
                </td>
            </tr>
            <tr id="ch-edit-{{ $ch->id }}" hidden data-no-cards><td colspan="6">
                <form method="POST" action="{{ route('hr.employees.channels.update', [$emp, $ch]) }}" novalidate>@csrf @method('PUT')
                    <div class="form-grid">
                        @if ($ch->kind === 'mailbox')
                            @include('partials.forms.select', ['name' => 'provider', 'id' => 'p_' . $ch->id, 'label' => 'Mail host', 'options' => \App\Models\CommChannel::PROVIDERS['mailbox'], 'value' => $ch->provider])
                            @include('partials.forms.field', ['name' => 'secret', 'id' => 's_' . $ch->id, 'label' => 'IMAP password (IMAP only)', 'type' => 'password', 'hint' => 'Leave blank to keep the saved one.', 'autocomplete' => 'new-password'])
                        @else
                            @include('partials.forms.select', ['name' => 'ownership', 'id' => 'o_' . $ch->id, 'label' => 'Device', 'options' => ['company' => 'Company phone', 'personal' => 'Personal phone (company SIM)'], 'value' => $ch->ownership])
                            @include('partials.forms.field', ['name' => 'wa_phone_number_id', 'id' => 'w_' . $ch->id, 'label' => 'WhatsApp phone number ID', 'value' => $ch->wa_phone_number_id, 'hint' => 'From WhatsApp Manager after onboarding this number (coexistence).'])
                            @include('partials.forms.switch', ['name' => 'capture_sms', 'label' => 'Capture SMS', 'checked' => $ch->capture_sms])
                            @include('partials.forms.switch', ['name' => 'capture_calls', 'label' => 'Capture call log', 'checked' => $ch->capture_calls])
                            @include('partials.forms.switch', ['name' => 'capture_whatsapp', 'label' => 'Capture WhatsApp', 'checked' => $ch->capture_whatsapp])
                        @endif
                        @include('partials.forms.switch', ['name' => 'is_active', 'label' => 'Active', 'checked' => $ch->is_active])
                    </div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Save</button></div>
                </form>
                @if ($ch->kind === 'phone' && $ch->ownership === 'personal' && ! $ch->consent_at)
                    <form method="POST" action="{{ route('hr.employees.channels.consent', [$emp, $ch]) }}" class="mt-2">@csrf
                        <label class="switch"><input type="hidden" name="confirm" value="0"><input type="checkbox" name="confirm" value="1"><span class="switch-ui"></span>
                            <span>{{ $emp->first_name }} signed the acknowledgement that only the company SIM's customer SMS/calls on this personal phone are copied to RESLA.</span></label>
                        <button type="submit" class="btn btn-secondary btn-sm mt-1">Record acknowledgement</button>
                    </form>
                @endif
            </td></tr>
        @empty
            <tr><td colspan="6" class="muted">No company mailbox or phone yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>

@if ($emp->user_id)
<div class="stack">
    <form method="POST" action="{{ route('hr.employees.channels.store', $emp) }}" class="card" novalidate>@csrf
        <input type="hidden" name="kind" value="mailbox">
        <div class="card-header"><h2 class="card-title"><x-icon name="plus"/> Company mailbox</h2></div>
        <div class="card-body">
            @unless ($mailboxOn)<div class="alert alert-warning small">Enable Integrations → Mailboxes (Microsoft 365, Google Workspace or IMAP) so RESLA can read and send from this mailbox.</div>@endunless
            <div class="form-grid">
                @include('partials.forms.field', ['name' => 'address', 'id' => 'mb_address', 'label' => 'Email address', 'type' => 'email', 'required' => true, 'value' => $emp->work_email])
                @include('partials.forms.select', ['name' => 'provider', 'id' => 'mb_provider', 'label' => 'Mail host', 'options' => \App\Models\CommChannel::PROVIDERS['mailbox'], 'value' => $mailboxConnector->driver])
                @include('partials.forms.field', ['name' => 'secret', 'id' => 'mb_secret', 'label' => 'IMAP password', 'type' => 'password', 'showIf' => 'provider:imap', 'autocomplete' => 'new-password', 'hint' => 'Only for IMAP/cPanel. Microsoft 365 and Google use the admin consent set on the connector.'])
            </div>
        </div>
        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Add mailbox</button></div>
    </form>

    <form method="POST" action="{{ route('hr.employees.channels.store', $emp) }}" class="card" novalidate>@csrf
        <input type="hidden" name="kind" value="phone">
        <div class="card-header"><h2 class="card-title"><x-icon name="plus"/> Company phone number</h2></div>
        <div class="card-body"><div class="form-grid">
            @include('partials.forms.field', ['name' => 'address', 'id' => 'ph_address', 'label' => 'Company number', 'required' => true, 'value' => $emp->phone, 'placeholder' => '+2547…'])
            @include('partials.forms.select', ['name' => 'ownership', 'id' => 'ph_ownership', 'label' => 'Device', 'options' => ['company' => 'Company phone', 'personal' => 'Personal phone (company SIM)'], 'value' => 'company'])
            @include('partials.forms.field', ['name' => 'wa_phone_number_id', 'id' => 'ph_wa', 'label' => 'WhatsApp phone number ID', 'hint' => $waOn ? 'Optional. After onboarding this number to the Cloud API (coexistence).' : 'Enable Integrations → WhatsApp first.'])
            @include('partials.forms.switch', ['name' => 'capture_sms', 'label' => 'Capture SMS', 'checked' => true])
            @include('partials.forms.switch', ['name' => 'capture_calls', 'label' => 'Capture call log', 'checked' => true])
            @include('partials.forms.switch', ['name' => 'capture_whatsapp', 'label' => 'Capture WhatsApp', 'checked' => true])
        </div>
        <p class="small muted mb-0">Personal phones: capture stays blocked until the employee's signed acknowledgement is recorded. iPhones cannot forward SMS/call logs — WhatsApp only.</p></div>
        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Add phone</button></div>
    </form>
</div>
@endif
