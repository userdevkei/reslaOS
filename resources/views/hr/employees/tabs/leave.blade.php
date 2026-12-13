<div class="card">
    <div class="card-header"><h2 class="card-title">Balances {{ now()->year }}</h2>
        @can('hr.leave.manage')<a href="{{ route('hr.leave.create', ['employee' => $emp->id]) }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> Leave on behalf</a>@endcan</div>
    <div class="card-body">@include('hr.leave.partials.balances', ['summary' => $summary])</div>
    @can('hr.leave.manage')
        <form method="POST" action="{{ route('hr.leave.adjust', $emp) }}" class="card-footer-bar inline-form" novalidate>@csrf
            <span class="small strong">Adjust</span>
            <select name="leave_type_id" class="input input-sm" aria-label="Type">@foreach ($types as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
            <input type="number" name="year" class="input" value="{{ now()->year }}" aria-label="Year" style="max-width:90px">
            <input type="number" step="0.5" name="days" class="input" placeholder="± days" aria-label="Days" style="max-width:100px" required>
            <input type="text" name="note" class="input" placeholder="Reason (e.g. opening balance from old system)" maxlength="255" required aria-label="Reason">
            <button type="submit" class="btn btn-secondary btn-sm">Post</button></form>
    @endcan
</div>
<div class="card">
    <div class="card-header"><h2 class="card-title">Requests</h2></div>
    <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[2,"desc"]]'>
        <thead><tr><th>No.</th><th>Type</th><th>From</th><th>To</th><th data-class="text-end">Days</th><th>Status</th></tr></thead>
        <tbody>@foreach ($requests as $r)
            <tr><td class="mono"><a href="{{ route('hr.leave.show', $r) }}">{{ $r->number }}</a></td><td>{{ $r->type->name }}</td>
                <td data-order="{{ $r->start_date->format('Ymd') }}">{{ $r->start_date->format('d M Y') }}</td><td>{{ $r->end_date->format('d M Y') }}</td><td>{{ (float) $r->days }}</td><td>{!! $r->statusBadge() !!}</td></tr>
        @endforeach</tbody>
    </table></div>
</div>
<div class="card">
    <div class="card-header"><h2 class="card-title">Ledger {{ now()->year }}</h2><span class="small muted">Every change to a balance. Entries are never edited.</span></div>
    <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"desc"]]'>
        <thead><tr><th>Date</th><th>Type</th><th>Entry</th><th data-class="text-end">Days</th><th>Note</th></tr></thead>
        <tbody>@foreach ($ledger as $l)
            <tr><td data-order="{{ $l->created_at?->format('YmdHis') }}">{{ $l->entry_date->format('d M Y') }}</td><td>{{ $l->type->name }}</td><td>{{ ucfirst($l->kind) }}</td>
                <td class="{{ (float) $l->days < 0 ? 'text-danger' : '' }}">{{ (float) $l->days > 0 ? '+' : '' }}{{ (float) $l->days }}</td><td class="small wrap">{{ $l->note }}</td></tr>
        @endforeach</tbody>
    </table></div>
</div>
