{{-- Vertical bar chart (inline SVG, no library). $rows = [['label','short','value']], $unit = money|count --}}
@props(['rows' => [], 'unit' => 'money', 'height' => 200])
@php
    $W = 720; $H = (int) $height; $padL = 52; $padR = 8; $padT = 10; $padB = 24;
    $vals = array_map(fn ($r) => (float) $r['value'], $rows);
    $max = max(array_merge([0], $vals));
    // Four gridline steps of a "nice" size (1, 2, 2.5 or 5 × 10^n), so axis labels are round numbers.
    $nice = function ($v) { if ($v <= 0) return 1; $p = 10 ** floor(log10($v)); foreach ([1, 2, 2.5, 5, 10] as $m) { if ($v <= $m * $p) return $m * $p; } return 10 * $p; };
    $top = $nice($max / 4) * 4;
    $short = function ($v) {
        foreach ([[1e9, 'B'], [1e6, 'M'], [1e3, 'K']] as [$d, $u]) { if ($v >= $d) { return rtrim(rtrim(number_format($v / $d, 2, '.', ''), '0'), '.') . $u; } }
        return (string) round($v);
    };
    $n = max(1, count($rows)); $plotW = $W - $padL - $padR; $plotH = $H - $padT - $padB;
    $slot = $plotW / $n; $bw = max(2, $slot * 0.68);
    $every = $n > 20 ? 5 : ($n > 10 ? 2 : 1);
@endphp
<svg class="chart-svg" viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-label="{{ $attributes->get('aria-label', 'Bar chart') }}">
    @for ($i = 0; $i <= 4; $i++)
        @php($y = $padT + $plotH - $plotH * $i / 4)
        <line x1="{{ $padL }}" x2="{{ $W - $padR }}" y1="{{ $y }}" y2="{{ $y }}" class="chart-grid-line {{ $i === 0 ? 'is-base' : '' }}"/>
        <text x="{{ $padL - 6 }}" y="{{ $y + 3.5 }}" text-anchor="end" class="chart-axis">{{ $short($top * $i / 4) }}</text>
    @endfor
    @foreach ($rows as $i => $r)
        @php($v = (float) $r['value']) @php($h = $top > 0 ? $plotH * max(0, $v) / $top : 0) @php($x = $padL + $slot * $i + ($slot - $bw) / 2)
        <rect x="{{ round($x, 2) }}" y="{{ round($padT + $plotH - $h, 2) }}" width="{{ round($bw, 2) }}" height="{{ round(max($h, $v > 0 ? 1.5 : 0), 2) }}" rx="2" class="chart-bar {{ $loop->last ? 'is-last' : '' }}">
            <title>{{ $r['label'] }}: {{ $unit === 'money' ? 'KES ' : '' }}{{ number_format($v, $unit === 'money' ? 0 : 0) }}</title>
        </rect>
        @if ($i % $every === 0 || $loop->last)
            <text x="{{ round($padL + $slot * $i + $slot / 2, 2) }}" y="{{ $H - 6 }}" text-anchor="middle" class="chart-axis">{{ $r['short'] ?? $r['label'] }}</text>
        @endif
    @endforeach
</svg>
