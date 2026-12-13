@php $pct = fn ($v) => $v === null ? '—' : number_format($v, 1) . '%'; @endphp
<div class="card">
    <form class="filters-inline" method="GET" action="{{ route('suppliers.show', [$supplier, 'performance']) }}">
        @include('partials.forms.field', ['name' => 'from', 'label' => 'From', 'type' => 'date', 'value' => $perf['from']->toDateString()])
        @include('partials.forms.field', ['name' => 'to', 'label' => 'To', 'type' => 'date', 'value' => $perf['to']->toDateString()])
        <div class="form-group"><span class="label">&nbsp;</span><button type="submit" class="btn btn-secondary btn-sm">Apply</button></div>
    </form>
</div>

<div class="grid grid-stats">
    @foreach ([
        ['On-time delivery', $pct($perf['on_time_percent']), 'clock', $perf['late'] ? $perf['late'] . ' late' : 'first receipt ≤ expected date'],
        ['Fill rate', $pct($perf['fill_percent']), 'box', 'received ÷ ordered (completed LPOs)'],
        ['Avg. lead time', $perf['lead_days'] !== null ? $perf['lead_days'] . ' days' : '—', 'truck', $perf['quoted_lead'] !== null ? 'quoted ' . $perf['quoted_lead'] . ' days' : 'order → first receipt'],
        ['Received (KES)', number_format($perf['spend'], 0), 'download', $perf['orders'] . ' LPO(s), KES ' . number_format($perf['ordered_value'], 0) . ' ordered'],
        ['Over-deliveries', $perf['over_deliveries'], 'alert', 'lines received above the LPO'],
        ['Review score', $perf['review_average'] !== null ? number_format($perf['review_average'], 2) . ' / 5' : '—', 'check', $perf['reviews'] . ' review(s)'],
    ] as [$label, $value, $icon, $hint])
        <div class="card stat">
            <div class="stat-icon"><x-icon :name="$icon"/></div>
            <div>
                <div class="stat-label">{{ $label }}</div>
                <div class="stat-value">{{ $value }}</div>
                <div class="muted small">{{ $hint }}</div>
            </div>
        </div>
    @endforeach
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Reviews</h2><span class="muted small">Scores 1–5; the supplier rating is the average of the last 12 months.</span></div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"desc"]]'>
            <thead><tr><th>Period end</th>@foreach (\App\Models\SupplierReview::CRITERIA as $label)<th data-class="text-end">{{ $label }}</th>@endforeach<th data-class="text-end">Average</th><th>Comments</th><th>By</th></tr></thead>
            <tbody>
            @foreach ($reviews as $r)
                <tr>
                    <td data-order="{{ $r->period_end->timestamp }}">{{ $r->period_end->format('d M Y') }}</td>
                    @foreach (array_keys(\App\Models\SupplierReview::CRITERIA) as $k)<td>{{ $r->{$k} }}</td>@endforeach
                    <td class="strong">{{ number_format($r->average(), 2) }}</td>
                    <td class="cell-wrap small">{{ $r->comments }}</td>
                    <td>{{ $r->reviewer?->name }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

@can('suppliers.review')
    <form method="POST" action="{{ route('suppliers.reviews.store', $supplier) }}" class="card" data-loading novalidate>
        @csrf
        <div class="card-header"><h2 class="card-title">Record a review</h2></div>
        <div class="card-body">
            <div class="form-grid">
                @include('partials.forms.field', ['name' => 'period_end', 'label' => 'Period ending', 'type' => 'date', 'required' => true, 'value' => now()->toDateString()])
                @foreach (\App\Models\SupplierReview::CRITERIA as $k => $label)
                    @include('partials.forms.select', ['name' => $k, 'label' => $label, 'required' => true, 'value' => 3,
                        'options' => [5 => '5 — excellent', 4 => '4 — good', 3 => '3 — acceptable', 2 => '2 — poor', 1 => '1 — unacceptable']])
                @endforeach
                @include('partials.forms.field', ['name' => 'comments', 'label' => 'Comments', 'type' => 'textarea', 'maxlength' => 1000, 'full' => true])
            </div>
        </div>
        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm" data-loading-text="Saving…"><x-icon name="check"/> Save review</button></div>
    </form>
@endcan
