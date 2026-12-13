@extends('layouts.app')
@section('title', 'Settings')
@section('page-title', 'Settings · ' . $tabs[$tab]['label'])

@section('content')
    <div class="page-header">
        <div>
            <h1>System settings</h1>
            <p>Branding, organisation details and system-wide preferences.</p>
        </div>
    </div>

    <nav class="tabs" aria-label="Settings sections">
        @foreach ($tabs as $key => $meta)
            <a href="{{ route('settings.edit', $key) }}" class="tab {{ $tab === $key ? 'active' : '' }}" @if ($tab === $key) aria-current="page" @endif>
                <x-icon :name="$meta['icon']"/> {{ $meta['label'] }}
            </a>
        @endforeach
    </nav>

    <form method="POST" action="{{ route('settings.update', $tab) }}" enctype="multipart/form-data" data-loading novalidate>
        @csrf
        @method('PUT')

        @include("settings.partials.{$tab}")

        <div class="form-actions">
            <a href="{{ route('settings.edit', $tab) }}" class="btn btn-secondary">Discard changes</a>
            <button type="submit" class="btn btn-primary" data-loading-text="Saving…"><x-icon name="check"/> Save changes</button>
        </div>
    </form>
@endsection
