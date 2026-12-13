@extends('layouts.portal')
@section('title', 'Service')

@section('content')
    <div class="page-header"><div><h1>Service</h1><p>Your vehicles' workshop visits: where each job is, estimates waiting for you, and the invoice when done.</p></div></div>
    <div class="card">
        @if ($jobs->isEmpty())
            <div class="empty">No service jobs yet.</div>
        @else
            <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[2,"desc"]]'>
                <thead><tr><th>Job</th><th>Vehicle</th><th>Opened</th><th>Status</th><th data-class="text-end">Total</th><th data-orderable="false"></th></tr></thead>
                <tbody>@foreach ($jobs as $j)
                    <tr>
                        <td class="strong">{{ $j->number }}<div class="muted small">{{ \App\Models\ServiceJob::TYPES[$j->job_type] ?? $j->job_type }}</div></td>
                        <td>{{ $j->vehicle?->label() ?? '—' }}</td>
                        <td data-order="{{ $j->created_at?->format('YmdHi') }}">{{ $j->created_at?->format('d/m/Y') }}</td>
                        <td>@if ($j->status === 'awaiting_authorisation')<span class="badge badge-warning">Needs your authorisation</span>@else @include('portal.partials.job-badge', ['status' => $j->status])@endif</td>
                        <td class="text-end">{{ (float) $j->total > 0 ? format_money($j->total) : '—' }}</td>
                        <td class="text-end"><a href="{{ route('portal.jobs.show', $j->id) }}" class="btn btn-{{ $j->status === 'awaiting_authorisation' ? 'primary' : 'secondary' }} btn-sm">Open</a></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
        @endif
    </div>
@endsection
