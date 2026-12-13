@extends('layouts.app')
@section('title', $role->exists ? $role->name : 'New role')

@section('content')
    @php $isSuper = auth()->user()->is_platform_admin; @endphp

    <div class="page-header">
        <div>
            <a href="{{ route('roles.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to roles</a>
            <h1>{{ $role->exists ? $role->name : 'New role' }}</h1>
            <p>Tick what people with this role are allowed to do.</p>
        </div>
        @if ($role->exists)
            @can('roles.create')
                <a href="{{ route('roles.create', ['from' => $role->id]) }}" class="btn btn-secondary"><x-icon name="copy"/> Clone</a>
            @endcan
        @endif
    </div>

    @if ($locked)
        <div class="notice"><x-icon name="alert"/><span>{{ $locked }}</span></div>
    @endif
    {{-- NF-04: segregation-of-duties pairs this role grants together (updated live as boxes are ticked) --}}
    <div class="notice notice-warning" data-sod-warning @if (empty($conflicts)) hidden @endif>
        <x-icon name="shield"/>
        <div><strong>Duty conflicts in this role</strong> — anyone holding it can do both halves of a control. Prefer splitting it, or record a justification in each holder's access review.
            <ul class="small mb-0" data-sod-list>@foreach ($conflicts as [$a, $b, $risk, $why])<li><span class="badge badge-{{ $risk === 'high' ? 'danger' : ($risk === 'medium' ? 'warning' : '') }}">{{ ucfirst($risk) }}</span> {{ $why }} <span class="muted mono">({{ $a }} + {{ $b }})</span></li>@endforeach</ul></div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const sod = @json($sod), box = document.querySelector('[data-sod-warning]'), list = document.querySelector('[data-sod-list]');
            const refresh = () => {
                const on = new Set([...document.querySelectorAll('input[name="permissions[]"]:checked')].map(i => i.value));
                const hits = sod.filter(c => on.has(c[0]) && on.has(c[1]));
                box.hidden = hits.length === 0;
                list.innerHTML = hits.map(c => `<li><span class="badge ${c[2] === 'high' ? 'badge-danger' : (c[2] === 'medium' ? 'badge-warning' : '')}">${c[2][0].toUpperCase() + c[2].slice(1)}</span> ${c[3]} <span class="muted mono">(${c[0]} + ${c[1]})</span></li>`).join('');
            };
            document.addEventListener('change', e => { if (e.target.matches('input[name="permissions[]"]')) refresh(); });
        });
    </script>

    <form method="POST" action="{{ $role->exists ? route('roles.update', $role) : route('roles.store') }}" class="stack" data-loading novalidate>
        @csrf
        @if ($role->exists) @method('PUT') @endif

        <div class="card">
            <div class="card-header"><h2 class="card-title">Role details</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    @include('partials.forms.field', ['name' => 'name', 'label' => 'Name', 'value' => $role->name, 'required' => true, 'maxlength' => 80, 'disabled' => (bool) $locked])
                    @include('partials.forms.field', ['name' => 'description', 'label' => 'Description', 'value' => $role->description, 'maxlength' => 255, 'disabled' => (bool) $locked])
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Permissions</h2>
                <span class="badge" data-check-count="#permission-matrix input[name='permissions[]']">{{ count($selected) }} selected</span>
            </div>
            <div class="dt-wrap">
                @unless ($isSuper || $locked)
                    <p class="hint mb-3">Greyed-out permissions are ones you don't hold yourself, so you can't grant or remove them.</p>
                @endunless
                <table id="permission-matrix" class="table table-striped table-sm fs-sm" data-datatable data-paging="false">
                    <thead>
                        <tr>
                            <th>Area</th>
                            <th>Permission</th>
                            <th>Key</th>
                            <th data-orderable="false" data-searchable="false">Limit (KES)</th>
                            <th data-orderable="false" data-searchable="false" data-class="text-center">
                                @unless ($locked)
                                    <label class="check" title="Select all visible">
                                        <input type="checkbox" data-check-all="#permission-matrix input[name='permissions[]']:not(:disabled)" aria-label="Select all visible">
                                    </label>
                                @else
                                    Allowed
                                @endunless
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($permissions as $key => $permission)
                            @php $canTouch = ! $locked && ($isSuper || in_array($key, $held, true)); @endphp
                            <tr>
                                <td>{{ $permission['group_label'] }}</td>
                                <td>{{ $permission['label'] }}</td>
                                <td class="mono muted">{{ $key }}</td>
                                <td>
                                    @if (! empty($permission['limit']))
                                        <input type="number" step="0.01" min="0" name="limits[{{ $key }}]" value="{{ $limits[$key] ?? '' }}"
                                               class="input input-limit @error('limits.' . $key) is-invalid @enderror" placeholder="No limit"
                                               @disabled(! $canTouch) aria-label="Limit for {{ $permission['label'] }}">
                                        @error('limits.' . $key)<span class="error">{{ $message }}</span>@enderror
                                    @endif
                                </td>
                                <td class="text-center">
                                    <label class="check">
                                        <input type="checkbox" name="permissions[]" value="{{ $key }}"
                                               @checked(in_array($key, $selected, true)) @disabled(! $canTouch)
                                               aria-label="{{ $permission['label'] }}">
                                    </label>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @error('permissions')<div class="card-body"><span class="error">{{ $message }}</span></div>@enderror
        </div>

        @unless ($locked)
            <div class="form-actions">
                <a href="{{ route('roles.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary" data-loading-text="Saving…"><x-icon name="check"/> {{ $role->exists ? 'Save role' : 'Create role' }}</button>
            </div>
        @endunless
    </form>
@endsection
