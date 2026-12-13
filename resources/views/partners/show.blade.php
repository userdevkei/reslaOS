@extends('layouts.app')
@section('title', $party->display_name)

@section('content')
    @php $canManage = auth()->user()->can('partners.manage'); @endphp
    <div class="page-header">
        <div>
            <a href="{{ route('partners.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to partners</a>
            <h1>{{ $party->display_name }} {!! $partner->statusBadge() !!}</h1>
            <p><span class="mono">{{ $partner->code }}</span> · {{ config("crm.partners.types.{$partner->type}") }}{{ $partner->regions ? ' · ' . $partner->regions : '' }}</p>
        </div>
        @if ($canManage)
            <div class="header-actions">
                <details class="inline-pop"><summary class="btn btn-secondary btn-sm">Change status</summary>
                    <form method="POST" action="{{ route('partners.status', $partner) }}" class="inline-pop-body stack-sm">@csrf
                        <select name="status" class="input input-sm" aria-label="Status">@foreach (\App\Models\Partner::STATUSES as $v => [$l])<option value="{{ $v }}" @selected($partner->status === $v)>{{ $l }}</option>@endforeach</select>
                        <input type="text" name="note" class="input" required maxlength="255" placeholder="Reason" aria-label="Reason">
                        <button type="submit" class="btn btn-primary btn-sm">Save</button></form></details>
            </div>
        @endif
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif
    @if ($partner->agreement_end?->isPast())<div class="notice notice-warning"><x-icon name="alert"/><span>Agreement ended {{ $partner->agreement_end->format('d M Y') }}.</span></div>@endif

    <div class="grid grid-stats">
        @foreach ([['Invited (12 m)', $score['invited']], ['Response rate', $score['response_rate'] !== null ? $score['response_rate'] . '%' : '—'], ['Won', $score['won']],
                   ['Quoted lead time', $score['quoted_lead'] !== null ? round($score['quoted_lead'], 1) . ' d' : '—'], ['Actual lead time', $score['actual_lead'] !== null ? $score['actual_lead'] . ' d' : '—'],
                   ['Genuine parts offered', $score['genuine_share'] !== null ? $score['genuine_share'] . '%' : '—']] as [$l, $v])
            <div class="card stat"><div class="stat-icon"><x-icon name="handshake"/></div><div><div class="stat-label">{{ $l }}</div><div class="stat-value">{{ $v }}</div></div></div>
        @endforeach
    </div>

    <div class="product-layout">
        <form method="POST" action="{{ route('partners.update', $partner) }}" class="stack" data-loading novalidate autocomplete="off">
            @csrf @method('PUT')
            @include('partners.partials.form', ['readonly' => ! $canManage])
            @if ($canManage)<div class="form-actions"><button type="submit" class="btn btn-primary btn-sm">Save</button></div>@endif
        </form>
        <aside class="stack">
            <div class="card"><div class="card-header"><h2 class="card-title">Recent offers</h2></div><div class="card-body stack-sm">
                @forelse ($offers as $o)
                    <div><a href="{{ route('partners.rfqs.show', $o->rfq_id) }}">{{ $o->rfq?->number }}</a> · KES {{ number_format($o->landedCost(), 0) }} · {{ $o->lead_days }} d
                        <span class="badge {{ $o->status === 'selected' ? 'badge-success' : '' }}">{{ $o->status }}</span></div>
                @empty<span class="muted">None yet.</span>@endforelse
            </div></div>
            @if ($partner->notes)<div class="card"><div class="card-header"><h2 class="card-title">Notes</h2></div><div class="card-body small">{!! nl2br(e($partner->notes)) !!}</div></div>@endif
        </aside>
    </div>
@endsection
