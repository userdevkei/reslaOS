<form method="POST" action="{{ route('profile.password') }}" class="card" data-loading novalidate>
    @csrf @method('PUT')
    <div class="card-header"><h2 class="card-title">Change password</h2></div>
    <div class="card-body">
        <div class="form-grid">
            <div class="span-2">
                @include('partials.forms.password', ['name' => 'current_password', 'label' => 'Current password', 'required' => true, 'autocomplete' => 'current-password'])
            </div>
            @include('partials.forms.password', ['name' => 'password', 'label' => 'New password', 'required' => true,
                'hint' => 'At least 10 characters with upper and lower case letters, a number and a symbol.'])
            @include('partials.forms.password', ['name' => 'password_confirmation', 'label' => 'Confirm new password', 'required' => true])
        </div>
    </div>
    <div class="card-footer-bar">
        <button type="submit" class="btn btn-primary" data-loading-text="Changing…"><x-icon name="lock"/> Change password</button>
        <span class="muted small">Your other devices will be signed out.</span>
    </div>
</form>

<div class="card">
    <div class="card-header"><h2 class="card-title">Where you're signed in</h2></div>
    @if (! $sessionsSupported)
        <div class="empty">Session list needs SESSION_DRIVER=database.</div>
    @else
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[2,"desc"]]' data-searching="false">
                <thead><tr><th>Device</th><th>IP address</th><th>Last active</th></tr></thead>
                <tbody>
                @foreach ($sessions as $s)
                    <tr>
                        <td>{{ $s['device'] }} @if ($s['current'])<span class="badge badge-success">This device</span>@endif</td>
                        <td class="mono">{{ $s['ip'] ?? '—' }}</td>
                        <td data-order="{{ $s['last']->timestamp }}">{{ local_datetime($s['last']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if (count($sessions) > 1)
            <form method="POST" action="{{ route('profile.sessions.destroy') }}" class="card-footer-bar inline-form" novalidate>
                @csrf @method('DELETE')
                <div class="grow">
                    @include('partials.forms.password', ['name' => 'session_password', 'label' => 'Confirm with your password', 'autocomplete' => 'current-password'])
                </div>
                <button type="submit" class="btn btn-secondary"><x-icon name="logout"/> Sign out other sessions</button>
            </form>
        @endif
    @endif
</div>
