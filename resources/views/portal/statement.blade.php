@extends('layouts.portal')
@section('title', 'Statement')

@section('content')
    <div class="page-header">
        <div><h1>Statement of account</h1><p>{{ $st['from']->format('d/m/Y') }} – {{ $st['to']->format('d/m/Y') }}</p></div>
        <div class="header-actions"><a href="{{ route('portal.statement', ['from' => $st['from']->toDateString(), 'to' => $st['to']->toDateString(), 'pdf' => 1]) }}" target="_blank" class="btn btn-secondary btn-sm"><x-icon name="download"/> PDF</a></div>
    </div>

    <div class="card mb-3">
        <form class="filters-inline" method="GET">
            <div class="form-group"><label class="label" for="from">From</label><input id="from" type="date" name="from" class="input" value="{{ $st['from']->toDateString() }}"></div>
            <div class="form-group"><label class="label" for="to">To</label><input id="to" type="date" name="to" class="input" value="{{ $st['to']->toDateString() }}"></div>
            <div class="form-group" style="align-self:end"><button class="btn btn-secondary btn-sm">Show</button></div>
        </form>
        <div class="dt-wrap"><table class="table table-sm fs-sm">
            <thead><tr><th>Date</th><th>Reference</th><th>Details</th><th class="text-end">Debit</th><th class="text-end">Credit</th><th class="text-end">Balance</th></tr></thead>
            <tbody>
                <tr><td>{{ $st['from']->format('d/m/Y') }}</td><td></td><td class="strong">Opening balance</td><td></td><td></td><td class="text-end strong">{{ format_money($st['opening']) }}</td></tr>
                @foreach ($st['lines'] as $l)
                    <tr><td>{{ $l['date']->format('d/m/Y') }}</td><td class="mono">{{ $l['ref'] }}</td><td class="cell-wrap">{{ $l['text'] }}</td>
                        <td class="text-end">{{ $l['debit'] ? format_money($l['debit']) : '' }}</td><td class="text-end">{{ $l['credit'] ? format_money($l['credit']) : '' }}</td><td class="text-end">{{ format_money($l['balance']) }}</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr><td colspan="5" class="text-end strong">Closing balance</td><td class="text-end strong">{{ format_money($st['closing']) }}</td></tr></tfoot>
        </table></div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Ageing</h2></div>
        <div class="card-body">
            <div class="kpi-grid">
                @foreach (config('finance.collections.buckets') as $i => $b)
                    <div class="kpi {{ $i > 0 && ($st['buckets'][$i] ?? 0) > 0 ? 'kpi-warn' : '' }}"><span class="kpi-label">{{ $b[2] }} days</span><span class="kpi-value">{{ format_money($st['buckets'][$i] ?? 0) }}</span></div>
                @endforeach
            </div>
        </div>
    </div>
@endsection
