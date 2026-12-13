{{-- $series: [key => value]; $labelFn(key) → axis label; $forecast: [key => value] drawn dashed --}}
@php($series = collect($series)) @php($forecast = collect($forecast ?? []))
@php($all = $series->union($forecast))
@php($max = max(1, $all->max(fn ($v) => abs($v))))
@if ($series->isEmpty())<p class="muted small">Nothing in this period.</p>@else
<div class="cols" role="img" aria-label="{{ $aria ?? 'Trend' }}">@foreach ($all as $k => $v)
    <div class="col" title="{{ $labelFn($k) }}: KES {{ number_format($v, 0) }}{{ $forecast->has($k) ? ' (forecast)' : '' }}"><div class="col-fill {{ $forecast->has($k) ? 'fc' : '' }} {{ $v < 0 ? 'neg' : '' }}" style="height:{{ round(abs($v) / $max * 100, 1) }}%"></div></div>
@endforeach</div>
<div class="col-axis">@foreach ($all as $k => $v)<span>{{ $all->count() <= 16 || $loop->index % (int) ceil($all->count() / 12) === 0 ? $labelFn($k) : '' }}</span>@endforeach</div>
@endif
