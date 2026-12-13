<div class="card">
    <div class="card-header"><h2 class="card-title">Last two months</h2>@can('hr.attendance')<a href="{{ route('hr.attendance.index') }}" class="btn btn-secondary btn-sm">Register</a>@endcan</div>
    <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"desc"]]'>
        <thead><tr><th>Date</th><th>Status</th><th>In</th><th>Out</th><th data-class="text-end">Hours</th><th data-class="text-end">OT normal</th><th data-class="text-end">OT rest</th><th>Source</th><th>Note</th></tr></thead>
        <tbody>@foreach ($records as $r)
            <tr><td data-order="{{ $r->date->format('Ymd') }}">{{ $r->date->format('D d M') }}</td>
                <td>{{ config("hr.attendance.statuses.{$r->status}") }}{{ $r->excused && in_array($r->status, ['absent', 'half_day'], true) ? ' (excused)' : '' }}</td>
                <td>{{ $r->clock_in ? substr($r->clock_in, 0, 5) : '—' }}</td><td>{{ $r->clock_out ? substr($r->clock_out, 0, 5) : '—' }}</td><td>{{ $r->hours !== null ? (float) $r->hours : '—' }}</td>
                <td>{{ (float) $r->overtime_normal ?: '' }}</td><td>{{ (float) $r->overtime_rest ?: '' }}</td><td class="small">{{ $r->source }}{{ $r->locked_by_run_id ? ' · paid' : '' }}</td><td class="small wrap">{{ $r->note }}</td></tr>
        @endforeach</tbody>
    </table></div>
</div>
