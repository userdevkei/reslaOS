@extends('layouts.app')
@section('title', 'API clients')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('integrations.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to integrations</a>
            <h1>API clients</h1>
            <p>Keys for external systems calling <code>{{ url('/api/v1') }}</code>. Each key has scopes, an optional IP allow-list and a rate limit.</p>
        </div>
        <div class="header-actions">
            <a href="{{ route('api.v1.openapi') }}" class="btn btn-secondary" target="_blank" rel="noopener"><x-icon name="download"/> OpenAPI spec</a>
            <a href="{{ route('api-clients.create') }}" class="btn btn-primary"><x-icon name="plus"/> New API client</a>
        </div>
    </div>

    <div class="card">
        <div class="dt-wrap">
            <table class="table table-striped table-sm fs-sm" data-datatable>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Key prefix</th>
                        <th>Scopes</th>
                        <th>Limit</th>
                        <th>Status</th>
                        <th>Last used</th>
                        <th data-orderable="false" data-searchable="false" data-class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($clients as $client)
                        @php $label = $client->statusLabel(); @endphp
                        <tr>
                            <td class="strong">{{ $client->name }}</td>
                            <td class="mono">{{ $client->key_prefix }}_…</td>
                            <td class="cell-wrap">@foreach ($client->scopes ?? [] as $scope)<span class="badge">{{ $scope }}</span> @endforeach</td>
                            <td>{{ $client->rate_limit_per_minute }}/min</td>
                            <td><span class="badge badge-{{ ['Active' => 'success', 'Revoked' => 'danger', 'Expired' => 'warning'][$label] }}">{{ $label }}</span></td>
                            <td data-order="{{ $client->last_used_at?->timestamp }}">{{ local_datetime($client->last_used_at) }}@if ($client->last_used_ip)<div class="muted small mono">{{ $client->last_used_ip }}</div>@endif</td>
                            <td>
                                <div class="actions">
                                    <a href="{{ route('api-clients.edit', $client) }}" class="btn btn-secondary btn-sm"><x-icon name="edit"/> Edit</a>
                                    @unless ($client->revoked_at)
                                        <form method="POST" action="{{ route('api-clients.revoke', $client) }}" data-confirm="Revoke {{ $client->name }}? Its key stops working immediately and cannot be restored." data-confirm-button="Revoke">
                                            @csrf
                                            <button type="submit" class="btn btn-ghost-danger btn-sm" aria-label="Revoke"><x-icon name="trash"/></button>
                                        </form>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
