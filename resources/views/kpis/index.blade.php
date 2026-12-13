@extends('layouts.app')
@section('title', 'KPI definitions')
@section('content')
    <div class="page-header">
        <div><a href="{{ route('dashboard') }}" class="back-link"><x-icon name="arrow-left"/> Dashboard</a><h1>KPI definitions{{ $edit ? ' and targets' : '' }}</h1>
            <p>Each dashboard figure with its definition, formula, source tables, owner, target and alert threshold. Values are all branches, refreshed every {{ config('dashboard.cache_minutes') }} minutes.</p></div>
    </div>
    @if ($edit)<form method="POST" action="{{ route('kpis.update') }}" novalidate>@csrf @method('PUT')@endif
    @foreach ($areas as $ak => $a)
        @php($rows = $defs->where('area', $ak))
        @continue($rows->isEmpty())
        <div class="card mb-1"><div class="card-header"><h2 class="card-title">{{ $a['label'] }}</h2><span class="muted small">{{ $a['question'] }}</span></div>
            <div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
                <thead><tr><th>KPI</th><th>Definition and formula</th><th>Source</th><th>Owner</th><th class="text-end">Now</th><th>Target</th><th>Alert</th></tr></thead>
                <tbody>@foreach ($rows as $key => $k) @php($v = $values[$key] ?? null)
                    <tr><td class="strong">{{ $k['label'] }}<div class="muted small mono">{{ $key }}</div></td>
                        <td class="wrap small">{{ $k['definition'] }}<div class="mono muted">{{ $k['formula'] }}</div></td>
                        <td class="small mono wrap">{{ $k['source'] }}</td><td class="small">{{ $k['owner'] }}</td>
                        <td class="text-end"><span class="kpi-dot kpi-{{ $v['status'] ?? 'na' }}"></span> {{ ($v['value'] ?? null) === null ? '—' : number_format($v['value'], $k['unit'] === 'pct' || $k['unit'] === 'hours' ? 1 : 0) . ($k['unit'] === 'pct' ? '%' : '') }}</td>
                        @if ($edit)
                            <td><input type="number" step="any" name="k[{{ $key }}][target]" class="input input-sm" value="{{ $k['target'] }}" style="max-width:7rem"></td>
                            <td style="white-space:nowrap"><select name="k[{{ $key }}][alert_op]" class="input input-sm" style="max-width:6rem"><option value="">None</option><option value=">" @selected(($k['alert'][0] ?? '') === '>')>Above</option><option value="<" @selected(($k['alert'][0] ?? '') === '<')>Below</option></select>
                                <input type="number" step="any" name="k[{{ $key }}][alert_value]" class="input input-sm" value="{{ $k['alert'][1] ?? '' }}" style="max-width:7rem"></td>
                        @else
                            <td class="small">{{ $k['target'] ?? '—' }}</td><td class="small">{{ $k['alert'] ? ($k['alert'][0] === '>' ? 'Above ' : 'Below ') . $k['alert'][1] : '—' }}</td>
                        @endif</tr>
                @endforeach</tbody></table></div></div>
    @endforeach
    @if ($edit)<div class="mb-1"><button class="btn btn-primary btn-sm">Save targets</button> <span class="hint">Units: money in KES, percentages as numbers (25 = 25%), hours.</span></div></form>@endif
@endsection
