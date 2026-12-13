@extends('layouts.app')
@section('title', 'Import products')

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('products.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to products</a>
            <h1>Import products</h1>
            <p>Excel or CSV, one row per product, matched on SKU. All-or-nothing: if any row fails, nothing is saved.</p>
        </div>
        <a href="{{ route('products.import.template') }}" class="btn btn-secondary"><x-icon name="download"/> Download template</a>
    </div>

    <div class="settings-grid">
        <form method="POST" action="{{ route('products.import.store') }}" enctype="multipart/form-data" class="card" data-loading novalidate>
            @csrf
            <div class="card-header"><h2 class="card-title">Upload file</h2></div>
            <div class="card-body stack">
                <label class="dropzone" for="import_file">
                    <x-icon name="upload"/>
                    <span><span class="strong">Choose a .xlsx, .xls or .csv file</span> — max 20 MB, {{ number_format(config('inventory.products.import_max_rows')) }} rows.</span>
                    <input id="import_file" type="file" name="file" accept=".xlsx,.xls,.csv">
                </label>
                @error('file')<span class="error">{{ $message }}</span>@enderror
                @include('partials.forms.switch', ['name' => 'dry_run', 'label' => 'Check only (do not save)', 'checked' => true,
                    'hint' => 'Validates every row and reports what would happen. Untick to import.'])
            </div>
            <div class="card-footer-bar">
                <button type="submit" class="btn btn-primary" data-loading-text="Processing…"><x-icon name="upload"/> Upload</button>
            </div>
        </form>

        <div class="card">
            <div class="card-header"><h2 class="card-title">How it works</h2></div>
            <div class="card-body small">
                <ul class="checklist">
                    <li>New SKU creates a draft; existing SKU updates it.</li>
                    <li>Codes (category, brand, unit, tax class) must exist in Setup — see the template's Reference sheet.</li>
                    <li>Blank unit/tax take the category default.</li>
                    <li>Specs are <span class="mono">spec:CODE</span> columns. Blank cells leave the spec unchanged.</li>
                    <li>Alternate numbers (separated by ;) are added, never removed.</li>
                    <li>Status <span class="mono">active</span> runs the activation checks (required specs etc.).</li>
                    <li>Fitment, images and supersession are managed on each product.</li>
                </ul>
            </div>
        </div>
    </div>

    @if ($report)
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{{ $report['file'] ?? 'Result' }}</h2>
                <span class="muted small">{{ $report['rows'] }} rows · {{ $report['created'] }} {{ $report['ok'] && ! $report['dry_run'] ? 'created' : 'to create' }} · {{ $report['updated'] }} {{ $report['ok'] && ! $report['dry_run'] ? 'updated' : 'to update' }}</span>
            </div>
            @if ($report['errors'])
                @if (($report['error_rows'] ?? 0) > count($report['errors']))
                    <div class="card-footer-bar muted small">{{ number_format($report['error_rows']) }} rows have problems; the first {{ count($report['errors']) }} are listed.</div>
                @endif
                <div class="dt-wrap">
                    <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"asc"]]'>
                        <thead><tr><th>Row</th><th>Problems</th></tr></thead>
                        <tbody>
                        @foreach ($report['errors'] as $row => $messages)
                            <tr><td data-order="{{ $row }}" class="mono">{{ $row }}</td><td class="cell-wrap">{{ implode(' ', $messages) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="empty">{{ $report['dry_run'] ? 'Every row is valid.' : 'Import complete.' }}</div>
            @endif
        </div>
    @endif
@endsection
