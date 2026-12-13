<div class="card">
    <div class="card-header"><h2 class="card-title">Vehicles</h2><span class="muted small">Used for fitment on quotations and service history</span></div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable>
            <thead><tr><th>Registration</th><th>Model</th><th>Chassis (VIN)</th><th>Engine</th><th data-class="text-end">Odometer</th><th>Status</th><th data-orderable="false" data-searchable="false" data-class="text-end">Actions</th></tr></thead>
            <tbody>
            @foreach ($vehicles as $v)
                <tr class="{{ $v->is_active ? '' : 'row-muted' }}">
                    <td class="mono strong">{{ $v->registration ?? '—' }}</td>
                    <td>{{ $v->vehicleModel ? trim(($v->vehicleModel->make?->name ?? '') . ' ' . $v->vehicleModel->name) : '—' }}{{ $v->year ? " ({$v->year})" : '' }}@if ($v->colour)<div class="muted small">{{ $v->colour }}</div>@endif</td>
                    <td class="mono">{{ $v->vin ?? '—' }}</td>
                    <td class="mono">{{ $v->engine_no ?? '—' }}</td>
                    <td>{{ $v->odometer_km !== null ? number_format($v->odometer_km) . ' km' : '—' }}</td>
                    <td>{!! $v->is_active ? '<span class="badge badge-success">Active</span>' : '<span class="badge">Sold / inactive</span>' !!}</td>
                    <td>
                        @if ($canEdit)
                            <details class="inline-pop">
                                <summary class="btn btn-secondary btn-sm">Edit</summary>
                                <form method="POST" action="{{ route('customers.vehicles.update', [$customer, $v]) }}" class="inline-pop-body stack-sm" novalidate>
                                    @csrf @method('PUT')
                                    <input type="text" name="registration" class="input" value="{{ $v->registration }}" maxlength="15" placeholder="Registration" aria-label="Registration">
                                    <input type="text" name="vin" class="input" value="{{ $v->vin }}" maxlength="30" placeholder="Chassis / VIN" aria-label="VIN">
                                    <input type="hidden" name="vehicle_model_id" value="{{ $v->vehicle_model_id }}">
                                    <input type="number" name="odometer_km" class="input" value="{{ $v->odometer_km }}" min="0" placeholder="Odometer km" aria-label="Odometer">
                                    <input type="hidden" name="is_active" value="0">
                                    <label class="check small"><input type="checkbox" name="is_active" value="1" @checked($v->is_active)> Active (untick when sold)</label>
                                    <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                </form>
                            </details>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@if ($canEdit)
    <form method="POST" action="{{ route('customers.vehicles.store', $customer) }}" class="card" data-loading novalidate>
        @csrf
        <div class="card-header"><h2 class="card-title">Add a vehicle</h2></div>
        <div class="card-body">
            <div class="form-grid">
                @include('partials.forms.field', ['name' => 'registration', 'label' => 'Registration', 'maxlength' => 15, 'placeholder' => 'KDA 123A'])
                @include('partials.forms.field', ['name' => 'vin', 'label' => 'Chassis / VIN', 'maxlength' => 30])
                @include('partials.forms.select', ['name' => 'vehicle_model_id', 'label' => 'Model', 'options' => $models, 'empty' => 'Not known'])
                @include('partials.forms.field', ['name' => 'year', 'label' => 'Year', 'type' => 'number', 'step' => 1])
                @include('partials.forms.field', ['name' => 'engine_no', 'label' => 'Engine no.', 'maxlength' => 30])
                @include('partials.forms.field', ['name' => 'colour', 'label' => 'Colour', 'maxlength' => 30])
                @include('partials.forms.field', ['name' => 'odometer_km', 'label' => 'Odometer (km)', 'type' => 'number', 'step' => 1])
                @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'maxlength' => 255])
            </div>
        </div>
        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="plus"/> Add vehicle</button></div>
    </form>
@endif
