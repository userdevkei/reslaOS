<div class="card">
    <div class="card-header"><h2 class="card-title">Documents</h2><span class="muted small">Private: only people who can view products can open them.</span></div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[3,"desc"]]'>
            <thead><tr><th>Title</th><th>Type</th><th>File</th><th>Uploaded</th><th data-orderable="false" data-searchable="false" data-class="text-end">Actions</th></tr></thead>
            <tbody>
            @foreach ($attachments as $doc)
                <tr>
                    <td class="strong"><a href="{{ route('products.documents.show', [$product, $doc]) }}" target="_blank" rel="noopener">{{ $doc->title }}</a></td>
                    <td>{{ $types[$doc->type] ?? $doc->type }}</td>
                    <td class="muted small">{{ $doc->original_name }} · {{ number_format($doc->size / 1024) }} KB</td>
                    <td data-order="{{ $doc->created_at?->timestamp }}">{{ local_datetime($doc->created_at) }}<div class="muted small">{{ $doc->uploader?->name }}</div></td>
                    <td>
                        <div class="actions">
                            <a href="{{ route('products.documents.show', [$product, $doc, 'download' => 1]) }}" class="btn btn-secondary btn-sm" aria-label="Download"><x-icon name="download"/></a>
                            @if ($canEdit)
                                <form method="POST" action="{{ route('products.documents.destroy', [$product, $doc]) }}" data-confirm="Delete &quot;{{ $doc->title }}&quot;?" data-confirm-button="Delete">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-ghost-danger btn-sm" aria-label="Delete"><x-icon name="trash"/></button>
                                </form>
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
    @php $cfg = config('inventory.products'); @endphp
    <form method="POST" action="{{ route('products.documents.store', $product) }}" enctype="multipart/form-data" class="card" data-loading novalidate>
        @csrf
        <div class="card-header"><h2 class="card-title">Upload a document</h2><span class="muted small">{{ strtoupper(implode(', ', $cfg['attachment_mimes'])) }} · max {{ round($cfg['attachment_max_kb'] / 1024) }} MB</span></div>
        <div class="card-body">
            <div class="form-grid">
                @include('partials.forms.select', ['name' => 'type', 'label' => 'Type', 'required' => true, 'options' => $types, 'value' => 'datasheet'])
                @include('partials.forms.field', ['name' => 'title', 'label' => 'Title', 'maxlength' => 190, 'placeholder' => 'Blank = file name'])
                <div class="form-group span-2">
                    <label class="label" for="doc_file">File <span class="req">*</span></label>
                    <input id="doc_file" type="file" name="file" class="input @error('file') is-invalid @enderror" accept="{{ collect($cfg['attachment_mimes'])->map(fn ($m) => '.' . $m)->implode(',') }}">
                    @error('file')<span class="error">{{ $message }}</span>@enderror
                </div>
            </div>
        </div>
        <div class="card-footer-bar">
            <button type="submit" class="btn btn-primary" data-loading-text="Uploading…"><x-icon name="upload"/> Upload</button>
        </div>
    </form>
@endif
