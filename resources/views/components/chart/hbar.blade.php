{{-- Horizontal bars (label · bar · value). $rows = [['label','value','note'?,'tone'?]] — tone: ok|warn|bad|neutral --}}
@props(['rows' => [], 'unit' => 'money'])
@php($max = max(array_merge([0], array_map(fn ($r) => (float) $r['value'], $rows))))
<div class="hbars">
    @forelse ($rows as $r)
        @php($v = (float) $r['value']) @php($pct = $max > 0 ? max(0, $v) / $max * 100 : 0)
        <div class="hbar-row" title="{{ $r['label'] }}: {{ $unit === 'money' ? 'KES ' : '' }}{{ number_format($v, 0) }}{{ isset($r['note']) ? ' · ' . $r['note'] : '' }}">
            <span class="hbar-label">{{ $r['label'] }}@if (! empty($r['note']))<span class="muted"> · {{ $r['note'] }}</span>@endif</span>
            <span class="hbar-track">@if ($v > 0)<span class="hbar-fill tone-{{ $r['tone'] ?? 'brand' }}" style="width: {{ max(1, round($pct, 2)) }}%"></span>@endif</span>
            <span class="hbar-value">{{ $unit === 'money' ? number_format($v, 0) : number_format($v) }}</span>
        </div>
    @empty
        <div class="muted small">No data yet.</div>
    @endforelse
</div>
