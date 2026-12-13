@extends('layouts.app')
@section('title', $doc->number)

@use('App\Services\Stock\Qty')
@php
    $me        = auth()->user();
    $isMaker   = in_array($me->id, array_filter([$doc->created_by, $doc->submitted_by]), true);
    $workflow  = $cfg['workflow'];
    $type      = $doc->type;
    $editable  = $doc->isEditable() && $canCreate;
    $states    = config('inventory.stock_states');
    $reasons   = $type === 'issue' ? config('inventory.issue_reasons') : config('inventory.adjustment_reasons');

    // Rows for the editor: old input after a validation error, else the saved lines.
    $oldLines = old('lines');
    if (is_array($oldLines)) {
        $labels = \App\Models\Product::whereIn('id', array_filter(array_column($oldLines, 'product_id')))->get()->mapWithKeys(fn ($p) => [$p->id => $p->sku . ' — ' . $p->name]);
        $editLines = array_map(fn ($l) => $l + ['product_label' => $labels[$l['product_id'] ?? ''] ?? null], array_values($oldLines));
    } else {
        $editLines = $doc->lines->all();
    }
    $heads = ['Product'];
    if ($type === 'adjustment') { array_push($heads, 'Change', 'Status'); }
    array_push($heads, $type === 'transfer' ? 'From bin' : 'Bin', 'Batch / serials', 'Quantity');
    if (in_array($type, ['opening', 'receipt', 'adjustment'], true)) { $heads[] = 'Unit cost (KES)'; }
    if ($type === 'receipt') { $heads[] = 'Receive into'; }
    if ($type === 'transfer') { $heads[] = 'To bin'; }
    array_push($heads, 'Note', '');
@endphp

@section('content')
    <div class="page-header">
        <div>
            <a href="{{ route('stock.documents.index', $type) }}" class="back-link"><x-icon name="arrow-left"/> Back to {{ strtolower($cfg['plural']) }}</a>
            <h1><span class="mono">{{ $doc->number }}</span> {!! $doc->statusBadge() !!}</h1>
            <p>
                {{ $cfg['singular'] }} ·
                @if ($type === 'transfer') {{ $doc->warehouse->code }} → {{ $doc->toWarehouse->code }}
                @elseif ($type === 'receipt') {{ $doc->supplier?->name }} into {{ $doc->warehouse->code }}@if ($doc->purchaseOrder) · <a href="{{ route('purchase-orders.show', $doc->purchaseOrder) }}">{{ $doc->purchaseOrder->number }}</a>@else · no LPO @endif
                @else {{ $doc->warehouse->code }} — {{ $doc->warehouse->name }} @endif
                · {{ $doc->document_date->format('d M Y') }}
            </p>
        </div>
        <div class="header-actions">
            <a href="{{ route('stock.documents.print', $doc) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm"><x-icon name="file-text"/> PDF</a>

            @if ($canCreate && $doc->status === 'draft' && $workflow === 'post' && $doc->lines->isNotEmpty() && ! ($editable && $type !== 'count'))
                <form method="POST" action="{{ route('stock.documents.action', [$doc, 'post']) }}" class="inline-actions" data-confirm="Post {{ $doc->number }}? Stock changes immediately and the document can no longer be edited." data-confirm-button="Post" data-confirm-tone="primary">
                    @csrf
                    @if ($type === 'receipt' && $doc->purchase_order_id)
                        <label class="check small" title="Nothing more will be delivered on this LPO"><input type="checkbox" name="close_order" value="1"> Close LPO</label>
                    @endif
                    <button type="submit" class="btn btn-primary"><x-icon name="check"/> Post</button>
                </form>
            @endif
            @if ($canCreate && $doc->status === 'draft' && $workflow === 'approve' && $doc->lines->isNotEmpty() && ! ($editable && $type !== 'count') && ! $canApproveNow)
                <form method="POST" action="{{ route('stock.documents.action', [$doc, 'submit']) }}" data-confirm="Submit {{ $doc->number }} for approval?" data-confirm-button="Submit" data-confirm-tone="primary">
                    @csrf <button type="submit" class="btn btn-primary"><x-icon name="send"/> Submit for approval</button>
                </form>
            @endif
            @if ($canCreate && $doc->status === 'draft' && $workflow === 'transfer' && $doc->lines->isNotEmpty() && ! ($editable && $type !== 'count'))
                <form method="POST" action="{{ route('stock.documents.action', [$doc, 'dispatch']) }}" data-confirm="Dispatch {{ $doc->number }}? Stock leaves {{ $doc->warehouse->code }} and is in transit until {{ $doc->toWarehouse->code }} confirms receipt." data-confirm-button="Dispatch" data-confirm-tone="primary">
                    @csrf <button type="submit" class="btn btn-primary"><x-icon name="truck"/> Dispatch</button>
                </form>
            @endif
            @if ($canApproveNow && ($doc->status !== 'draft' || $doc->lines->isNotEmpty()))
                <form method="POST" action="{{ route('stock.documents.action', [$doc, 'approve']) }}"
                      data-confirm="Approve and post {{ $doc->number }}{{ $doc->value ? ' (KES ' . number_format((float) $doc->value, 2) . ')' : '' }}? Stock changes immediately.{{ $doc->status !== 'submitted' ? ' (Super admin: no second approval needed.)' : '' }}" data-confirm-button="Approve" data-confirm-tone="primary">
                    @csrf <button type="submit" class="btn btn-primary"><x-icon name="check"/> Approve &amp; post</button>
                </form>
                @if ($doc->status === 'submitted')
                    <details class="inline-pop">
                        <summary class="btn btn-secondary">Return</summary>
                        <form method="POST" action="{{ route('stock.documents.action', [$doc, 'reject']) }}" class="inline-pop-body">
                            @csrf
                            <input type="text" name="note" class="input" maxlength="200" required placeholder="What needs to change?" aria-label="Reason">
                            <button type="submit" class="btn btn-danger btn-sm">Return</button>
                        </form>
                    </details>
                @endif
            @elseif ($doc->status === 'submitted' && $canApprove && $isMaker)
                <span class="muted small">Awaiting another approver</span>
            @endif
            @if ($canCreate && in_array($doc->status, ['draft', 'submitted', 'counting'], true))
                <details class="inline-pop">
                    <summary class="btn btn-ghost-danger">Cancel</summary>
                    <form method="POST" action="{{ route('stock.documents.action', [$doc, 'cancel']) }}" class="inline-pop-body">
                        @csrf
                        <input type="text" name="reason" class="input" maxlength="255" required placeholder="Reason" aria-label="Reason">
                        <button type="submit" class="btn btn-danger btn-sm">Cancel document</button>
                    </form>
                </details>
            @endif
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>
    @endif

    <div class="product-layout">
        <div class="stack">
            {{-- ===== Count: choose scope ===== --}}
            @if ($type === 'count' && $doc->status === 'draft' && $canCreate)
                <form method="POST" action="{{ route('stock.documents.action', [$doc, 'start']) }}" class="card" data-loading>
                    @csrf
                    <div class="card-header"><h2 class="card-title">What to count</h2></div>
                    <div class="card-body">
                        <div class="form-grid">
                            @include('partials.forms.select', ['name' => 'category_id', 'label' => 'Category (and sub-categories)', 'options' => $categories, 'empty' => 'All categories', 'attrs' => 'data-search'])
                            @include('partials.forms.select', ['name' => 'bin_id', 'label' => 'Bin', 'options' => $bins, 'empty' => 'All bins'])
                            <div class="span-2">@include('partials.forms.switch', ['name' => 'include_zero', 'label' => 'Include slots with zero stock', 'checked' => false])</div>
                        </div>
                        <p class="muted small mb-0">Starting freezes the system quantity of every listed slot (available + reserved: what should be on the shelf). Quarantine, damaged and in-transit stock are not counted here.</p>
                    </div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary" data-loading-text="Preparing…"><x-icon name="layers"/> Start counting</button></div>
                </form>

            {{-- ===== Count sheet ===== --}}
            @elseif ($type === 'count' && $doc->status === 'counting' && $canCreate)
                <form method="POST" action="{{ route('stock.documents.lines', $doc) }}" class="stack" data-loading novalidate autocomplete="off">
                    @csrf @method('PUT')
                    <div class="card">
                        <div class="card-header"><h2 class="card-title">Count sheet</h2><span class="muted small">{{ $doc->blind ? 'Blind count: system quantities hidden.' : 'Leave a line blank if it was not counted.' }}</span></div>
                        <div class="dt-wrap">
                            <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false">
                                <thead><tr><th>Bin</th><th>Product</th><th>Batch / serial</th>@unless ($doc->blind)<th data-class="text-end">System</th>@endunless<th data-orderable="false">Counted</th>@unless ($doc->blind)<th data-class="text-end">Variance</th>@endunless</tr></thead>
                                <tbody>
                                @foreach ($doc->lines as $line)
                                    <tr>
                                        <td class="mono">{{ $line->bin?->code ?? '—' }}</td>
                                        <td><span class="sku-link">{{ $line->product->sku }}</span><div class="muted small">{{ $line->product->name }}</div></td>
                                        <td class="mono">{{ $line->lot ?? '' }}</td>
                                        @unless ($doc->blind)<td class="text-end">{{ Qty::show($line->system_quantity) }}</td>@endunless
                                        <td data-order="{{ $line->counted_quantity }}">
                                            <input type="number" step="any" min="0" name="counted[{{ $line->id }}]" value="{{ old('counted.' . $line->id, $line->counted_quantity !== null ? (float) $line->counted_quantity : '') }}"
                                                   class="input input-count @error('counted.' . $line->id) is-invalid @enderror" aria-label="Counted {{ $line->product->sku }}">
                                        </td>
                                        @unless ($doc->blind)
                                            @php $v = $line->variance(); @endphp
                                            <td class="text-end {{ $v === null ? 'muted' : ($v < 0 ? 'text-danger strong' : ($v > 0 ? 'text-success strong' : '')) }}">{{ $v === null ? '—' : ($v > 0 ? '+' : '') . Qty::show($v) }}</td>
                                        @endunless
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="card" data-repeater data-repeater-next="0">
                        <div class="card-header"><h2 class="card-title">Found items not on the sheet</h2><button type="button" class="btn btn-secondary btn-sm" data-repeater-add><x-icon name="plus"/> Add</button></div>
                        <div class="card-body">
                            <div class="repeater-list" data-repeater-list></div>
                            <p class="muted small mb-0" data-repeater-empty>Anything on the shelf that the sheet doesn't list.</p>
                            <template data-repeater-template>
                                <div class="repeater-row line-row line-found" data-repeater-row>
                                    <select name="found[__i__][product_id]" data-remote="{{ route('products.search') }}" data-placeholder="SKU, OEM no. or name…" aria-label="Product"><option value="">SKU, OEM no. or name…</option></select>
                                    @if ($bins->isNotEmpty())
                                        <select name="found[__i__][bin_id]" aria-label="Bin"><option value="">Bin…</option>@foreach ($bins as $id => $code)<option value="{{ $id }}">{{ $code }}</option>@endforeach</select>
                                    @else<span class="muted small">No bins</span>@endif
                                    <input type="text" name="found[__i__][lot]" class="input" placeholder="Batch / serial" aria-label="Batch or serial">
                                    <input type="number" step="any" min="0" name="found[__i__][counted_quantity]" class="input" placeholder="Counted" aria-label="Counted">
                                    <button type="button" class="btn btn-ghost-danger btn-sm" data-repeater-remove aria-label="Remove"><x-icon name="trash"/></button>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-secondary" data-loading-text="Saving…"><x-icon name="check"/> Save counts</button>
                        <button type="submit" name="then" value="submit" class="btn btn-primary"><x-icon name="send"/> {{ $canApproveNow ? 'Save and approve' : 'Save and submit for approval' }}</button>
                    </div>
                </form>

            {{-- ===== Line editor ===== --}}
            @elseif ($editable)
                @if (in_array($type, ['opening', 'adjustment'], true))
                    <form method="POST" action="{{ route('stock.documents.upload', $doc) }}" enctype="multipart/form-data" class="card" data-loading novalidate>
                        @csrf
                        <div class="card-header">
                            <h2 class="card-title"><x-icon name="upload"/> Load lines from Excel</h2>
                            @if ($type === 'opening' && $doc->warehouse->uses_bins && $bins->isNotEmpty())
                                <details class="inline-pop">
                                    <summary class="btn btn-secondary btn-sm"><x-icon name="download"/> Download template</summary>
                                    <div class="inline-pop-body stack-sm">
                                        <span class="small muted">Every row gets a bin drop-down with all {{ $bins->count() }} bins of {{ $doc->warehouse->code }}. Optionally fill every row with one bin to start from:</span>
                                        <select class="input input-sm" aria-label="Prefill bin" onchange="this.nextElementSibling.href = this.nextElementSibling.dataset.base + (this.value ? '?bin=' + encodeURIComponent(this.value) : '')">
                                            <option value="">No bin prefilled</option>
                                            @foreach ($bins as $id => $code)<option value="{{ $id }}">{{ $code }}</option>@endforeach
                                        </select>
                                        <a href="{{ route('stock.documents.template', $doc) }}" data-base="{{ route('stock.documents.template', $doc) }}" class="btn btn-primary btn-sm"><x-icon name="download"/> Download</a>
                                    </div>
                                </details>
                            @else
                                <a href="{{ route('stock.documents.template', $doc) }}" class="btn btn-secondary btn-sm"><x-icon name="download"/> Download template</a>
                            @endif
                        </div>
                        <div class="card-body stack-sm">
                            <p class="muted small mb-0">
                                @if ($type === 'opening')
                                    The template lists every active product. Fill <strong>quantity</strong> and <strong>unit_cost</strong> (and bin / lot where needed) for what is in {{ $doc->warehouse->code }}; leave the rest blank.
                                @else
                                    The template lists every active product with today's quantity in {{ $doc->warehouse->code }} per bin, lot and status. Type the correct quantity in <strong>new_qty</strong> (or the change in <strong>adjust_by</strong>); only differences are loaded.
                                @endif
                                Rows go into this draft — nothing moves until it is submitted, approved and posted.
                            </p>
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="label" for="sheet_file">Filled template <span class="req">*</span></label>
                                    <input id="sheet_file" type="file" name="file" class="input @error('file') is-invalid @enderror" accept=".xlsx,.xls,.csv">
                                </div>
                                @if ($doc->warehouse->uses_bins && $bins->isNotEmpty())
                                    @include('partials.forms.select', ['name' => 'default_bin_id', 'label' => 'Default bin', 'options' => $bins, 'empty' => 'None — every row has a bin_code',
                                        'hint' => $doc->warehouse->code . ' tracks bins. Used for rows with no bin_code.'])
                                @endif
                                @include('partials.forms.field', ['name' => 'default_lot', 'label' => 'Default batch', 'maxlength' => 60, 'value' => $type === 'opening' ? 'OPENING-' . $doc->document_date->format('Ymd') : null,
                                    'hint' => 'Used for batch-tracked products with no lot. Serial-tracked products still need their serial numbers.'])
                                @if ($type === 'adjustment')
                                    @include('partials.forms.select', ['name' => 'reason', 'label' => 'Reason', 'options' => $reasons, 'value' => $doc->reason, 'empty' => 'Choose…', 'required' => blank($doc->reason)])
                                @endif
                                <div class="form-group">
                                    <span class="label">&nbsp;</span>
                                    <label class="check small"><input type="checkbox" name="append" value="1" @checked($doc->lines->isNotEmpty())> Add to the lines already here (untick to replace them)</label>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm" data-loading-text="Loading…"><x-icon name="upload"/> Upload and load lines</button></div>
                    </form>
                @endif
                <form method="POST" action="{{ route('stock.documents.lines', $doc) }}" class="stack" data-loading novalidate autocomplete="off">
                    @csrf @method('PUT')
                    @if (in_array($type, ['adjustment', 'issue'], true))
                        <div class="card">
                            <div class="card-body">
                                <div class="form-grid">
                                    @include('partials.forms.select', ['name' => 'header_reason', 'label' => $type === 'issue' ? 'Issued for' : 'Reason', 'required' => true, 'value' => $doc->reason, 'empty' => 'Choose…', 'options' => $reasons, 'errorKey' => 'reason'])
                                    @include('partials.forms.field', ['name' => 'header_reference', 'label' => $type === 'issue' ? 'Job card / requisition no.' : 'Reference', 'value' => $doc->reference, 'maxlength' => 60])
                                </div>
                            </div>
                        </div>
                    @endif

                    <div class="card" data-repeater data-repeater-next="{{ count($editLines) }}">
                        <div class="card-header">
                            <h2 class="card-title">Lines</h2>
                            @unless ($type === 'receipt' && $doc->purchase_order_id)
                                <button type="button" class="btn btn-secondary btn-sm" data-repeater-add><x-icon name="plus"/> Add line</button>
                            @endunless
                        </div>
                        <div class="card-body">
                            <div class="repeater-head line-row line-{{ $type }}" data-repeater-head @if (! $editLines) hidden @endif>
                                @foreach ($heads as $h)<span>{{ $h }}</span>@endforeach
                            </div>
                            <div class="repeater-list" data-repeater-list>
                                @foreach ($editLines as $i => $l)
                                    @include('stock.documents.partials.line-row', ['i' => $i, 'l' => $l])
                                @endforeach
                            </div>
                            <p class="muted small mb-0" data-repeater-empty @if ($editLines) hidden @endif>No lines yet.</p>
                            <template data-repeater-template>@include('stock.documents.partials.line-row', ['i' => '__i__', 'l' => []])</template>
                            <ul class="line-hints">
                                <li>Quantities are in the product's base unit.</li>
                                <li>Batch items need the batch; serial items need one serial per unit, comma-separated.</li>
                                @if ($type === 'receipt' && $doc->purchase_order_id)
                                    <li>Enter what actually arrived. Less stays outstanding on the LPO; more needs a note on the line.</li>
                                    <li>Remove lines that did not arrive.</li>
                                @endif
                            </ul>
                        </div>
                        <div class="card-footer-bar doc-actions">
                            @if ($type === 'receipt' && $doc->purchase_order_id)
                                <label class="check small"><input type="checkbox" name="close_order" value="1"> Close {{ $doc->purchaseOrder->number }} after posting <span class="muted">— nothing more will be delivered</span></label>
                            @endif
                            <div class="doc-actions-buttons">
                                <button type="submit" class="btn btn-secondary btn-sm" data-loading-text="Saving…"><x-icon name="check"/> Save draft</button>
                                @php $then = ['post' => ['post', 'Save and post'], 'approve' => ['submit', $canApproveNow ? 'Save and approve' : 'Save and submit'], 'transfer' => ['dispatch', 'Save and dispatch']][$workflow] ?? null; @endphp
                                @if ($then)
                                    <button type="submit" name="then" value="{{ $then[0] }}" class="btn btn-primary btn-sm"><x-icon name="send"/> {{ $then[1] }}</button>
                                @endif
                            </div>
                        </div>
                    </div>
                </form>

            {{-- ===== Transfer: receive ===== --}}
            @elseif ($type === 'transfer' && $doc->status === 'dispatched' && $canReceive)
                <form method="POST" action="{{ route('stock.documents.action', [$doc, 'receive']) }}" class="card" data-loading novalidate
                      data-confirm="Confirm what arrived at {{ $doc->toWarehouse->code }}? Shortages stay in transit for investigation." data-confirm-button="Confirm receipt" data-confirm-tone="primary">
                    @csrf
                    <div class="card-header"><h2 class="card-title">Confirm receipt at {{ $doc->toWarehouse->code }}</h2><span class="muted small">Enter what actually arrived.</span></div>
                    <div class="dt-wrap">
                        <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false">
                            <thead><tr><th>Product</th><th>Batch / serial</th><th>To bin</th><th data-class="text-end">Dispatched</th><th data-orderable="false">Received</th></tr></thead>
                            <tbody>
                            @foreach ($doc->lines as $line)
                                <tr>
                                    <td><span class="sku-link">{{ $line->product->sku }}</span><div class="muted small">{{ $line->product->name }}</div></td>
                                    <td class="mono">{{ $line->lot }}</td>
                                    <td class="mono">{{ $line->toBin?->code ?? '—' }}</td>
                                    <td class="text-end">{{ Qty::show($line->quantity) }}</td>
                                    <td><input type="number" step="any" min="0" max="{{ (float) $line->quantity }}" name="received[{{ $line->id }}]" value="{{ (float) $line->quantity }}" class="input input-count" aria-label="Received {{ $line->product->sku }}"></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer-bar"><button type="submit" class="btn btn-primary"><x-icon name="check"/> Confirm receipt</button></div>
                </form>
            @endif

            {{-- ===== Read-only lines ===== --}}
            @if (! ($editable && $type !== 'count') && ! ($type === 'count' && in_array($doc->status, ['draft', 'counting'], true) && $canCreate))
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Lines</h2>
                        @if ($estimate !== null)<span class="muted small">Estimated value KES {{ number_format($estimate, 2) }}</span>@endif
                    </div>
                    <div class="dt-wrap">
                        <table class="table table-striped table-sm fs-sm" data-datatable data-paging="false">
                            <thead>
                                <tr>
                                    <th>Product</th><th>{{ $type === 'transfer' ? 'From bin' : 'Bin' }}</th><th>Batch / serial</th>
                                    @if ($type === 'adjustment')<th>Status</th>@endif
                                    @if ($type === 'count')<th data-class="text-end">System</th><th data-class="text-end">Counted</th><th data-class="text-end">Variance</th>
                                    @else<th data-class="text-end">Quantity</th>@endif
                                    @if ($type === 'transfer')<th>To bin</th><th data-class="text-end">Received</th>@endif
                                    @if (in_array($type, ['opening', 'receipt', 'adjustment'], true))<th data-class="text-end">Unit cost</th>@endif
                                    <th>Note</th>
                                </tr>
                            </thead>
                            <tbody>
                            @foreach ($doc->lines as $line)
                                <tr>
                                    <td><a href="{{ route('products.show', [$line->product_id, 'stock']) }}" class="sku-link">{{ $line->product->sku }}</a><div class="muted small">{{ $line->product->name }}</div></td>
                                    <td class="mono">{{ $line->bin?->code ?? '—' }}</td>
                                    <td class="mono">{{ $line->lot }}</td>
                                    @if ($type === 'adjustment')<td>{{ $line->from_state ? ($states[$line->from_state] ?? $line->from_state) . ' → ' : '' }}{{ $states[$line->state] ?? $line->state }}</td>@endif
                                    @if ($type === 'count')
                                        @php $v = $line->variance(); @endphp
                                        <td class="text-end">{{ Qty::show($line->system_quantity) }}</td>
                                        <td class="text-end">{{ $line->counted_quantity === null ? '—' : Qty::show($line->counted_quantity) }}</td>
                                        <td class="text-end {{ $v === null ? 'muted' : ($v < 0 ? 'text-danger strong' : ($v > 0 ? 'text-success strong' : '')) }}">{{ $v === null ? 'not counted' : ($v > 0 ? '+' : '') . Qty::show($v) }}</td>
                                    @else
                                        <td class="text-end {{ (float) $line->quantity < 0 ? 'text-danger' : '' }}">{{ (float) $line->quantity > 0 && $type === 'adjustment' && ! $line->from_state ? '+' : '' }}{{ Qty::show($line->quantity) }} <span class="muted small">{{ $line->product->baseUnit?->code }}</span></td>
                                    @endif
                                    @if ($type === 'transfer')
                                        <td class="mono">{{ $line->toBin?->code ?? '—' }}</td>
                                        <td class="text-end {{ $line->received_quantity !== null && (float) $line->received_quantity < (float) $line->quantity ? 'text-danger strong' : '' }}">{{ $line->received_quantity === null ? '—' : Qty::show($line->received_quantity) }}</td>
                                    @endif
                                    @if (in_array($type, ['opening', 'receipt', 'adjustment'], true))<td class="text-end">{{ $line->unit_cost !== null ? number_format((float) $line->unit_cost, 2) : '—' }}</td>@endif
                                    <td>{{ $line->notes }}@if ($type === 'receipt' && $line->state === 'quarantine') <span class="badge badge-warning">Quarantine</span>@endif</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if ($moves->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Stock ledger entries</h2><span class="muted small">Append-only and hash-chained</span></div>
                    <div class="dt-wrap">
                        <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"asc"]]'>
                            <thead><tr><th>Seq</th><th>Movement</th><th>Product</th><th>Where</th><th data-class="text-end">Qty</th><th data-class="text-end">Unit cost</th><th data-class="text-end">Value</th><th data-class="text-end">Balance after</th></tr></thead>
                            <tbody>
                            @foreach ($moves as $m)
                                <tr>
                                    <td class="mono muted" data-order="{{ $m->seq }}">{{ $m->seq }}</td>
                                    <td>{!! $m->typeBadge() !!}</td>
                                    <td><span class="sku-link">{{ $m->product?->sku }}</span></td>
                                    <td>{{ $m->warehouse?->code }}{{ $m->bin ? ' · ' . $m->bin->code : '' }}{{ $m->lot ? ' · ' . $m->lot : '' }} <span class="muted small">{{ $states[$m->state] ?? $m->state }}</span></td>
                                    <td class="text-end {{ (float) $m->quantity < 0 ? 'text-danger' : 'text-success' }}">{{ (float) $m->quantity > 0 ? '+' : '' }}{{ Qty::show($m->quantity) }}</td>
                                    <td class="text-end">{{ number_format((float) $m->unit_cost, 2) }}</td>
                                    <td class="text-end">{{ number_format((float) $m->value, 2) }}</td>
                                    <td class="text-end">{{ Qty::show($m->balance_after) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <aside class="stack">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Details</h2></div>
                <div class="card-body">
                    <dl class="kv">
                        <dt>Date</dt><dd>{{ $doc->document_date->format('d M Y') }}</dd>
                        @if ($doc->reason)<dt>{{ $type === 'issue' ? 'Issued for' : 'Reason' }}</dt><dd>{{ $reasons[$doc->reason] ?? $doc->reason }}</dd>@endif
                        @if ($doc->reference)<dt>Reference</dt><dd>{{ $doc->reference }}</dd>@endif
                        @if (in_array($doc->status, ['posted', 'submitted'], true) && $type !== 'transfer')<dt>Value</dt><dd>KES {{ number_format((float) $doc->value, 2) }}</dd>@endif
                        <dt>Prepared</dt><dd>{{ $doc->creator?->name }}<div class="muted small">{{ local_datetime($doc->created_at) }}</div></dd>
                        @if ($doc->submitted_at)<dt>Submitted</dt><dd>{{ $doc->submitter?->name }}<div class="muted small">{{ local_datetime($doc->submitted_at) }}</div></dd>@endif
                        @if ($doc->approved_at)<dt>Approved</dt><dd>{{ $doc->approver?->name }}<div class="muted small">{{ local_datetime($doc->approved_at) }}</div></dd>@endif
                        @if ($doc->posted_at)<dt>{{ $type === 'transfer' ? 'Dispatched' : 'Posted' }}</dt><dd>{{ $doc->poster?->name }}<div class="muted small">{{ local_datetime($doc->posted_at) }}</div></dd>@endif
                        @if ($doc->received_at)<dt>Received</dt><dd>{{ $doc->receiver?->name }}<div class="muted small">{{ local_datetime($doc->received_at) }}</div></dd>@endif
                        @if ($doc->cancelled_at)<dt>Cancelled</dt><dd>{{ $doc->cancel_reason }}<div class="muted small">{{ local_datetime($doc->cancelled_at) }}</div></dd>@endif
                    </dl>
                    @if ($doc->notes)<p class="small pre-line mb-0">{{ $doc->notes }}</p>@endif
                </div>
            </div>
            <div class="card">
                <div class="card-body small muted">
                    @switch($workflow)
                        @case('post') Draft → <strong>Post</strong>. Posting changes stock immediately. @break
                        @case('approve') Draft → Submit → <strong>Approve</strong> by someone else{{ $type === 'adjustment' ? ', within their value limit' : '' }}. Approval posts it. @break
                        @case('transfer') Draft → <strong>Dispatch</strong> (stock in transit) → destination <strong>confirms receipt</strong>. Shortages stay in transit. @break
                        @case('count') Draft → Start (snapshot) → Count → Submit → <strong>Approve</strong> by someone else. Variances post as gains/losses at average cost. @break
                    @endswitch
                </div>
            </div>
        </aside>
    </div>
@endsection
