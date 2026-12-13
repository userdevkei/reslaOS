<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>
@hasSection('title')
@yield('title') ·
@endif
{{ $brand['system_name'] }}</title>
@if ($favicon = brand_asset('favicon'))
<link rel="icon" href="{{ $favicon }}">
@endif
@php
    [$r, $g, $b] = hex_to_rgb($brand['primary_color']);
    $fontKey = array_key_exists($prefs['font_family'] ?? 'inter', config('fonts.families')) ? ($prefs['font_family'] ?? 'inter') : 'inter';
    $font    = config("fonts.families.{$fontKey}");
    $scale   = config('fonts.sizes.' . ($prefs['font_size'] ?? 'normal') . '.root', 100);
@endphp
<style>
@foreach ($font['weights'] as $w)
@font-face{font-family:"{{ $font['family'] }}";font-style:normal;font-weight:{{ $w }};font-display:swap;src:url("{{ asset("fonts/{$fontKey}/{$fontKey}-{$w}.woff2") }}") format("woff2")}
@endforeach
html{font-size:{{ $scale }}%}
:root{
  --font-ui:{!! $font['family'] ? '"' . e($font['family']) . '",' : '' !!}{!! config('fonts.fallback') !!};
  --brand:{{ $brand['primary_color'] }};
  --brand-600:{{ color_shade($brand['primary_color'], -14) }};
  --brand-rgb:{{ $r }},{{ $g }},{{ $b }};
  --brand-contrast:{{ readable_text($brand['primary_color']) }};
  --accent:{{ $brand['accent_color'] }};
  --accent-contrast:{{ readable_text($brand['accent_color']) }};
}
</style>
<script>
(function(){var d=document.documentElement,p=null;try{p=localStorage.getItem('theme')}catch(e){}
p=p||d.getAttribute('data-theme-default')||'system';
d.setAttribute('data-theme',p==='system'?(window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'):p);})();
</script>
<link rel="stylesheet" href="{{ asset('vendor/choices/choices.min.css') }}?v=11.2.4">
<link rel="stylesheet" href="{{ asset('vendor/datatables/dataTables.dataTables.min.css') }}?v=2.3.8">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
