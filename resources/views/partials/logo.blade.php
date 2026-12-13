@php
    $light = brand_asset('logo_light');
    $dark  = brand_asset('logo_dark');
    $on    = $on ?? 'theme';
@endphp
@if ($light || $dark)
    @if ($on === 'dark')
        <img src="{{ $dark ?: $light }}" alt="{{ $brand['system_name'] }}">
    @elseif ($on === 'light')
        <img src="{{ $light ?: $dark }}" alt="{{ $brand['system_name'] }}">
    @elseif ($light && $dark)
        <img class="show-light" src="{{ $light }}" alt="{{ $brand['system_name'] }}">
        <img class="show-dark" src="{{ $dark }}" alt="{{ $brand['system_name'] }}">
    @else
        <img src="{{ $light ?: $dark }}" alt="{{ $brand['system_name'] }}">
    @endif
@else
    <span class="logo-mark">{{ brand_initials() }}</span>
    <span class="brand-name">{{ $brand['short_name'] }}</span>
@endif
