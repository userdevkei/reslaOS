@extends('layouts.portal')
@section('title', $job->number)

@section('content')
    @php
        $steps = ['troubleshooting' => 'Checked in', 'estimating' => 'Estimate', 'awaiting_authorisation' => 'Your approval', 'in_progress' => 'Work', 'quality_check' => 'Quality check', 'ready' => 'Ready', 'released' => 'Collected'];
        $order = array_keys($steps);
        $pos = match ($job->status) { 'booked' => -1, 'authorised', 'on_hold' => 3, default => array_search($job->status, $order, true) };
        $proposed = $job->lines->where('status', 'proposed');
        $visible = $job->lines->whereIn('status', ['proposed', 'authorised', 'declined']);
    @endphp
    <div class="page-header">
        <div>
            <h1>{{ $job->vehicle?->registration ?? 'Job' }} · {{ $job->number }}</h1>
            <p>{{ $job->vehicle?->label() }} · {{ $job->branch?->name }} · @include('portal.partials.job-badge', ['status' => $job->status])</p>
        </div>
        <div class="header-actions"><a href="{{ route('portal.jobs.index') }}" class="btn btn-secondary btn-sm"><x-icon name="arrow-left"/> Back</a>
            @if ($job->invoice && in_array($job->invoice->status, \App\Services\Portal\PortalService::INVOICE_STATES, true))<a href="{{ route('portal.invoices.pdf', $job->invoice_id) }}" target="_blank" class="btn btn-secondary btn-sm"><x-icon name="download"/> Invoice</a>@endif
        </div>
    </div>

    @if ($job->status !== 'cancelled')
        <ol class="stepper mb-3">
            @foreach ($steps as $k => $label)
                @php($i = $loop->index)
                <li class="{{ $pos !== false && $i < $pos ? 'done' : ($i === $pos ? 'current' : '') }}"><span>{{ $pos !== false && $i < $pos ? '✓' : $i + 1 }}</span>{{ $label }}</li>
            @endforeach
        </ol>
    @endif

    <div class="grid grid-2">
        <div class="stack">
            @if ($canAuthorise && $proposed->isNotEmpty())
                <form method="POST" action="{{ route('portal.jobs.authorise', $job->id) }}" class="card" data-loading novalidate>@csrf
                    <div class="card-header"><h2 class="card-title">Estimate — your authorisation needed</h2></div>
                    <div class="dt-wrap"><table class="table table-sm fs-sm">
                        <thead><tr><th><span class="sr-only">Authorise</span></th><th>Work / part</th><th class="text-end">Qty</th><th class="text-end">Amount incl. VAT</th></tr></thead>
                        <tbody>@foreach ($proposed as $l)
                            <tr><td><input type="checkbox" name="lines[]" value="{{ $l->id }}" checked aria-label="Authorise {{ $l->description }}" data-amount="{{ $l->totalWithTax() }}"></td>
                                <td class="cell-wrap">{{ $l->description }}<div class="muted small">{{ ucfirst($l->type) }}</div></td>
                                <td class="text-end">{{ rtrim(rtrim(number_format((float) $l->quantity, 2), '0'), '.') }}</td>
                                <td class="text-end">{{ format_money($l->totalWithTax()) }}</td></tr>
                        @endforeach</tbody>
                        <tfoot><tr><td colspan="3" class="text-end strong">Total of estimate</td><td class="text-end strong">{{ format_money($proposed->sum(fn ($l) => $l->totalWithTax())) }}</td></tr></tfoot>
                    </table></div>
                    <div class="card-body">
                        <div class="form-group"><label class="label" for="note">Note to the service advisor</label><input id="note" name="note" class="input" maxlength="500"></div>
                        <label class="check"><input type="checkbox" name="agree" value="1" required> I authorise the ticked work at the amounts shown. Unticked lines are declined.</label>
                    </div>
                    <div class="card-footer-bar card-actions"><button class="btn btn-primary btn-sm" data-loading-text="Sending…"><x-icon name="check"/> Authorise work</button></div>
                </form>
            @endif

            <div class="card">
                <div class="card-header"><h2 class="card-title">Work and parts</h2></div>
                @if ($visible->isEmpty())
                    <div class="empty">{{ in_array($job->status, ['booked', 'troubleshooting', 'estimating'], true) ? 'We are inspecting your vehicle and preparing the estimate.' : 'No lines yet.' }}</div>
                @else
                    <div class="dt-wrap"><table class="table table-sm fs-sm">
                        <thead><tr><th>Item</th><th class="text-end">Qty</th><th class="text-end">Amount incl. VAT</th><th>Status</th></tr></thead>
                        <tbody>@foreach ($visible as $l)
                            <tr><td class="cell-wrap">{{ $l->description }}</td><td class="text-end">{{ rtrim(rtrim(number_format((float) $l->quantity, 2), '0'), '.') }}</td>
                                <td class="text-end">{{ format_money($l->totalWithTax()) }}</td>
                                <td><span class="badge {{ ['authorised' => 'badge-success', 'declined' => '', 'proposed' => 'badge-warning'][$l->status] ?? '' }}">{{ ['authorised' => 'Authorised', 'declined' => 'Declined', 'proposed' => 'Awaiting you'][$l->status] ?? $l->status }}</span></td></tr>
                        @endforeach</tbody>
                    </table></div>
                @endif
            </div>
        </div>

        <div class="stack">
            <div class="card"><div class="card-body">
                <dl class="kv">
                    <dt>Job type</dt><dd>{{ \App\Models\ServiceJob::TYPES[$job->job_type] ?? $job->job_type }}</dd>
                    <dt>Your concern</dt><dd>{{ $job->complaint ?: '—' }}</dd>
                    @if ($job->diagnosis)<dt>Our findings</dt><dd>{{ $job->diagnosis }}</dd>@endif
                    <dt>Arrived</dt><dd>{{ $job->arrived_at ? local_datetime($job->arrived_at) : '—' }}</dd>
                    <dt>Promised</dt><dd>{{ $job->promised_at ? local_datetime($job->promised_at) : '—' }}</dd>
                    @if ($job->released_at)<dt>Released</dt><dd>{{ local_datetime($job->released_at) }}</dd>@endif
                    @if ($job->next_service_date || $job->next_service_km)<dt>Next service</dt><dd>{{ $job->next_service_date?->format('d/m/Y') }}{{ $job->next_service_km ? ' or ' . number_format($job->next_service_km) . ' km' : '' }}</dd>@endif
                </dl>
            </div></div>
            @if ($job->recommendations)
                <div class="card"><div class="card-header"><h2 class="card-title">Recommendations</h2></div><div class="card-body small" style="white-space:pre-line">{{ $job->recommendations }}</div></div>
            @endif
            @if ($job->authorisations->isNotEmpty())
                <div class="card"><div class="card-header"><h2 class="card-title">Authorisations</h2></div>
                    <ul class="activity-list">@foreach ($job->authorisations as $a)
                        <li><span class="activity-text strong">{{ format_money($a->amount) }}</span><span class="muted small">{{ ucfirst($a->kind) }} · {{ $a->authorised_by_name }} · {{ \App\Models\ServiceJobAuthorisation::METHODS[$a->method] ?? $a->method }} · {{ local_datetime($a->created_at) }}</span></li>
                    @endforeach</ul>
                </div>
            @endif
        </div>
    </div>
@endsection
