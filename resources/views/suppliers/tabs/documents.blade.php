@php
    $canVerify = auth()->user()->can('suppliers.approve');
    $current   = $documents->filter(fn ($d) => in_array($d->status, ['submitted', 'verified'], true))->keyBy('type');
@endphp

@if ($required)
    <div class="card">
        <div class="card-header"><h2 class="card-title">Required for {{ strtolower(\App\Models\Supplier::TYPES[$supplier->type] ?? $supplier->type) }}</h2></div>
        <div class="card-body">
            <ul class="checklist">
                @foreach ($required as $type)
                    @php $d = $current[$type] ?? null; $ok = $d && $d->isCurrent(); @endphp
                    <li class="{{ $ok ? ($d->status === 'verified' ? 'is-done' : 'is-partial') : 'is-missing' }}">
                        <x-icon :name="$ok ? 'check' : 'alert'"/>
                        <span class="strong">{{ $types[$type]['label'] ?? $type }}</span>
                        <span class="muted small">
                            @if (! $d) missing
                            @elseif (! $ok) expired {{ $d->expires_on?->format('d M Y') }}
                            @else {{ $d->status === 'verified' ? 'verified' : 'awaiting verification' }}{{ $d->expires_on ? ' · valid to ' . $d->expires_on->format('d M Y') : '' }}
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
@endif

<div class="card">
    <div class="card-header"><h2 class="card-title">Documents</h2><span class="muted small">Each file is fingerprinted (SHA-256) on upload and re-checked every time it is opened.</span></div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable data-order='[]'>
            <thead><tr><th>Document</th><th>Number</th><th>Valid</th><th>Status</th><th>File</th><th>Uploaded</th><th data-orderable="false" data-searchable="false" data-class="text-end">Actions</th></tr></thead>
            <tbody>
            @foreach ($documents as $doc)
                <tr class="{{ in_array($doc->status, ['replaced', 'rejected'], true) ? 'row-muted' : '' }}">
                    <td class="strong">{{ $doc->typeLabel() }}@if ($doc->notes)<div class="muted small cell-wrap">{{ $doc->notes }}</div>@endif</td>
                    <td class="mono">{{ $doc->number ?? '—' }}</td>
                    <td data-order="{{ $doc->expires_on?->timestamp ?? 0 }}">
                        {{ $doc->issued_on?->format('d M Y') ?? '—' }} → {{ $doc->expires_on?->format('d M Y') ?? 'no expiry' }}
                    </td>
                    <td>{!! $doc->statusBadge() !!}@if ($doc->verifier)<div class="muted small">{{ $doc->status === 'rejected' ? 'rejected' : 'verified' }} by {{ $doc->verifier->name }}</div>@endif</td>
                    <td class="small">
                        @if ($doc->file)
                            {{ \Illuminate\Support\Str::limit($doc->file->original_name, 30) }} · {{ number_format($doc->file->size / 1024) }} KB
                            <div>{!! $doc->file->integrityBadge() !!} <span class="mono muted" title="{{ $doc->file->sha256 }}">{{ $doc->file->shortHash() }}…</span></div>
                        @endif
                    </td>
                    <td data-order="{{ $doc->created_at?->timestamp }}">{{ local_datetime($doc->created_at) }}<div class="muted small">{{ $doc->creator?->name }}</div></td>
                    <td>
                        <div class="actions">
                            @if ($doc->file)
                                <a href="{{ route('suppliers.documents.show', [$supplier, $doc]) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">Open</a>
                                <a href="{{ route('suppliers.documents.show', [$supplier, $doc, 'download' => 1]) }}" class="btn btn-ghost btn-sm" aria-label="Download"><x-icon name="download"/></a>
                            @endif
                            @if ($canVerify && $doc->status === 'submitted' && ($doc->created_by !== auth()->id() || auth()->user()->is_platform_admin))
                                <form method="POST" action="{{ route('suppliers.documents.verify', [$supplier, $doc, 'verify']) }}" data-confirm="Verify {{ $doc->typeLabel() }}? Check the number and dates against the file." data-confirm-button="Verify" data-confirm-tone="primary">
                                    @csrf <button type="submit" class="btn btn-primary btn-sm">Verify</button>
                                </form>
                                <details class="inline-pop">
                                    <summary class="btn btn-ghost-danger btn-sm">Reject</summary>
                                    <form method="POST" action="{{ route('suppliers.documents.verify', [$supplier, $doc, 'reject']) }}" class="inline-pop-body">
                                        @csrf
                                        <input type="text" name="note" class="input" maxlength="255" required placeholder="Reason" aria-label="Reason">
                                        <button type="submit" class="btn btn-danger btn-sm">Reject</button>
                                    </form>
                                </details>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

@if ($canEdit)
    <form method="POST" action="{{ route('suppliers.documents.store', $supplier) }}" enctype="multipart/form-data" class="card" data-loading novalidate>
        @csrf
        <div class="card-header"><h2 class="card-title">Upload a document</h2><span class="muted small">{{ strtoupper(implode(', ', config('suppliers.mimes'))) }} · max {{ round(config('suppliers.max_kb') / 1024) }} MB · a new copy replaces the previous one of the same type</span></div>
        <div class="card-body">
            <div class="form-grid">
                @include('partials.forms.select', ['name' => 'type', 'label' => 'Document', 'required' => true,
                    'options' => collect($types)->mapWithKeys(fn ($t, $k) => [$k => $t['label'] . (in_array($k, $required, true) ? ' (required)' : '')])->all(),
                    'value' => collect($required)->first(fn ($t) => ! isset($current[$t])) ?? 'other'])
                @include('partials.forms.field', ['name' => 'number', 'label' => 'Number', 'maxlength' => 80, 'placeholder' => 'PIN / certificate no.'])
                @include('partials.forms.field', ['name' => 'issued_on', 'label' => 'Issued on', 'type' => 'date'])
                @include('partials.forms.field', ['name' => 'expires_on', 'label' => 'Expires on', 'type' => 'date', 'hint' => 'Required for documents that expire (tax compliance, permits…).'])
                @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'maxlength' => 255, 'full' => true])
                <div class="form-group span-2">
                    <label class="label" for="doc_file">File <span class="req">*</span></label>
                    <input id="doc_file" type="file" name="file" class="input @error('file') is-invalid @enderror" accept="{{ collect(config('suppliers.mimes'))->map(fn ($m) => '.' . $m)->implode(',') }}">
                    @error('file')<span class="error">{{ $message }}</span>@enderror
                </div>
            </div>
        </div>
        <div class="card-footer-bar">
            <button type="submit" class="btn btn-primary btn-sm" data-loading-text="Uploading…"><x-icon name="upload"/> Upload</button>
            @if (! auth()->user()->is_platform_admin)<span class="muted small">Someone with supplier approval rights verifies it against the original.</span>@endif
        </div>
    </form>
@endif
