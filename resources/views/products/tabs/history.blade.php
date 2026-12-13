<div class="card">
    <div class="card-header"><h2 class="card-title">History</h2><span class="muted small">Changes to the product, its specs, numbers, fitment, images, documents and supersession links (latest 100)</span></div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"desc"]]'>
            <thead><tr><th>When</th><th>Event</th><th>What</th><th>Who</th><th data-orderable="false" data-searchable="false" data-class="text-end"></th></tr></thead>
            <tbody>
            @foreach ($history as $log)
                <tr>
                    <td data-order="{{ $log->seq }}">{{ local_datetime($log->created_at) }}</td>
                    <td><span class="badge badge-{{ $log->event_tone }}">{{ $log->event_label }}</span></td>
                    <td class="cell-wrap">{{ $log->description }}</td>
                    <td>{{ $log->causer_name ?? 'System' }}</td>
                    <td><a href="{{ route('audit.show', $log) }}" class="btn btn-secondary btn-sm">Details</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
