@php $sens = auth()->user()->can('hr.sensitive'); @endphp
<div class="card">
    <div class="card-header"><h2 class="card-title">Documents</h2><span class="small muted">Stored with a SHA-256 fingerprint. Confidential types are visible to HR (sensitive) only.</span></div>
    <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
        <thead><tr><th>Document</th><th>Type</th><th>Reference</th><th>Issued</th><th>Expiry</th><th data-orderable="false"></th></tr></thead>
        <tbody>@foreach ($documents as $d)
            <tr><td class="strong">{{ $d->title }} @if ($d->is_confidential)<span class="badge">Confidential</span>@endif</td><td>{{ config("hr.document_types.{$d->type}") }}</td>
                <td class="mono small">{{ $d->reference ?? '—' }}</td><td>{{ $d->issued_on?->format('d M Y') ?? '—' }}</td><td data-order="{{ $d->expires_on?->format('Ymd') }}">{!! $d->expiryBadge() !!}</td>
                <td class="text-end">
                    @if ($d->file && (! $d->is_confidential || $sens))<a href="{{ route('hr.documents.file', [$emp, $d]) }}" target="_blank" class="btn btn-ghost btn-sm"><x-icon name="eye"/> Open</a>@endif
                    @can('hr.manage')
                        <details class="inline-pop"><summary class="btn btn-ghost btn-sm">Remove</summary>
                            <form method="POST" action="{{ route('hr.documents.destroy', [$emp, $d]) }}" class="inline-pop-body">@csrf @method('DELETE')
                                <input type="text" name="reason" class="input" placeholder="Reason" required maxlength="255" aria-label="Reason"><button class="btn btn-danger btn-sm" type="submit">Remove</button></form></details>
                    @endcan
                </td></tr>
        @endforeach</tbody>
    </table></div>
</div>
@can('hr.manage')
    <form method="POST" action="{{ route('hr.documents.store', $emp) }}" enctype="multipart/form-data" class="card" data-loading novalidate>@csrf
        <div class="card-header"><h2 class="card-title"><x-icon name="upload"/> Add a document</h2></div>
        <div class="card-body"><div class="form-grid">
            @include('partials.forms.select', ['name' => 'type', 'label' => 'Type', 'options' => config('hr.document_types'), 'value' => 'contract', 'required' => true])
            @include('partials.forms.field', ['name' => 'title', 'label' => 'Title', 'maxlength' => 150, 'placeholder' => 'Defaults to the type'])
            @include('partials.forms.field', ['name' => 'reference', 'label' => 'Reference / number', 'maxlength' => 60])
            @include('partials.forms.field', ['name' => 'issued_on', 'label' => 'Issued', 'type' => 'date'])
            @include('partials.forms.field', ['name' => 'expires_on', 'label' => 'Expires', 'type' => 'date', 'hint' => 'HR is reminded ' . config('hr.document_reminder_days') . ' days before.'])
            @include('partials.forms.field', ['name' => 'file', 'label' => 'File', 'type' => 'file', 'required' => true, 'hint' => 'PDF, image or Word; up to 15 MB.'])
        </div></div>
        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Upload</button></div>
    </form>
@endcan
