@extends('layouts.app')
@section('title', 'Stock reports')

@section('content')
    <div class="page-header">
        <div>
            <h1>Stock reports</h1>
            <p>Valuation, stock cards, reorder needs and slow-moving stock. Every report can be exported to Excel.</p>
        </div>
    </div>
    <div class="setup-grid">
        <a href="{{ route('stock.index') }}" class="card setup-card">
            <span class="integration-icon"><x-icon name="box"/></span>
            <span class="setup-card-body"><span class="strong">Stock on hand</span><span class="muted small">Quantities by state, cost and value per product.</span></span>
        </a>
        <a href="{{ route('stock.ledger') }}" class="card setup-card">
            <span class="integration-icon"><x-icon name="activity"/></span>
            <span class="setup-card-body"><span class="strong">Stock ledger</span><span class="muted small">Every movement, filterable and exportable.</span></span>
        </a>
        @foreach ($reports as $key => [$title, $desc, $icon])
            <a href="{{ route('stock.reports.show', $key) }}" class="card setup-card">
                <span class="integration-icon"><x-icon :name="$icon"/></span>
                <span class="setup-card-body"><span class="strong">{{ $title }}</span><span class="muted small">{{ $desc }}</span></span>
            </a>
        @endforeach
    </div>
@endsection
