{{-- $k: KPI definition + value/status/at/url --}}
@php
    $v = $k['value'];
    $fmt = $v === null ? '—' : match ($k['unit']) {
        'money' => number_format($v, 0),
        'pct'   => number_format($v, 1) . '%',
        'hours' => number_format($v, 1) . ' h',
        default => number_format($v, 0),
    };
    $tag = $k['url'] ? 'a' : 'div';
    $alertTxt = $k['alert'] ? 'Alert when ' . ($k['alert'][0] === '>' ? 'above ' : 'below ') . number_format((float) $k['alert'][1], fmod((float) $k['alert'][1], 1) ? 2 : 0) : 'No alert set';
@endphp
<{{ $tag }} @if ($k['url']) href="{{ $k['url'] }}" @endif class="kpi kpi-{{ $k['status'] }}" title="{{ $k['definition'] }}">
    <span class="kpi-label">{{ $k['label'] }}</span>
    <span class="kpi-value">@if ($k['unit'] === 'money' && $v !== null)<small>KES</small> @endif{{ $fmt }}</span>
    <span class="kpi-meta">
        @if ($k['target'] !== null)Target {{ number_format((float) $k['target'], fmod((float) $k['target'], 1) ? 1 : 0) }}{{ $k['unit'] === 'pct' ? '%' : '' }} · @endif
        {{ $v === null ? 'No data / not available here' : $alertTxt }}
    </span>
</{{ $tag }}>
