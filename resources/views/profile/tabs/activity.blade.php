<div class="card">
    <div class="card-header"><h2 class="card-title">My activity</h2><span class="muted small">Your latest 200 recorded actions</span></div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"desc"]]'>
            <thead><tr><th>When</th><th>Event</th><th>What</th><th>IP address</th>@can('audit.view')<th data-orderable="false" data-searchable="false" data-class="text-end"></th>@endcan</tr></thead>
            <tbody>
            @foreach ($activity as $log)
                <tr>
                    <td data-order="{{ $log->seq }}">{{ local_datetime($log->created_at) }}</td>
                    <td><span class="badge badge-{{ $log->event_tone }}">{{ $log->event_label }}</span></td>
                    <td class="cell-wrap">{{ $log->description }}</td>
                    <td class="mono">{{ $log->ip_address ?? '—' }}</td>
                    @can('audit.view')<td><a href="{{ route('audit.show', $log) }}" class="btn btn-secondary btn-sm">Details</a></td>@endcan
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
