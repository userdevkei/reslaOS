<!DOCTYPE html>
<html lang="en" data-theme-default="{{ $prefs['theme'] ?? 'light' }}" data-per-page="{{ $prefs['per_page'] ?? 25 }}">
<head>
    @include('partials.head')
</head>
<body class="portal-body">
@php
    $me = auth()->user();
    $nav = [
        'portal.dashboard'      => ['Home', 'home', 'portal.dashboard'],
        'portal.quotes.index'   => ['Quotations', 'file-text', 'portal.quotes.*'],
        'portal.orders.index'   => ['Orders', 'box', 'portal.orders.*'],
        'portal.invoices.index' => ['Invoices', 'credit-card', 'portal.invoices.*'],
        'portal.statement'      => ['Statement', 'landmark', 'portal.statement'],
        'portal.jobs.index'     => ['Service', 'wrench', 'portal.jobs.*'],
        'portal.requests.index' => ['My requests', 'inbox', 'portal.requests.*'],
    ];
@endphp
<header class="portal-top">
    <div class="portal-top-inner">
        <a href="{{ route('portal.dashboard') }}" class="portal-brand">@include('partials.logo')<span class="portal-brand-text">{{ $brand['system_name'] ?? config('app.name') }} <small>Customer portal</small></span></a>
        <div class="portal-top-actions">
            @can('portal.request')<a href="{{ route('portal.requests.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus"/> <span class="hide-xs">Request a quote</span></a>@endcan
            <button type="button" class="btn btn-ghost btn-icon" data-theme-toggle aria-label="Toggle dark mode"><x-icon name="moon" class="show-light"/><x-icon name="sun" class="show-dark"/></button>
            <div class="dropdown" data-dropdown>
                <button type="button" class="user-btn" data-dropdown-trigger aria-haspopup="true" aria-expanded="false">
                    <span class="avatar">{{ $me->initials }}</span><span class="user-name">{{ $me->first_name }}</span><x-icon name="chevron-down"/>
                </button>
                <div class="dropdown-menu" role="menu">
                    <div class="dropdown-header"><strong>{{ $me->name }}</strong><div class="muted small">{{ $portalCustomer->name }} · {{ $portalCustomer->code }}</div></div>
                    <a class="dropdown-item" href="{{ route('portal.account') }}" role="menuitem"><x-icon name="users"/> Account &amp; password</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="dropdown-item" role="menuitem"><x-icon name="logout"/> Sign out</button></form>
                </div>
            </div>
        </div>
    </div>
    <nav class="tabs portal-nav" aria-label="Portal">
        @foreach ($nav as $route => [$label, $icon, $pattern])
            <a href="{{ route($route) }}" class="tab {{ request()->routeIs($pattern) ? 'active' : '' }}" @if (request()->routeIs($pattern)) aria-current="page" @endif><x-icon name="{{ $icon }}"/> {{ $label }}</a>
        @endforeach
    </nav>
</header>

<main class="content portal-content">
    @include('partials.flash')
    @if ($errors->any())
        <div class="alert alert-error" role="alert"><x-icon name="alert"/><span>{{ $errors->first() }}</span></div>
    @endif
    @if ($portalCustomer->status !== 'active')
        <div class="notice mb-3"><x-icon name="alert"/><span>Your account is {{ strtolower(\App\Models\Customer::STATUSES[$portalCustomer->status][0] ?? $portalCustomer->status) }}. You can view your documents; please contact us to place new orders.</span></div>
    @endif
    @yield('content')
</main>

<footer class="app-footer">{{ $brand['footer_text'] ?? '' ?: '© ' . date('Y') . ' ' . ($brand['system_name'] ?? config('app.name')) }}</footer>
@include('partials.confirm-modal')
@include('partials.scripts')
@stack('scripts')
</body>
</html>
