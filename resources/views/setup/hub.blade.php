@extends('layouts.app')
@section('title', 'Setup')

@section('content')
    <div class="page-header">
        <div>
            <h1>Setup</h1>
            <p>Locations and reference data used by products, stock and sales.</p>
        </div>
    </div>

    @foreach ($sections as $section)
        <h2 class="section-heading">{{ $section['label'] }}</h2>
        <p class="muted small section-sub">{{ $section['description'] }}</p>
        <div class="setup-grid mb-4">
            @foreach ($section['resources'] as $resource)
                @php $total = ($resource->model())::query()->count(); @endphp
                <a href="{{ route('setup.index', $resource->key()) }}" class="card setup-card">
                    <span class="integration-icon"><x-icon :name="$resource->icon()"/></span>
                    <span class="setup-card-body">
                        <span class="strong">{{ $resource->plural() }}</span>
                        <span class="muted small">{{ $resource->description() }}</span>
                    </span>
                    <span class="setup-count">{{ number_format($total) }}</span>
                </a>
            @endforeach
        </div>
    @endforeach
@endsection
