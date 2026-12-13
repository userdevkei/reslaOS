@extends('layouts.app')
@section('title', 'Tenants')
@section('content')
    <div class="page-header">
        <div><h1>Tenants</h1><p>Companies on this RESLA installation. Each has its own database, domain(s) and modules. Only this site can manage them.</p></div>
        <div class="header-actions"><a href="{{ route('tenants.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> New tenant</a></div>
    </div>
    <div class="card"><div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
        <thead><tr><th>Company</th><th>Domains</th><th>Modules</th><th>Database</th><th>Status</th><th>Created</th><th data-orderable="false"></th></tr></thead>
        <tbody>@foreach ($tenants as $t)
            <tr><td data-label="Company"><a href="{{ route('tenants.edit', $t) }}" class="strong">{{ $t->name }}</a> @if ($t->is_landlord)<span class="badge badge-info">Landlord</span>@endif<div class="small muted mono">{{ $t->slug }}</div></td>
                <td data-label="Domains" class="small">@foreach ($t->domains as $d)<div>{{ $d->domain }}@if ($d->is_primary) <span class="muted">· primary</span>@endif</div>@endforeach</td>
                <td data-label="Modules" class="small wrap">{{ $t->is_landlord ? 'All' : (collect($t->moduleKeys())->reject(fn ($k) => ! empty($modules[$k]['always']))->map(fn ($k) => \Illuminate\Support\Str::before($modules[$k]['label'] ?? $k, ' ('))->implode(', ') ?: 'Core only') }}</td>
                <td data-label="Database" class="mono small">{{ $t->database }}</td>
                <td data-label="Status">{!! $t->statusBadge() !!}@if ($t->status === 'suspended')<div class="small muted">{{ $t->suspended_reason }}</div>@endif</td>
                <td data-label="Created" class="small">{{ local_datetime($t->created_at) }}</td>
                <td class="text-end"><a href="{{ route('tenants.edit', $t) }}" class="btn btn-ghost btn-sm">Open</a></td></tr>
        @endforeach</tbody>
    </table></div></div>
@endsection
