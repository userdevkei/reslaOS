<div class="card"><div class="dt-wrap">
    <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"desc"]]'>
        <thead><tr><th>Event</th><th>Effective</th><th>Change</th><th>Reason</th><th>By</th><th>Status</th></tr></thead>
        <tbody>
        @foreach ($events as $ev)
            <tr>
                <td class="strong">@if ($ev->type === 'hire'){{ 'Hired' }}@else<a href="{{ route('hr.events.show', $ev) }}">{{ $ev->typeLabel() }}</a>@endif<div class="muted small mono">{{ $ev->number }}</div></td>
                <td data-order="{{ $ev->effective_date->format('Ymd') }}">{{ $ev->effective_date->format('d M Y') }}</td>
                <td class="small wrap">@include('hr.events.partials.changes', ['event' => $ev])</td>
                <td class="small wrap">{{ \Illuminate\Support\Str::limit($ev->reason, 90) }}</td>
                <td class="small">{{ $ev->creator?->name ?? '—' }}</td>
                <td>{!! $ev->statusBadge() !!}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div></div>
