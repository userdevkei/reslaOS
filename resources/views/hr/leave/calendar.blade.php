@extends('layouts.app')
@section('title', 'Leave calendar')

@section('content')
    @php
        $days = []; for ($d = $month->copy(); $d->lte($month->copy()->endOfMonth()); $d->addDay()) $days[] = $d->copy();
        $people = $leaves->groupBy('employee_id');
    @endphp
    <div class="page-header"><div><a href="{{ route('hr.leave.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to leave</a><h1>Leave calendar — {{ $month->format('F Y') }}</h1>
        <p>Approved leave in colour; pending hatched. Public holidays shaded.</p></div>
        <form method="GET" class="inline-form">
            <a href="?month={{ $month->copy()->subMonth()->format('Y-m') }}&department={{ $department }}" class="btn btn-ghost btn-sm">‹</a>
            <input type="month" name="month" value="{{ $month->format('Y-m') }}" class="input" aria-label="Month">
            <select name="department" class="input input-sm" aria-label="Department"><option value="">All departments</option>@foreach ($departments as $id => $n)<option value="{{ $id }}" @selected($department === $id)>{{ $n }}</option>@endforeach</select>
            <button class="btn btn-secondary btn-sm" type="submit">Show</button>
            <a href="?month={{ $month->copy()->addMonth()->format('Y-m') }}&department={{ $department }}" class="btn btn-ghost btn-sm">›</a>
        </form></div>
    <div class="card"><div class="leave-cal-wrap"><table class="leave-cal">
        <thead><tr><th class="lc-name">Employee</th>@foreach ($days as $d)<th class="{{ $d->isWeekend() ? 'lc-we' : '' }} {{ isset($holidays[$d->toDateString()]) ? 'lc-hol' : '' }}" title="{{ $holidays[$d->toDateString()]->name ?? '' }}">{{ $d->format('j') }}<div class="small">{{ substr($d->format('D'), 0, 1) }}</div></th>@endforeach</tr></thead>
        <tbody>
        @forelse ($people as $rows)
            <tr><td class="lc-name">{{ $rows->first()->employee->name }}</td>
                @foreach ($days as $d)
                    @php $hit = $rows->first(fn ($r) => $d->between($r->start_date, $r->end_date)); @endphp
                    <td class="{{ $d->isWeekend() ? 'lc-we' : '' }} {{ isset($holidays[$d->toDateString()]) ? 'lc-hol' : '' }}">@if ($hit)<a href="{{ route('hr.leave.show', $hit) }}" class="lc-bar lc-{{ strtolower($hit->type->code) }} {{ $hit->status === 'pending' ? 'lc-pending' : '' }}" title="{{ $hit->type->name }} {{ $hit->number }}"></a>@endif</td>
                @endforeach</tr>
        @empty
            <tr><td colspan="{{ count($days) + 1 }}" class="muted small" style="padding:1rem">No leave this month.</td></tr>
        @endforelse
        </tbody></table></div></div>
@endsection
