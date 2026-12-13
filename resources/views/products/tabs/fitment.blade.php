@php $canVerify = auth()->user()->can('products.fitment_verify'); @endphp
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Vehicle fitment</h2>
        <span class="muted small">{{ $fitments->where('is_verified', true)->count() }} of {{ $fitments->count() }} verified · sales see each line as Confirmed, Probable or Unverified.</span>
    </div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[1,"asc"]]'>
            <thead>
                <tr><th>#</th><th>Vehicle</th><th>Years</th><th>Engine</th><th>Position</th><th>Evidence / notes</th><th>Status</th><th data-orderable="false" data-searchable="false" data-class="text-end">Actions</th></tr>
            </thead>
            <tbody>
            @foreach ($fitments as $f)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="strong">{{ $f->vehicleModel?->getAuditLabel() }}</td>
                    <td data-order="{{ $f->year_from ?? 0 }}">{{ $f->years() }}</td>
                    <td class="mono">{{ $f->engine_code ?? 'All' }}</td>
                    <td>{{ $f->position ?? '—' }}</td>
                    <td>@if ($f->evidence_source)<span class="small">{{ \App\Models\ProductFitment::SOURCES[$f->evidence_source][0] ?? $f->evidence_source }}</span><br>@endif{{ $f->evidence }}
                        @if ($f->evidence_file_id && $f->evidenceFile)<div class="small"><x-icon name="paperclip"/> {{ $f->evidenceFile->original_name ?? 'Evidence file' }} {!! $f->evidenceFile->integrityBadge() ?? '' !!}</div>@endif
                        @if ($f->notes)<div class="muted small">{{ $f->notes }}</div>@endif</td>
                    <td data-order="{{ ['confirmed' => 2, 'probable' => 1, 'unverified' => 0][$f->confidence()] }}">
                        {!! $f->confidenceBadge() !!}
                        <div class="muted small">Added by {{ $f->creator?->name ?? '—' }}</div>
                        @if ($f->is_verified)<div class="muted small">Verified by {{ $f->verifier?->name }} · {{ local_datetime($f->verified_at) }}</div>
                            @if ($f->verify_note)<div class="muted small">“{{ $f->verify_note }}”</div>@endif @endif
                    </td>
                    <td>
                        <div class="actions">
                            @if ($canVerify && ($f->is_verified || $f->created_by !== auth()->id() || auth()->user()->is_platform_admin || ! config('inventory.products.fitment_maker_checker', true)))
                                @if ($f->is_verified)
                                    <form method="POST" action="{{ route('products.fitment.verify', [$product, $f]) }}">
                                        @csrf @method('PUT')<button type="submit" class="btn btn-secondary btn-sm">Unverify</button>
                                    </form>
                                @else
                                    <details class="inline-pop"><summary class="btn btn-secondary btn-sm">Verify</summary>
                                        <form method="POST" action="{{ route('products.fitment.verify', [$product, $f]) }}" class="inline-pop-body stack-sm">
                                            @csrf @method('PUT')
                                            <input type="text" name="verify_note" class="input input-sm" maxlength="255" required placeholder="What did you check?" aria-label="What you checked">
                                            <button type="submit" class="btn btn-primary btn-sm">Confirm fitment</button>
                                        </form></details>
                                @endif
                            @endif
                            @if ($canEdit)
                                <form method="POST" action="{{ route('products.fitment.destroy', [$product, $f]) }}" data-confirm="Remove fitment {{ $f->getAuditLabel() }}?" data-confirm-button="Remove">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-ghost-danger btn-sm" aria-label="Remove"><x-icon name="trash"/></button>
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
    <form method="POST" action="{{ route('products.fitment.store', $product) }}" class="card" data-loading novalidate autocomplete="off" enctype="multipart/form-data">
        @csrf
        <div class="card-header"><h2 class="card-title">Add fitment</h2><span class="muted small">Pick several models to add the same years/engine to each.</span></div>
        <div class="card-body">
            <div class="form-grid">
                @include('partials.forms.select', ['name' => 'vehicle_model_ids', 'label' => 'Vehicle models', 'required' => true, 'multiple' => true, 'full' => true,
                    'options' => $models, 'placeholder' => 'Search models…', 'errorKey' => 'vehicle_model_ids'])
                @include('partials.forms.field', ['name' => 'year_from', 'label' => 'From year', 'type' => 'number', 'step' => '1', 'placeholder' => '2012'])
                @include('partials.forms.field', ['name' => 'year_to', 'label' => 'To year', 'type' => 'number', 'step' => '1', 'placeholder' => 'Blank = current'])
                @include('partials.forms.field', ['name' => 'engine_code', 'label' => 'Engine code', 'maxlength' => 40, 'placeholder' => '4HK1-TC (blank = all engines)'])
                @include('partials.forms.field', ['name' => 'position', 'label' => 'Position', 'maxlength' => 40, 'placeholder' => 'Front left'])
                @include('partials.forms.select', ['name' => 'evidence_source', 'label' => 'Evidence source', 'required' => true, 'empty' => 'Choose…',
                    'options' => collect(\App\Models\ProductFitment::SOURCES)->map(fn ($s) => $s[0])->all()])
                @include('partials.forms.field', ['name' => 'evidence', 'label' => 'Evidence reference', 'maxlength' => 190, 'placeholder' => 'Isuzu EPC fig. 1-120, bulletin no.'])
                @include('partials.forms.field', ['name' => 'evidence_file', 'label' => 'Evidence file', 'type' => 'file', 'hint' => 'EPC page, bulletin, photo of the old part — PDF or image, max 10 MB'])
                @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'maxlength' => 255])
            </div>
        </div>
        <div class="card-footer-bar">
            <button type="submit" class="btn btn-primary btn-sm" data-loading-text="Adding…"><x-icon name="plus"/> Add fitment</button>
        </div>
    </form>
@endif
