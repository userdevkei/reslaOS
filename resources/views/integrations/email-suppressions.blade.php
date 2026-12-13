@extends('layouts.app')
@section('title', 'Email suppressions')
@php use App\Models\EmailSuppression; @endphp

@section('content')
    <div class="page-header">
        <div>
            <h1>Email suppressions</h1>
            <p>Addresses Brevo reported as undeliverable: hard bounces, invalid addresses, Brevo blocks and spam complaints. Mail to them is not delivered.
               Fix the address on the customer / contact, or release it once the person confirms it works. Unsubscribes stop marketing only and are on the <a href="{{ route('consent.index') }}">consent register</a>.</p>
        </div>
        <div class="header-actions">
            <a href="{{ route('integrations.edit', 'email') }}" class="btn btn-secondary btn-sm"><x-icon name="mail"/> Email connector</a>
        </div>
    </div>
    @unless ($brevo)
        <div class="notice"><x-icon name="alert"/><span>The Email connector is not on Brevo, so no new bounces are being recorded.</span></div>
    @endunless

    <div class="card">
        <form class="filters-inline" method="GET">
            <div class="form-group"><label class="label" for="f_show">Show</label>
                <select id="f_show" name="show" onchange="this.form.submit()">
                    <option value="active" @selected($show === 'active')>Suppressed now</option>
                    <option value="released" @selected($show === 'released')>Released</option>
                    <option value="all" @selected($show === 'all')>All</option>
                </select></div>
        </form>
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[5,"desc"]]'>
            <thead><tr><th>#</th><th>Email</th><th>Reason</th><th>Detail</th><th class="text-end">Events</th><th>Last event</th><th>Status</th><th data-orderable="false" data-searchable="false" data-class="text-end"></th></tr></thead>
            <tbody>
            @foreach ($rows as $r)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="mono">{{ $r->email }}</td>
                    <td>{!! $r->badge() !!}</td>
                    <td class="small cell-wrap">{{ $r->detail ?? (EmailSuppression::REASONS[$r->reason][2] ?? '—') }}</td>
                    <td class="text-end">{{ $r->events }}</td>
                    <td data-order="{{ $r->last_event_at?->timestamp }}">{{ $r->last_event_at ? local_datetime($r->last_event_at) : '—' }}</td>
                    <td>@if ($r->released_at)<span class="badge badge-success">Released</span><div class="muted small">{{ $r->releaser?->name }} · {{ local_datetime($r->released_at) }}<br>{{ $r->release_note }}</div>@else<span class="badge badge-danger">Suppressed</span>@endif</td>
                    <td>@if (! $r->released_at)
                        @can('integrations.manage')
                            <details class="inline-pop"><summary class="btn btn-secondary btn-sm">Release</summary>
                                <form method="POST" action="{{ route('integrations.email-suppressions.release', $r) }}" class="inline-pop-body stack-sm">@csrf
                                    <input type="text" name="release_note" class="input input-sm" maxlength="255" required placeholder="Why (e.g. customer fixed mailbox)" aria-label="Why">
                                    <button class="btn btn-primary btn-sm">Release{{ $brevo ? ' & unblock in Brevo' : '' }}</button>
                                </form></details>
                        @endcan
                    @endif</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </div>
@endsection
