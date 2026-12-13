@extends('layouts.app')
@section('title', 'Notifications')

@section('content')
    <div class="page-header">
        <div><h1>Notifications</h1><p>Your latest 300 notifications.</p></div>
        <form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button type="submit" class="btn btn-secondary"><x-icon name="check"/> Mark all read</button></form>
    </div>
    <div class="card">
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"desc"]]'>
                <thead><tr><th>When</th><th>Notification</th><th>Status</th><th data-orderable="false" data-searchable="false" data-class="text-end"></th></tr></thead>
                <tbody>
                @foreach ($items as $n)
                    <tr>
                        <td data-order="{{ $n->created_at?->timestamp }}">{{ local_datetime($n->created_at) }}</td>
                        <td><span class="{{ $n->read_at ? '' : 'strong' }}">{{ $n->title }}</span>@if ($n->body)<div class="muted small pre-line">{{ $n->body }}</div>@endif</td>
                        <td>@if ($n->read_at)<span class="muted small">Read</span>@else<span class="badge badge-{{ $n->level === 'info' ? 'info' : $n->level }}">New</span>@endif</td>
                        <td>@if ($n->url)<a href="{{ route('notifications.open', $n) }}" class="btn btn-secondary btn-sm">Open</a>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
