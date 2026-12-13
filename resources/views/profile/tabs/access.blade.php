<div class="card">
    <div class="card-header">
        <h2 class="card-title">What you can do</h2>
        <span class="muted small">{{ $user->is_platform_admin ? 'Super admin: every permission.' : 'Combined from your roles.' }}</span>
    </div>
    @if (! $groups)
        <div class="empty">You have no permissions yet. Ask an administrator to assign you a role.</div>
    @else
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"asc"]]'>
                <thead><tr><th>Area</th><th>Permission</th><th>Key</th></tr></thead>
                <tbody>
                @foreach ($groups as $group)
                    @foreach ($group['permissions'] as $key => $label)
                        <tr><td class="strong">{{ $group['label'] }}</td><td>{{ $label }}</td><td class="mono muted">{{ $key }}</td></tr>
                    @endforeach
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
