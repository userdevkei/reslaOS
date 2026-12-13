@php
    $oldFeatures = old('features');
    $featureRows = is_array($oldFeatures)
        ? array_values($oldFeatures)
        : $features->map(fn ($f) => ['label' => $f->label, 'value' => $f->value_text, 'unit' => $f->unit, 'source' => $f->source])->all();
@endphp

@if ($canEdit && $available->isNotEmpty())
    <form method="GET" action="{{ route('products.show', [$product, 'specs']) }}" class="card add-attr-bar">
        @foreach ((array) request('add', []) as $keep)<input type="hidden" name="add[]" value="{{ $keep }}">@endforeach
        <div class="card-body add-attr-row">
            <div class="form-group">
                <label class="label" for="add_attr">Add a library attribute to this product</label>
                <select id="add_attr" name="add[]" data-search>
                    @foreach ($available as $a)
                        <option value="{{ $a->id }}">{{ $a->displayName() }} — {{ \App\Models\ProductAttribute::TYPES[$a->data_type] }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-secondary btn-sm"><x-icon name="plus"/> Add field</button>
        </div>
    </form>
@endif

<form method="POST" action="{{ route('products.specs.update', $product) }}" class="stack" data-loading novalidate autocomplete="off">
    @csrf @method('PUT')

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Specifications</h2>
            <span class="muted small">From the attribute library{{ $product->category ? ' · template for ' . $product->category->path : '' }}</span>
        </div>
        @if ($rows->isEmpty())
            <div class="empty">
                No library attributes for this category yet.
                @can('catalogue_setup.manage')<a href="{{ route('setup.index', 'product-attributes') }}">Set up spec attributes</a>@endcan
                — or add features unique to this product below.
            </div>
        @else
            <div class="dt-wrap">
                <table class="table table-striped table-sm fs-sm spec-table" data-datatable data-paging="false">
                    <thead>
                        <tr>
                            <th>Specification</th>
                            <th data-orderable="false">Value</th>
                            <th data-orderable="false">Source / evidence</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach ($rows as $a)
                        @php
                            $v     = $values->get($a->id);
                            $key   = "attributes.{$a->id}.value";
                            $name  = "attributes[{$a->id}][value]";
                            $saved = match ($a->data_type) {
                                'boolean'     => $v?->value_bool === null ? '' : ($v->value_bool ? '1' : '0'),
                                'date'        => $v?->value_date?->toDateString(),
                                'multiselect' => (array) ($v?->value_json ?? []),
                                default       => $v?->value_text,
                            };
                            $current = old($key, $saved);
                            $inTemplate = in_array($a->id, $templateIds, true);
                        @endphp
                        <tr>
                            <td data-order="{{ $a->sort_order }}">
                                <div class="strong">{{ $a->name }}@if ($a->is_required && $inTemplate) <span class="req" title="Required before activation">*</span>@endif</div>
                                <div class="muted small">
                                    {{ \App\Models\ProductAttribute::TYPES[$a->data_type] }}{{ $a->unit ? ' · ' . $a->unit : '' }}{{ $inTemplate ? '' : ' · added to this product' }}
                                </div>
                                @if ($a->hint)<div class="hint">{{ $a->hint }}</div>@endif
                            </td>
                            <td class="spec-value">
                                @switch($a->data_type)
                                    @case('number')
                                        <div class="input-unit">
                                            <input type="number" step="any" name="{{ $name }}" value="{{ $current }}" class="input @error($key) is-invalid @enderror" @disabled(! $canEdit) aria-label="{{ $a->name }}">
                                            @if ($a->unit)<span>{{ $a->unit }}</span>@endif
                                        </div>
                                        @break
                                    @case('boolean')
                                        <select name="{{ $name }}" @disabled(! $canEdit) aria-label="{{ $a->name }}">
                                            <option value="">Not specified</option>
                                            <option value="1" @selected((string) $current === '1')>Yes</option>
                                            <option value="0" @selected((string) $current === '0')>No</option>
                                        </select>
                                        @break
                                    @case('date')
                                        <input type="date" name="{{ $name }}" value="{{ $current }}" class="input @error($key) is-invalid @enderror" @disabled(! $canEdit) aria-label="{{ $a->name }}">
                                        @break
                                    @case('select')
                                        <select name="{{ $name }}" @disabled(! $canEdit) aria-label="{{ $a->name }}" class="@error($key) is-invalid @enderror">
                                            <option value="">Not specified</option>
                                            @foreach ((array) $a->options as $option)
                                                <option value="{{ $option }}" @selected((string) $current === (string) $option)>{{ $option }}</option>
                                            @endforeach
                                            @if (filled($current) && ! in_array($current, (array) $a->options, true))
                                                <option value="{{ $current }}" selected>{{ $current }} (no longer an option)</option>
                                            @endif
                                        </select>
                                        @break
                                    @case('multiselect')
                                        <select name="{{ $name }}[]" multiple @disabled(! $canEdit) aria-label="{{ $a->name }}" data-placeholder="Choose…">
                                            @foreach (array_unique(array_merge((array) $a->options, (array) $current)) as $option)
                                                <option value="{{ $option }}" @selected(in_array($option, (array) $current, true))>{{ $option }}</option>
                                            @endforeach
                                        </select>
                                        @break
                                    @default
                                        <div class="input-unit">
                                            <input type="text" name="{{ $name }}" value="{{ $current }}" maxlength="500" class="input @error($key) is-invalid @enderror" @disabled(! $canEdit) aria-label="{{ $a->name }}">
                                            @if ($a->unit)<span>{{ $a->unit }}</span>@endif
                                        </div>
                                @endswitch
                                @error($key)<span class="error">{{ $message }}</span>@enderror
                            </td>
                            <td>
                                <input type="text" name="attributes[{{ $a->id }}][source]" value="{{ old("attributes.{$a->id}.source", $v?->source) }}" maxlength="120"
                                       class="input" placeholder="EPC / datasheet / measured" @disabled(! $canEdit) aria-label="Source for {{ $a->name }}">
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer-bar muted small">Leave a value empty to remove it. Record where each value comes from — no unsupported specifications.</div>
        @endif
    </div>

    <div class="card" data-repeater data-repeater-next="{{ count($featureRows) }}">
        <div class="card-header">
            <h2 class="card-title">Features unique to this product</h2>
            @if ($canEdit)
                <button type="button" class="btn btn-secondary btn-sm" data-repeater-add><x-icon name="plus"/> Add feature</button>
            @endif
        </div>
        <div class="card-body">
            <div class="repeater-head" @if (! $featureRows) hidden @endif data-repeater-head>
                <span>Feature</span><span>Value</span><span>Unit</span><span>Source</span><span></span>
            </div>
            <div class="repeater-list" data-repeater-list>
                @foreach ($featureRows as $i => $f)
                    @include('products.partials.feature-row', ['i' => $i, 'f' => $f])
                @endforeach
            </div>
            <p class="muted small mb-0" data-repeater-empty @if ($featureRows) hidden @endif>
                Anything this product has that the library doesn't cover — e.g. "Includes O-ring: Yes", "Pin count: 4".
                If many products need the same feature, add it to the library instead so it can be filtered and imported.
            </p>
            <template data-repeater-template>
                @include('products.partials.feature-row', ['i' => '__i__', 'f' => []])
            </template>
        </div>
    </div>

    @if ($canEdit)
        <div class="form-actions">
            <button type="submit" class="btn btn-primary" data-loading-text="Saving…"><x-icon name="check"/> Save specifications</button>
        </div>
    @endif
</form>
