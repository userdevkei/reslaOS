@extends('layouts.app')
@section('title', 'Marketing — ' . $plan->weekLabel())

@section('content')
    @php $editable = in_array($plan->status, ['draft', 'approved'], true) && auth()->user()->can('marketing.manage'); @endphp
    <div class="page-header">
        <div>
            <a href="{{ route('marketing.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to plans</a>
            <h1>{{ $plan->title }} {!! $plan->statusBadge() !!}</h1>
            <p>{{ $plan->weekLabel() }} · {{ $plan->branch?->name ?? 'Company-wide' }} · budget KES {{ number_format((float) $plan->budget, 0) }}</p>
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    <div class="week">
        @foreach ($days as $day)
            <div class="week-day {{ $day->isToday() ? 'is-today' : '' }}">
                <div class="week-head">{{ $day->format('D d M') }}</div>
                @foreach ($plan->activities->filter(fn ($a) => $a->scheduled_at?->isSameDay($day)) as $a)
                    <a href="#act-{{ $a->id }}" class="week-item channel-bg-{{ $a->channel }}">
                        <span class="small strong">{{ $a->scheduled_at->format('H:i') }} · {{ config("crm.marketing.channels.{$a->channel}") }}</span>
                        <span class="small">{{ $a->title }}</span>
                    </a>
                @endforeach
            </div>
        @endforeach
    </div>

    <div class="product-layout">
        <div class="stack">
            @foreach ($plan->activities as $a)
                @php $r = $results[$a->id] ?? ['leads' => 0, 'won' => 0, 'cpl' => null, 'value_won' => 0]; @endphp
                <div class="card" id="act-{{ $a->id }}">
                    <div class="card-header">
                        <h2 class="card-title">{{ $a->title }} {!! $a->statusBadge() !!}</h2>
                        <span class="mono small" title="Attribution code — put it on flyers, links and lead forms">{{ $a->code }}</span>
                    </div>
                    <div class="card-body stack-sm">
                        <div class="kv-inline small">
                            <span>{{ config("crm.marketing.channels.{$a->channel}") }}</span>
                            <span>{{ $a->scheduled_at ? local_datetime($a->scheduled_at) : 'Not scheduled' }}</span>
                            <span>Owner: {{ $a->owner?->name ?? '—' }}</span>
                            <span>Budget KES {{ number_format((float) $a->budget, 0) }} · spent {{ number_format((float) $a->actual_cost, 0) }}</span>
                            <span>Leads {{ $r['leads'] }}{{ $a->target_leads ? ' / ' . $a->target_leads : '' }} · won {{ $r['won'] }}{{ $r['cpl'] !== null ? ' · KES ' . number_format($r['cpl'], 0) . ' per lead' : '' }}</span>
                            @if ($a->isSendable() && $a->status !== 'planned')<span>Sent {{ $a->sent_count }} · failed {{ $a->failed_count }} · left out {{ $a->skipped_count }}</span>@endif
                        </div>
                        @if ($a->offer)<div><span class="strong">Offer:</span> {{ $a->offer }}</div>@endif
                        @if ($a->message)<div class="msg-preview">{!! nl2br(e($a->message)) !!}</div>@endif
                        @if ($a->whatsapp_template)<div class="small">WhatsApp template: <span class="mono">{{ $a->whatsapp_template }}</span></div>@endif
                    </div>
                    <div class="card-footer-bar">
                        @if ($a->isSendable() && $a->status === 'planned')
                            <button type="button" class="btn btn-ghost btn-sm" data-preview="{{ route('marketing.activities.preview', [$plan, $a]) }}">Check audience</button>
                            <span class="small muted" data-preview-out></span>
                            @can('marketing.send')
                                @if ($plan->status === 'approved')
                                    <form method="POST" action="{{ route('marketing.activities.send', [$plan, $a]) }}" data-confirm="Send to every consented customer in the audience now?" data-confirm-button="Send" data-confirm-tone="primary">@csrf<button type="submit" class="btn btn-primary btn-sm"><x-icon name="send"/> Send now</button></form>
                                @else<span class="small muted">Sending opens once the plan is approved.</span>@endif
                            @endcan
                        @endif
                        @if ($editable)
                            <details class="inline-pop"><summary class="btn btn-secondary btn-sm">Result & cost</summary>
                                <form method="POST" action="{{ route('marketing.activities.result', [$plan, $a]) }}" class="inline-pop-body stack-sm">@csrf
                                    <input type="number" step="any" min="0" name="actual_cost" class="input" value="{{ (float) $a->actual_cost }}" placeholder="Actual cost KES" aria-label="Actual cost">
                                    <textarea name="notes" class="input" rows="2" maxlength="2000" placeholder="What happened" aria-label="Notes">{{ $a->notes }}</textarea>
                                    @if ($a->status === 'planned')<select name="status" class="input input-sm" aria-label="Status"><option value="">Keep planned</option><option value="done">Done</option><option value="cancelled">Cancelled</option></select>@endif
                                    <button type="submit" class="btn btn-primary btn-sm">Save</button></form></details>
                            @if ($a->status === 'planned')
                                <details class="inline-pop inline-pop-wide"><summary class="btn btn-ghost btn-sm">Edit</summary>
                                    <form method="POST" action="{{ route('marketing.activities.update', [$plan, $a]) }}" class="inline-pop-body" novalidate>@csrf @method('PUT')
                                        @include('marketing.partials.activity-form', ['a' => $a])
                                        <button type="submit" class="btn btn-primary btn-sm mt-1">Save activity</button></form></details>
                            @endif
                        @endif
                    </div>
                </div>
            @endforeach

            @if ($editable)
                <form method="POST" action="{{ route('marketing.activities.store', $plan) }}" class="card" data-loading novalidate>
                    @csrf
                    <div class="card-header"><h2 class="card-title"><x-icon name="plus"/> Add an activity</h2></div>
                    <div class="card-body">@include('marketing.partials.activity-form', ['a' => new \App\Models\MarketingActivity()])</div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Add activity</button></div>
                </form>
            @endif
        </div>

        <aside class="stack">
            @include('workflow.panel', ['subject' => $plan, 'workflow' => 'marketing_plan'])
            <form method="POST" action="{{ route('marketing.update', $plan) }}" class="card" novalidate>
                @csrf @method('PUT')
                <div class="card-header"><h2 class="card-title">Objectives</h2></div>
                <div class="card-body stack-sm">
                    @if ($plan->status === 'draft' && auth()->user()->can('marketing.manage'))
                        <input type="text" name="title" class="input" value="{{ $plan->title }}" maxlength="150" aria-label="Theme">
                        <textarea name="objectives" class="input" rows="5" maxlength="5000" aria-label="Objectives">{{ $plan->objectives }}</textarea>
                        <button type="submit" class="btn btn-secondary btn-sm">Save</button>
                    @else
                        <div class="small">{!! nl2br(e($plan->objectives ?: '—')) !!}</div>
                    @endif
                </div>
            </form>
            @if ($plan->review)<div class="card"><div class="card-header"><h2 class="card-title">Review</h2></div><div class="card-body small">{!! nl2br(e($plan->review)) !!}</div></div>@endif
        </aside>
    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-preview]');
        if (!b) return;
        var out = b.parentNode.querySelector('[data-preview-out]');
        out.textContent = 'Counting…';
        fetch(b.getAttribute('data-preview'), {credentials: 'same-origin', headers: {Accept: 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (d) { out.textContent = d.eligible + ' will receive it · ' + d.no_consent + ' no consent · ' + d.suppressed + ' opted out · ' + d.no_phone + ' no number (of ' + d.total + ').'; })
            .catch(function () { out.textContent = 'Could not count.'; });
    });
</script>
@endpush
