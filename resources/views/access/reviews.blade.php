@extends('layouts.app')
@section('title', 'Access review')
@php use App\Models\AccessReview; @endphp

@section('content')
    <div class="page-header">
        <div>
            <h1>Access review</h1>
            <p>Every active user's roles, branches, last sign-in and segregation-of-duties conflicts. Review each user at least every {{ config('sod.review_every_days') }} days; you cannot review yourself.</p>
        </div>
        <div class="header-actions">
            <span class="badge">{{ $stats['users'] }} users</span>
            <span class="badge {{ $stats['due'] ? 'badge-warning' : 'badge-success' }}">{{ $stats['due'] }} due</span>
            <span class="badge {{ $stats['conflicts'] ? 'badge-danger' : '' }}">{{ $stats['conflicts'] }} with conflicts</span>
            <span class="badge">{{ $stats['dormant'] }} dormant</span>
        </div>
    </div>

    <div class="card">
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[6,"desc"]]'>
            <thead><tr><th>#</th><th>User</th><th>Roles</th><th>Branches</th><th>Last sign-in</th><th>Duty conflicts</th><th>Review</th><th data-orderable="false" data-searchable="false" data-class="text-end"></th></tr></thead>
            <tbody>
            @foreach ($rows as $r)
                @php $u = $r['user']; $high = collect($r['conflicts'])->contains(fn ($c) => $c[2] === 'high'); @endphp
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="strong">{{ $u->name }}<div class="muted small">{{ $u->email }}</div></td>
                    <td class="small">{{ $u->roles->pluck('name')->implode(', ') ?: '—' }}</td>
                    <td class="small">{{ $u->branches->pluck('name')->implode(', ') ?: 'All / none' }}</td>
                    <td data-order="{{ $u->last_login_at?->timestamp ?? 0 }}">{{ $u->last_login_at ? local_datetime($u->last_login_at) : 'Never' }}@if ($r['dormant']) <span class="badge badge-warning">Dormant</span>@endif</td>
                    <td data-order="{{ count($r['conflicts']) }}" class="small">
                        @forelse ($r['conflicts'] as [$a, $b, $risk, $why])
                            <div><span class="badge badge-{{ $risk === 'high' ? 'danger' : ($risk === 'medium' ? 'warning' : '') }}">{{ ucfirst($risk) }}</span> {{ $why }}</div>
                        @empty <span class="muted">None</span> @endforelse
                    </td>
                    <td data-order="{{ $r['due'] ? 1 : 0 }}{{ $r['last_review']?->format('YmdHis') ?? '0' }}">
                        @if ($r['last_review']){{ $r['last_review']->format('d M Y') }}@else<span class="muted">Never</span>@endif
                        @if ($r['due'])<span class="badge badge-warning">Due</span>@endif
                    </td>
                    <td>@if ($u->id !== auth()->id())
                        <details class="inline-pop"><summary class="btn btn-secondary btn-sm">Review</summary>
                            <form method="POST" action="{{ route('access.reviews.store', $u) }}" class="inline-pop-body stack-sm">@csrf
                                <select name="outcome" class="input input-sm" aria-label="Outcome">@foreach (AccessReview::OUTCOMES as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                                <input type="text" name="note" class="input input-sm" maxlength="500" @if ($high) required @endif placeholder="{{ $high ? 'Why the high-risk conflict is accepted' : 'Note (required to reduce / disable)' }}" aria-label="Note">
                                <button class="btn btn-primary btn-sm">Record review</button>
                            </form></details>
                    @endif</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Recent reviews</h2></div>
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"desc"]]'>
            <thead><tr><th>#</th><th>When</th><th>User</th><th>Outcome</th><th>Conflicts at review</th><th>Note</th><th>Reviewer</th></tr></thead>
            <tbody>
            @foreach ($history as $h)
                <tr><td>{{ $loop->iteration }}</td><td data-order="{{ $h->reviewed_at->timestamp }}">{{ local_datetime($h->reviewed_at) }}</td><td>{{ $h->user?->name }}</td>
                    <td><span class="badge badge-{{ $h->outcome === 'keep' ? 'success' : 'warning' }}">{{ AccessReview::OUTCOMES[$h->outcome] ?? $h->outcome }}</span></td>
                    <td class="small">{{ implode('; ', $h->snapshot['conflicts'] ?? []) ?: '—' }}</td><td class="small">{{ $h->note ?? '—' }}</td><td>{{ $h->reviewer?->name }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
    </div>
@endsection
