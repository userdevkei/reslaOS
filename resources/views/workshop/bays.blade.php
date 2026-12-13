@extends('layouts.app')
@section('title', 'Workshop bays')
@section('content')
    <div class="page-header"><div><a href="{{ route('workshop.jobs.index') }}" class="back-link"><x-icon name="arrow-left"/> Workshop</a><h1>Bays</h1><p>Each bay holds one job at a time. Jobs cannot start without a bay and a lead technician.</p></div>
        <div class="header-actions"><details class="inline-pop inline-pop-wide"><summary class="btn btn-primary btn-sm"><x-icon name="plus"/> Bay</summary>
            <form method="POST" action="{{ route('workshop.bays.store') }}" class="inline-pop-body" novalidate>@csrf @include('workshop.partials.bay-form', ['b' => new \App\Models\WorkshopBay(['is_active' => true])])</form></details></div></div>
    <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
        <thead><tr><th>Branch</th><th>Code</th><th>Name</th><th>Kind</th><th>Now</th><th>Status</th><th data-orderable="false"></th></tr></thead>
        <tbody>@foreach ($bays as $b)<tr class="{{ $b->is_active ? '' : 'muted' }}"><td>{{ $b->branch?->name }}</td><td class="strong mono">{{ $b->code }}</td><td>{{ $b->name }}</td><td>{{ \App\Models\WorkshopBay::KINDS[$b->kind] ?? $b->kind }}</td>
            <td>@if ($b->currentJob)<a href="{{ route('workshop.jobs.show', $b->currentJob) }}">{{ $b->currentJob->number }}</a>@else<span class="muted">Free</span>@endif</td><td>{!! $b->is_active ? '<span class="badge badge-success">Active</span>' : '<span class="badge">Inactive</span>' !!}</td>
            <td class="text-end"><details class="inline-pop inline-pop-wide"><summary class="btn btn-ghost btn-sm">Edit</summary>
                <form method="POST" action="{{ route('workshop.bays.update', $b) }}" class="inline-pop-body" novalidate>@csrf @method('PUT') @include('workshop.partials.bay-form', ['b' => $b])</form></details></td></tr>@endforeach</tbody></table></div></div>
@endsection
