<!DOCTYPE html>
<html lang="en" data-theme-default="{{ $prefs['theme'] }}" data-per-page="{{ $prefs['per_page'] }}">
<head>
    @include('partials.head')
</head>
<body>
@php $panelOnDark = readable_text($brand['accent_color']) === '#ffffff'; @endphp
<div class="auth">
    <aside class="auth-brand" @if ($bg = brand_asset('login_background')) style="--auth-bg:url('{{ $bg }}')" @endif>
        <div class="auth-brand-inner">
            <div class="auth-brand-logo">@include('partials.logo', ['on' => $panelOnDark ? 'dark' : 'light'])</div>
            <div>
                <h1>{{ $brand['system_name'] }}</h1>
                @if ($brand['tagline'])<p>{{ $brand['tagline'] }}</p>@endif
            </div>
            <small>{{ $brand['footer_text'] ?: '© ' . date('Y') . ' ' . ($org['trading_name'] ?: $org['legal_name'] ?: $brand['system_name']) }}</small>
        </div>
    </aside>

    <main class="auth-main">
        <div class="auth-card">
            <div class="auth-mobile-logo brand">@include('partials.logo', ['on' => 'theme'])</div>
            @yield('content')
            <p class="auth-foot">Protected system. Access is monitored and audited.</p>
        </div>
    </main>
</div>
@include('partials.scripts')
</body>
</html>
