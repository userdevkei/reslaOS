@extends('layouts.portal')
@section('title', 'My requests')

@section('content')
    <div class="page-header">
        <div><h1>My quote requests</h1><p>Requests you've sent us and the quotation prepared for each.</p></div>
        <div class="header-actions">@can('portal.request')<a href="{{ route('portal.requests.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> Request a quote</a>@endcan</div>
    </div>
    <div class="card">
        @if ($requests->isEmpty())
            <div class="empty">No requests yet.</div>
        @else
            <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"desc"]]'>
                <thead><tr><th>Request</th><th>Sent</th><th data-class="text-end">Lines</th><th>Status</th><th data-orderable="false"></th></tr></thead>
                <tbody>@foreach ($requests as $r)
                    <tr><td class="strong">{{ $r->number }}</td><td data-order="{{ $r->created_at->format('YmdHi') }}">{{ local_datetime($r->created_at) }}</td><td class="text-end">{{ $r->lines_count }}</td>
                        <td>{!! $r->statusBadge() !!}</td><td class="text-end"><a href="{{ route('portal.requests.show', $r->id) }}" class="btn btn-secondary btn-sm">Open</a></td></tr>
                @endforeach</tbody>
            </table></div>
        @endif
    </div>
@endsection
