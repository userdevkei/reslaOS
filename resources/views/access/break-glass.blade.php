@extends('layouts.app')
@section('title', 'Emergency access')
@section('content')
    <div class="page-header"><div><h1>Emergency access (break-glass)</h1>
        <p>Time-limited full access for an emergency. It needs a reason, every action taken is flagged in the audit log, and someone else reviews it within one working day.</p></div></div>

    @if ($active)
        <div class="card mb-1"><div class="card-body stack-sm">
            <div class="alert alert-error">Active until {{ local_datetime($active->expires_at) }} · {{ $active->actions }} flagged action(s) · {{ $active->reason }}</div>
            <form method="POST" action="{{ route('access.break-glass.end', $active) }}">@csrf<button class="btn btn-primary btn-sm">End emergency access now</button></form>
        </div></div>
    @elseif (auth()->user()->can('access.break_glass'))
        <form method="POST" action="{{ route('access.break-glass.start') }}" class="card mb-1" style="max-width:720px" novalidate>@csrf
            <div class="card-header"><h2 class="card-title">Start emergency access</h2></div>
            <div class="card-body form-grid">
                @include('partials.forms.field', ['name' => 'reason', 'label' => 'What is the emergency and why normal access is not enough', 'type' => 'textarea', 'maxlength' => 500, 'required' => true, 'full' => true])
                @include('partials.forms.field', ['name' => 'reference', 'label' => 'Incident / ticket reference', 'maxlength' => 120])
                @include('partials.forms.select', ['name' => 'minutes', 'label' => 'Duration', 'options' => collect([15, 30, 60, 120, 240])->filter(fn ($m) => $m <= $max)->mapWithKeys(fn ($m) => [$m => $m < 60 ? "{$m} minutes" : ($m / 60) . ' hour' . ($m > 60 ? 's' : '')])->all(), 'value' => 60, 'required' => true])
            </div>
            <div class="card-body"><button class="btn btn-primary btn-sm" data-confirm="Start emergency access? Every action you take will be flagged and reviewed." data-confirm-button="Start">Start</button></div>
        </form>
    @endif

    <div class="card"><div class="card-header"><h2 class="card-title">{{ $review ? 'All sessions' : 'Your sessions' }}</h2></div>
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[2,"desc"]]'>
            <thead><tr><th>#</th><th>User</th><th>Started</th><th>Until / ended</th><th>Reason</th><th class="text-end">Actions</th><th>Review</th><th data-orderable="false"></th></tr></thead>
            <tbody>@foreach ($sessions as $s)
                <tr><td>{{ $loop->iteration }}</td><td>{{ $s->user?->name }}</td><td data-order="{{ $s->started_at->format('YmdHis') }}">{{ local_datetime($s->started_at) }}</td>
                    <td>{{ $s->ended_at ? 'Ended ' . local_datetime($s->ended_at) : ($s->isActive() ? 'Active to ' . local_datetime($s->expires_at) : 'Expired ' . local_datetime($s->expires_at)) }}</td>
                    <td class="wrap small">{{ $s->reason }}{{ $s->reference ? ' (' . $s->reference . ')' : '' }}</td>
                    <td class="text-end">{{ $s->actions }}</td>
                    <td class="small">@if ($s->reviewed_at)<span class="badge badge-{{ $s->review_outcome === 'justified' ? 'success' : 'danger' }}">{{ $s->review_outcome === 'justified' ? 'Justified' : 'Not justified' }}</span> {{ $s->reviewer?->name }}{{ $s->review_note ? ' — ' . $s->review_note : '' }}@if ($s->review_due_at && $s->reviewed_at->gt($s->review_due_at))<span class="badge badge-danger">Late</span>@endif
                        @elseif ($s->isReviewOverdue())<span class="badge badge-danger">Overdue</span> <span class="muted">was due {{ local_datetime($s->review_due_at) }}</span>@if ($s->review_escalated_at) · escalated @endif
                        @else<span class="badge badge-warning">To review</span>@if ($s->review_due_at) <span class="muted">by {{ local_datetime($s->review_due_at) }}</span>@endif @endif</td>
                    <td class="text-end">@if ($review && ! $s->reviewed_at && $s->user_id !== auth()->id())
                        <details class="inline-pop inline-pop-wide"><summary class="btn btn-secondary btn-sm">Review</summary>
                            <form method="POST" action="{{ route('access.break-glass.review', $s) }}" class="inline-pop-body" novalidate>@csrf
                                <div class="form-group"><label class="label">Outcome</label><select name="outcome" class="input input-sm"><option value="justified">Justified</option><option value="not_justified">Not justified</option></select></div>
                                <div class="form-group" style="width:100%"><label class="label">Note (required if not justified)</label><input type="text" name="note" class="input" maxlength="500"></div>
                                <button class="btn btn-primary btn-sm mt-1">Record review</button></form></details>
                    @endif</td></tr>
            @endforeach</tbody></table></div></div>
@endsection
