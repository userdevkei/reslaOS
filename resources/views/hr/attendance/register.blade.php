@extends('layouts.app')
@section('title', 'Attendance')

@section('content')
    <div class="page-header">
        <div><h1>Attendance — {{ $date->format('l d M Y') }}</h1>
            <p>Blank rows are not saved. Approved leave fills itself in. Days in an approved payroll are locked.@if ($holiday) <span class="badge badge-info">{{ $holiday->name }}</span>@endif</p></div>
        <div class="header-actions">
            <a href="{{ route('hr.attendance.summary') }}" class="btn btn-secondary btn-sm">Monthly summary</a>
            <details class="inline-pop"><summary class="btn btn-secondary btn-sm"><x-icon name="download"/> Excel</summary>
                <div class="inline-pop-body stack-sm">
                    <form method="GET" action="{{ route('hr.attendance.template') }}" class="stack-sm">
                        <label class="small">From <input type="date" name="from" class="input" value="{{ $date->copy()->startOfMonth()->toDateString() }}"></label>
                        <label class="small">To <input type="date" name="to" class="input" value="{{ min($date->copy()->endOfMonth(), today())->toDateString() }}"></label>
                        <input type="hidden" name="branch" value="{{ $branch }}"><button class="btn btn-secondary btn-sm" type="submit">Download template</button></form>
                    <form method="POST" action="{{ route('hr.attendance.import') }}" enctype="multipart/form-data" class="stack-sm">@csrf
                        <input type="file" name="file" accept=".xlsx,.xls,.csv" class="input" required aria-label="File"><button class="btn btn-primary btn-sm" type="submit">Upload</button></form>
                </div></details>
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    @if (session('import_errors'))<div class="card"><div class="card-body small">@foreach (array_slice(session('import_errors'), 0, 50, true) as $line => $msg)<div>Row {{ $line }}: {{ $msg }}</div>@endforeach</div></div>@endif

    <form method="GET" class="inline-search mb-1">
        <a href="?date={{ $date->copy()->subDay()->toDateString() }}&branch={{ $branch }}" class="btn btn-ghost btn-sm">‹</a>
        <input type="date" name="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" class="input" aria-label="Date">
        <select name="branch" class="input input-sm" aria-label="Branch"><option value="">All branches</option>@foreach ($branches as $id => $n)<option value="{{ $id }}" @selected($branch === $id)>{{ $n }}</option>@endforeach</select>
        <button class="btn btn-secondary btn-sm">Show</button>
        @if ($date->lt(today()))<a href="?date={{ $date->copy()->addDay()->toDateString() }}&branch={{ $branch }}" class="btn btn-ghost btn-sm">›</a>@endif
    </form>

    <form method="POST" action="{{ route('hr.attendance.save') }}" class="card" novalidate>
        @csrf <input type="hidden" name="date" value="{{ $date->toDateString() }}"><input type="hidden" name="branch" value="{{ $branch }}">
        <div class="card-header"><h2 class="card-title">{{ $employees->count() }} employees</h2>
            <div class="inline-form"><button type="button" class="btn btn-ghost btn-sm" data-fill="present">Mark blanks present</button><button type="submit" class="btn btn-primary btn-sm">Save register</button></div></div>
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm att-grid">
            <thead><tr><th>Employee</th><th>Department</th><th>Status</th><th>In</th><th>Out</th><th>OT normal (h)</th><th>OT rest (h)</th><th>Excused</th><th>Note</th></tr></thead>
            <tbody>@foreach ($employees as $e)
                @php $r = $records[$e->id] ?? null; $lock = $r?->locked_by_run_id || $r?->source === 'leave'; $k = "rows[{$e->id}]"; @endphp
                <tr class="{{ $lock ? 'row-muted' : '' }}">
                    <td class="strong">{{ $e->name }}<div class="muted small mono">{{ $e->number }}</div></td><td class="small">{{ $e->department?->name }}</td>
                    <td><select name="{{ $k }}[status]" class="input input-sm" data-att-status @disabled($lock) aria-label="Status"><option value=""></option>
                        @foreach (config('hr.attendance.statuses') as $sv => $sl)<option value="{{ $sv }}" @selected(($r->status ?? ($holiday ? 'holiday' : '')) === $sv)>{{ $sl }}</option>@endforeach</select>
                        @if ($lock)<div class="small muted">{{ $r->source === 'leave' ? $r->note : 'Paid' }}</div>@endif</td>
                    <td><input type="time" name="{{ $k }}[clock_in]" class="input" value="{{ $r?->clock_in ? substr($r->clock_in, 0, 5) : '' }}" @disabled($lock) aria-label="In"></td>
                    <td><input type="time" name="{{ $k }}[clock_out]" class="input" value="{{ $r?->clock_out ? substr($r->clock_out, 0, 5) : '' }}" @disabled($lock) aria-label="Out"></td>
                    <td><input type="number" step="0.25" min="0" max="16" name="{{ $k }}[overtime_normal]" class="input" value="{{ $r && (float) $r->overtime_normal ? (float) $r->overtime_normal : '' }}" @disabled($lock) aria-label="OT normal"></td>
                    <td><input type="number" step="0.25" min="0" max="24" name="{{ $k }}[overtime_rest]" class="input" value="{{ $r && (float) $r->overtime_rest ? (float) $r->overtime_rest : '' }}" @disabled($lock) aria-label="OT rest"></td>
                    <td><input type="hidden" name="{{ $k }}[excused]" value="0" @disabled($lock)><input type="checkbox" name="{{ $k }}[excused]" value="1" @checked($r?->excused) @disabled($lock) aria-label="Excused"></td>
                    <td><input type="text" name="{{ $k }}[note]" class="input" value="{{ $r?->note }}" maxlength="255" @disabled($lock) aria-label="Note"></td>
                </tr>
            @endforeach</tbody></table></div>
    </form>
@endsection

@push('scripts')
<script>
    document.addEventListener('click', function (e) {
        if (!e.target.closest('[data-fill]')) return;
        document.querySelectorAll('[data-att-status]').forEach(function (s) {
            if (s.disabled || s.value) return;
            var c = window.RESLA && RESLA.choices(s);
            c ? c.setChoiceByValue('present') : (s.value = 'present');
        });
    });
</script>
@endpush
