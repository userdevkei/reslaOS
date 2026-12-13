{{-- $rows: iterable of [label, value, url|null]; $dp decimals --}}
@php($rows = collect($rows)->values())
@php($max = max(1, $rows->max(fn ($r) => abs($r[1]))))
@if ($rows->isEmpty())<p class="muted small">Nothing in this period.</p>@else
<div class="hbars">@foreach ($rows as $r)
    <div class="hbar" title="{{ $r[0] }}: {{ number_format($r[1], $dp ?? 0) }}"><span class="hbar-label">@if (! empty($r[2]))<a href="{{ $r[2] }}">{{ $r[0] }}</a>@else{{ $r[0] }}@endif</span>
        <span class="hbar-track"><span class="hbar-fill" style="display:block;width:{{ round(abs($r[1]) / $max * 100, 1) }}%{{ $r[1] < 0 ? ';background:var(--danger)' : '' }}"></span></span>
        <span class="hbar-val">{{ number_format($r[1], $dp ?? 0) }}</span></div>
@endforeach</div>@endif
