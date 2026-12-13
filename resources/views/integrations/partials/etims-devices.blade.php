@php
    $devices  = \App\Models\EtimsDevice::with('branch')->orderBy('environment')->orderBy('bhf_id')->get();
    $branches = \App\Models\Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    $isOscu   = $connector->driver === 'oscu';
@endphp
<div class="card mt-3">
    <div class="card-header">
        <h2 class="card-title">eTIMS devices</h2>
        @if ($canEdit)
            <a href="{{ route('integrations.etims.items.index') }}" class="btn btn-secondary btn-sm ms-auto"><x-icon name="box"/> eTIMS items &amp; reference data</a>
            <details class="inline-pop inline-pop-wide" @if ($errors->device->any() && ! old('_device')) open @endif><summary class="btn btn-primary btn-sm"><x-icon name="plus"/> Device</summary>
                <form method="POST" action="{{ route('integrations.etims.devices.store') }}" class="inline-pop-body" novalidate autocomplete="off">@csrf
                    @include('integrations.partials.etims-device-form', ['d' => new \App\Models\EtimsDevice])</form></details>
        @endif
    </div>
    <div class="card-body pb-0">
        <p class="hint mb-2">One device per KRA branch (bhfId) per environment. Invoices use their branch's device, else the default. Steps: save the OSCU settings above → add the device → Initialise (KRA issues the cmcKey) → Run test.</p>
        @if ($errors->device->any())<div class="notice notice-danger mb-2"><x-icon name="alert"/><span>{{ $errors->device->first() }}</span></div>@endif
        @unless ($isOscu)<p class="muted small">Devices are only used by the OSCU driver. Current driver: {{ $connector->driverDefinition()['label'] ?? $connector->driver }}.</p>@endunless
    </div>
    @if ($devices->isNotEmpty())
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-paging="false" data-searching="false">
            <thead><tr><th>Environment</th><th>Branch</th><th>bhfId</th><th>Serial</th><th>Control unit</th><th data-class="text-end">Last invcNo</th><th>Status</th><th data-orderable="false"></th></tr></thead>
            <tbody>@foreach ($devices as $d)
                <tr class="{{ $d->is_active ? '' : 'muted' }}">
                    <td>{{ ucfirst($d->environment) }}</td>
                    <td>{{ $d->branch?->name ?? 'Default' }}</td>
                    <td class="mono">{{ $d->bhf_id }}</td>
                    <td class="mono">{{ $d->device_serial }}</td>
                    <td class="mono small">{{ $d->sdc_id ?? '—' }}</td>
                    <td>{{ $d->last_invc_no }}</td>
                    <td>
                        @if (! $d->is_active)<span class="badge">Inactive</span>
                        @elseif ($d->isReady())<span class="badge badge-success">Ready</span>
                        @elseif ($d->status === 'error')<span class="badge badge-danger" title="{{ $d->last_error }}">Error</span>
                        @else<span class="badge badge-warning">Not initialised</span>@endif
                        @if ($d->last_error && $d->status === 'error')<div class="small text-danger wrap">{{ \Illuminate\Support\Str::limit($d->last_error, 120) }}</div>@endif
                    </td>
                    <td class="text-end nowrap">
                        @if ($canEdit)
                            @if ($isOscu && $d->is_active)
                                <form method="POST" action="{{ route('integrations.etims.devices.initialise', $d) }}" class="d-inline"
                                      data-confirm="Ask KRA to initialise serial {{ $d->device_serial }} (bhfId {{ $d->bhf_id }}, {{ $d->environment }})? KRA issues the cmcKey only once per serial." data-confirm-button="Initialise" data-confirm-tone="primary">@csrf
                                    <button type="submit" class="btn btn-secondary btn-sm"><x-icon name="link"/> {{ $d->cmc_key ? 'Re-initialise' : 'Initialise' }}</button></form>
                            @endif
                            <details class="inline-pop inline-pop-wide d-inline-block"><summary class="btn btn-secondary btn-sm"><x-icon name="edit"/></summary>
                                <form method="POST" action="{{ route('integrations.etims.devices.update', $d) }}" class="inline-pop-body text-start" novalidate autocomplete="off">@csrf @method('PUT')
                                    <input type="hidden" name="_device" value="{{ $d->id }}">
                                    @include('integrations.partials.etims-device-form', ['d' => $d])</form></details>
                            <form method="POST" action="{{ route('integrations.etims.devices.destroy', $d) }}" class="d-inline" data-confirm="Remove this device? If it has signed invoices it is deactivated instead." data-confirm-button="Remove">@csrf @method('DELETE')
                                <button type="submit" class="btn btn-ghost-danger btn-sm"><x-icon name="trash"/></button></form>
                        @endif
                    </td>
                </tr>
            @endforeach</tbody></table></div>
    @else
        <div class="card-body pt-0"><div class="empty">No devices yet.</div></div>
    @endif
</div>
