<!DOCTYPE html>
<html lang="en" data-theme-default="{{ $prefs['theme'] }}" data-per-page="{{ $prefs['per_page'] }}">
<head>
    @include('partials.head')
</head>
<body>
<div class="app">
    @include('partials.sidebar')
    <div class="backdrop" data-sidebar-close></div>

    <div class="main">
        @include('partials.topbar')

        <main class="content">
            @include('partials.break-glass-banner')
            @include('partials.flash')
            @if ($errors->any())
                <div class="alert alert-error" role="alert">
                    <x-icon name="alert"/><span>Please correct the highlighted fields and try again.</span>
                </div>
            @endif
            @yield('content')
        </main>

        <footer class="app-footer">{{ $brand['footer_text'] ?: '© ' . date('Y') . ' ' . $brand['system_name'] }}</footer>
    </div>
</div>
@include('partials.confirm-modal')
@include('partials.scripts')
@stack('scripts')
</body>
</html>
