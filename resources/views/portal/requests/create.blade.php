@extends('layouts.portal')
@section('title', 'Request a quote')

@section('content')
    @php($oldLines = old('lines', [['part_number' => '', 'description' => '', 'quantity' => 1]]))
    <div class="page-header"><div><h1>Request a quote</h1><p>List the parts or services you need. Part numbers help but aren't required — a clear description is enough.</p></div></div>

    <form method="POST" action="{{ route('portal.requests.store') }}" class="stack" data-loading novalidate>@csrf
        <div class="card" data-repeater data-repeater-next="{{ count($oldLines) }}">
            <div class="card-header"><h2 class="card-title">What do you need?</h2><button type="button" class="btn btn-secondary btn-sm" data-repeater-add><x-icon name="plus"/> Add line</button></div>
            <div class="card-body">
                <div class="repeater-row portal-req-row repeater-head" data-repeater-head><span>Part number (optional)</span><span>Description *</span><span>Qty *</span><span></span></div>
                <div class="repeater-list" data-repeater-list>
                    @foreach ($oldLines as $i => $l)
                        @include('portal.requests.partials.line', ['i' => $i, 'l' => $l])
                    @endforeach
                </div>
                @error('lines')<span class="error">{{ $message }}</span>@enderror
                <template data-repeater-template>@include('portal.requests.partials.line', ['i' => '__i__', 'l' => ['part_number' => '', 'description' => '', 'quantity' => 1]])</template>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">Vehicle and timing</h2></div>
            <div class="card-body"><div class="form-grid">
                @if ($vehicles->isNotEmpty())
                    <div class="form-group"><label class="label" for="customer_vehicle_id">Your vehicle</label>
                        <select id="customer_vehicle_id" name="customer_vehicle_id"><option value="">— Not for a listed vehicle —</option>@foreach ($vehicles as $id => $label)<option value="{{ $id }}" @selected(old('customer_vehicle_id') === $id)>{{ $label }}</option>@endforeach</select></div>
                @endif
                <div class="form-group"><label class="label" for="vehicle_text">{{ $vehicles->isNotEmpty() ? 'Or another vehicle' : 'Vehicle' }} (registration / chassis / model)</label>
                    <input id="vehicle_text" name="vehicle_text" class="input" maxlength="120" value="{{ old('vehicle_text') }}" placeholder="e.g. KDA 123X, Isuzu NQR 2019"></div>
                <div class="form-group"><label class="label" for="needed_by">Needed by</label><input id="needed_by" name="needed_by" class="input" maxlength="40" value="{{ old('needed_by') }}" placeholder="e.g. Friday, urgent"></div>
                <div class="form-group span-2"><label class="label" for="notes">Anything else?</label><textarea id="notes" name="notes" class="input" rows="3" maxlength="2000">{{ old('notes') }}</textarea></div>
            </div></div>
            <div class="card-footer-bar card-actions">
                <a href="{{ route('portal.requests.index') }}" class="btn btn-secondary btn-sm">Cancel</a>
                <button type="submit" class="btn btn-primary btn-sm" data-loading-text="Sending…"><x-icon name="send"/> Send request</button>
            </div>
        </div>
    </form>
@endsection
