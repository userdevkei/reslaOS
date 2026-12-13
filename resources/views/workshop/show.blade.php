@extends('layouts.app')
@section('title', $job->number)
@section('content')
    @php
        $st = $states[$job->status] ?? ['label' => $job->status, 'tone' => ''];
        $proposed = $job->lines->where('status', 'proposed');
        $canLines = auth()->user()->can('workshop.lines') && in_array($job->status, ['booked', 'troubleshooting', 'estimating', 'authorised', 'in_progress', 'on_hold'], true);
        $variationMode = in_array($job->status, ['authorised', 'in_progress', 'on_hold'], true);
        $evUrl = fn ($f) => $f ? route('workshop.jobs.evidence', [$job, $f]) : null;
        $steps = [1 => 'Check in', 2 => 'Troubleshoot', 3 => 'Estimate', 4 => 'Authorise', 5 => 'Log job', 6 => 'Finish'];
        $at = match ($job->status) { 'booked' => 1, 'troubleshooting' => 2, 'estimating' => 3, 'awaiting_authorisation' => 4, 'authorised', 'in_progress', 'on_hold' => 5, 'quality_check', 'ready' => 6, 'released' => 7, default => 0 };
    @endphp
    <div class="page-header">
        <div><a href="{{ route('workshop.jobs.index') }}" class="back-link"><x-icon name="arrow-left"/> Workshop</a>
            <h1>{{ $job->vehicle->registration }} <span class="muted mono" style="font-size:.7em">{{ $job->number }}</span> <span class="badge badge-{{ $st['tone'] }}">{{ $st['label'] }}</span>@if ($job->priority === 'urgent') <span class="badge badge-danger">Urgent</span>@endif</h1>
            <p>{{ $job->customer->name }} · {{ \App\Models\ServiceJob::TYPES[$job->job_type] ?? $job->job_type }} · {{ $job->branch?->name }}
                @if ($job->promised_at) · promised <span class="{{ $job->promised_at->isPast() && ! in_array($job->status, ['ready', 'released', 'cancelled'], true) ? 'text-danger strong' : '' }}">{{ $job->promised_at->format('D d M H:i') }}</span>@endif</p></div>
        <div class="header-actions">
            <a href="{{ route('workshop.jobs.pdf', [$job, 'mode' => 'estimate']) }}" target="_blank" class="btn btn-secondary btn-sm"><x-icon name="file-text"/> Estimate</a>
            <a href="{{ route('workshop.jobs.pdf', $job) }}" target="_blank" class="btn btn-secondary btn-sm"><x-icon name="file-text"/> Job card</a>
            @php($livePass = $job->gatePasses->firstWhere('status', 'issued'))
            @if ($livePass)<a href="{{ route('gate.passes.pdf', $livePass) }}" target="_blank" class="btn btn-primary btn-sm"><x-icon name="shield"/> Gate pass {{ $livePass->number }}</a>@endif
        </div>
    </div>

    @if ($at)<ol class="stepper mb-1">@foreach ($steps as $n => $label)<li class="{{ $n < $at ? 'done' : ($n === $at ? 'current' : '') }}"><span>{{ $n < $at ? '✓' : $n }}</span>{{ $label }}</li>@endforeach</ol>@endif

    <div class="grid grid-2">
        <div class="stack">
            @if ($job->status === 'booked')
                @can('workshop.manage')
                <details class="card" @if ($showCheckin) open @endif><summary class="card-header" style="cursor:pointer"><h2 class="card-title">Step 1 — Check in the vehicle</h2><span class="btn btn-primary btn-sm">Open</span></summary>
                    <form method="POST" action="{{ route('workshop.jobs.check-in', $job) }}" enctype="multipart/form-data" class="card-body stack" novalidate>@csrf
                        <div class="form-grid">
                            @include('partials.forms.field', ['name' => 'odometer', 'label' => 'Odometer (km)', 'type' => 'number', 'required' => true, 'hint' => $job->vehicle->odometer_km ? 'Last recorded ' . number_format($job->vehicle->odometer_km) . ' km' : null])
                            @include('partials.forms.select', ['name' => 'fuel_level', 'label' => 'Fuel', 'options' => \App\Models\GateMovement::FUEL, 'empty' => '—'])
                            @include('partials.forms.field', ['name' => 'driver_name', 'label' => 'Brought in by', 'value' => $job->contact_name, 'maxlength' => 120])
                            @include('partials.forms.field', ['name' => 'driver_phone', 'label' => 'Phone', 'value' => $job->contact_phone, 'maxlength' => 30])
                            @include('partials.forms.field', ['name' => 'driver_id_no', 'label' => 'ID no.', 'maxlength' => 30])
                            @include('partials.forms.select', ['name' => 'technician_id', 'label' => 'Technician to troubleshoot', 'options' => $technicians, 'value' => $job->technician_id, 'empty' => 'Assign later'])
                        </div>
                        <div><h3 class="small strong mb-1">Arrival check</h3>@include('workshop.partials.checklist', ['stage' => 'arrival'])</div>
                        @include('partials.forms.field', ['name' => 'condition_notes', 'label' => 'Existing damage / remarks', 'type' => 'textarea', 'maxlength' => 2000])
                        <div class="form-group"><label class="label">Photos (all four sides, dashboard, damage)</label><input type="file" name="photos[]" class="input" accept="image/*" capture="environment" multiple>
                            @error('photos.*')<span class="error">{{ $message }}</span>@enderror</div>
                        @include('workshop.partials.signature', ['name' => 'signature', 'label' => 'Customer / driver signs for the condition recorded'])
                        <div><button class="btn btn-primary btn-sm">Check in</button></div>
                    </form></details>
                @endcan
            @endif

            <div class="card"><div class="card-header"><h2 class="card-title">Request and troubleshooting</h2></div><div class="card-body stack-sm small">
                <div><span class="muted">Customer request:</span> {!! nl2br(e($job->complaint)) !!}</div>
                @if ($job->diagnosis)<div><span class="muted">Findings:</span> {!! nl2br(e($job->diagnosis)) !!}</div>@endif
                @if ($job->recommendations)<div><span class="muted">Recommended / declined:</span> {!! nl2br(e($job->recommendations)) !!}</div>@endif
                @if ($job->status === 'troubleshooting')
                    @can('workshop.technician')
                    <form method="POST" action="{{ route('workshop.jobs.inspect', $job) }}" class="stack-sm" novalidate>@csrf<input type="hidden" name="stage" value="diagnosis">
                        <div class="form-group" style="width:100%"><label class="label">Step 2 — Troubleshooting findings (fault found, cause, what is needed)</label><textarea name="notes" class="input" rows="4" maxlength="3000" required></textarea></div>
                        <div><button class="btn btn-primary btn-sm">Save findings</button> <span class="hint">Add labour and parts below as you find them; then click “Troubleshooting done” in the workflow panel.</span></div></form>
                    @endcan
                @elseif (in_array($job->status, ['estimating', 'awaiting_authorisation', 'authorised', 'in_progress', 'on_hold'], true))
                    @can('workshop.technician')
                    <details class="inline-pop inline-pop-wide"><summary class="btn btn-secondary btn-sm">Add findings</summary>
                        <form method="POST" action="{{ route('workshop.jobs.inspect', $job) }}" class="inline-pop-body" novalidate>@csrf<input type="hidden" name="stage" value="diagnosis">
                            <div class="form-group" style="width:100%"><label class="label">What you found</label><textarea name="notes" class="input" rows="4" maxlength="3000" required></textarea></div>
                            <button class="btn btn-primary btn-sm mt-1">Save</button></form></details>
                    @endcan
                @endif
            </div></div>

            {{-- Lines --}}
            <div class="card"><div class="card-header"><h2 class="card-title">{{ in_array($job->status, ['booked', 'troubleshooting', 'estimating', 'awaiting_authorisation'], true) ? 'Step 3 — Estimate' : 'Work and parts' }}</h2>
                @if ($canLines)
                    <details class="inline-pop inline-pop-wide"><summary class="btn btn-primary btn-sm"><x-icon name="plus"/> {{ $variationMode ? 'Variation' : 'Line' }}</summary>
                        <form method="POST" action="{{ route('workshop.jobs.lines.store', $job) }}" class="inline-pop-body" novalidate>@csrf
                            <div class="form-grid">
                                <div class="form-group"><label class="label">Type</label><select name="type" class="input input-sm" required>@foreach (\App\Models\ServiceJobLine::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                                <div class="form-group span-2"><label class="label">Part (parts only)</label><select name="product_id" data-remote="{{ route('products.search') }}" data-placeholder="SKU, part number, name…"><option value="">SKU, part number, name…</option></select></div>
                                <div class="form-group span-2"><label class="label">Description (labour / sublet / note on a part)</label><input type="text" name="description" class="input" maxlength="200" placeholder="Replace front brake pads, skim discs"></div>
                                <div class="form-group"><label class="label">Qty / hours</label><input type="number" name="quantity" class="input" step="any" min="0" value="1" required></div>
                                <div class="form-group"><label class="label">Unit price excl. VAT</label><input type="number" name="unit_price" class="input" step="any" min="0" placeholder="Labour {{ number_format(config('workshop.labour.rate')) }}/h · parts from price list"></div>
                                <div class="form-group"><label class="label">Discount %</label><input type="number" name="discount_percent" class="input" step="any" min="0" max="100" value="0"></div>
                                <div class="form-group"><label class="label">Technician</label><select name="technician_id" class="input input-sm"><option value="">—</option>@foreach ($technicians as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
                            </div>
                            @if ($variationMode)<p class="hint">Added as a variation: the customer must approve it before the job can go to quality check.</p>@endif
                            <button class="btn btn-primary btn-sm mt-1">Add</button></form></details>
                @endif
            </div>
                <div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
                    <thead><tr><th>#</th><th>Type</th><th>Description</th><th class="text-end">Qty</th><th class="text-end">Price</th><th class="text-end">Disc %</th><th class="text-end">Total excl.</th><th>Status</th><th class="text-end">Issued</th><th></th></tr></thead>
                    <tbody>@forelse ($job->lines as $l)
                        <tr class="{{ $l->status === 'declined' ? 'muted' : '' }}"><td>{{ $l->line_no }}</td><td>{{ \App\Models\ServiceJobLine::TYPES[$l->type] ?? $l->type }}</td>
                            <td class="wrap">{{ $l->description }}@if ($l->technician)<div class="muted small">{{ $l->technician->name }}</div>@endif</td>
                            <td class="text-end">{{ rtrim(rtrim(number_format((float) $l->quantity, 2), '0'), '.') }} {{ $l->unit }}</td><td class="text-end">{{ number_format((float) $l->unit_price, 2) }}</td>
                            <td class="text-end">{{ (float) $l->discount_percent ? rtrim(rtrim(number_format((float) $l->discount_percent, 2), '0'), '.') : '' }}</td><td class="text-end">{{ number_format((float) $l->line_total, 2) }}</td>
                            <td>@if ($l->status === 'authorised')<span class="badge badge-success">Authorised</span>@elseif ($l->status === 'declined')<span class="badge">Declined</span>@else<span class="badge badge-warning">{{ $l->is_variation ? 'Variation — ask customer' : 'Proposed' }}</span>@endif</td>
                            <td class="text-end">@if ($l->type === 'part'){{ rtrim(rtrim(number_format((float) $l->quantity_issued, 2), '0'), '.') ?: '0' }}@endif</td>
                            <td class="text-end">@can('workshop.lines')@if ($l->status !== 'declined' && ! in_array($job->status, ['quality_check', 'ready', 'released', 'cancelled'], true))
                                <details class="inline-pop"><summary class="btn btn-ghost btn-sm">Edit</summary>
                                    <form method="POST" action="{{ route('workshop.jobs.lines.update', [$job, $l]) }}" class="inline-pop-body" novalidate>@csrf @method('PUT')
                                        <div class="form-grid">
                                            <div class="form-group"><label class="label">Qty</label><input type="number" name="quantity" class="input" step="any" min="0" value="{{ (float) $l->quantity }}"></div>
                                            @if ($l->status === 'proposed')
                                                <div class="form-group"><label class="label">Price</label><input type="number" name="unit_price" class="input" step="any" min="0" value="{{ (float) $l->unit_price }}"></div>
                                                <div class="form-group"><label class="label">Disc %</label><input type="number" name="discount_percent" class="input" step="any" min="0" max="100" value="{{ (float) $l->discount_percent }}"></div>
                                            @endif
                                            <div class="form-group"><label class="label">Technician</label><select name="technician_id" class="input input-sm"><option value="">—</option>@foreach ($technicians as $id => $n)<option value="{{ $id }}" @selected($l->technician_id === $id)>{{ $n }}</option>@endforeach</select></div>
                                        </div>
                                        @if ($l->status === 'authorised' && $l->type === 'part')<p class="hint">Authorised parts can only be reduced (to what was used).</p>@endif
                                        <button class="btn btn-primary btn-sm mt-1">Save</button></form></details>
                                @if ($l->status === 'proposed')<form method="POST" action="{{ route('workshop.jobs.lines.destroy', [$job, $l]) }}" class="d-inline" data-confirm="Remove line {{ $l->line_no }}?" data-confirm-button="Remove">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Remove</button></form>@endif
                            @endif @endcan</td></tr>
                    @empty<tr><td colspan="10" class="muted">No lines yet. Add labour and parts to build the estimate.</td></tr>@endforelse</tbody>
                    @if ($job->lines->isNotEmpty())<tfoot class="small">
                        <tr><td colspan="6" class="text-end muted">Labour {{ number_format((float) $job->labour_total, 2) }} · Parts {{ number_format((float) $job->parts_total, 2) }} · Other {{ number_format((float) $job->other_total, 2) }} · VAT {{ number_format((float) $job->tax_total, 2) }}</td>
                            <td class="text-end strong">{{ number_format((float) $job->total, 2) }}</td><td colspan="3" class="muted">incl. VAT, excl. declined</td></tr></tfoot>@endif
                </table></div></div>

            {{-- Customer authorisation --}}
            @if ($proposed->isNotEmpty() && ($job->status === 'awaiting_authorisation' || $variationMode))
                @can('workshop.manage')
                <div class="card"><div class="card-header"><h2 class="card-title">{{ $job->status === 'awaiting_authorisation' ? 'Record the customer’s answer' : 'Variation approval' }}</h2></div>
                    <form method="POST" action="{{ route('workshop.jobs.authorise', $job) }}" enctype="multipart/form-data" class="card-body stack" novalidate>@csrf
                        <div class="stack-sm small">@foreach ($proposed as $l)
                            <label class="check"><input type="checkbox" name="lines[]" value="{{ $l->id }}" checked> {{ $l->line_no }}. {{ $l->description }} — KES {{ number_format($l->totalWithTax(), 2) }}</label>
                        @endforeach
                            <span class="hint">{{ $job->status === 'awaiting_authorisation' ? 'Unticked lines are declined and noted as recommendations for the next visit.' : 'Unticked variations stay waiting; remove them if the customer said no.' }}</span></div>
                        <div class="form-grid">
                            @include('partials.forms.select', ['name' => 'method', 'label' => 'How the customer authorised', 'options' => \App\Models\ServiceJobAuthorisation::METHODS, 'value' => 'phone', 'required' => true])
                            @include('partials.forms.field', ['name' => 'authorised_by_name', 'label' => 'Authorised by (name)', 'value' => $job->contact_name ?? $job->customer->name, 'required' => true, 'maxlength' => 120])
                            @include('partials.forms.field', ['name' => 'reference', 'label' => 'Reference (call time, email subject, LPO no.)', 'maxlength' => 120])
                            @include('partials.forms.field', ['name' => 'note', 'label' => 'Note', 'maxlength' => 500])
                            <div class="form-group span-2"><label class="label">Evidence (email, screenshot, LPO)</label><input type="file" name="evidence" class="input" accept="image/*,.pdf,.eml,.msg"></div>
                        </div>
                        <details><summary class="small">Customer is here — sign on screen</summary>@include('workshop.partials.signature', ['name' => 'signature', 'label' => 'Customer signature'])</details>
                        <div><button class="btn btn-primary btn-sm">Record authorisation</button></div>
                    </form></div>
                @endcan
            @endif

            {{-- Stores --}}
            @php($partLines = $job->lines->where('type', 'part')->where('status', 'authorised'))
            @if ($partLines->isNotEmpty() && in_array($job->status, ['authorised', 'in_progress', 'on_hold', 'quality_check'], true))
                @can('workshop.parts')
                @php($allIssued = $partLines->every(fn ($l) => (float) $l->quantity_issued + 0.00005 >= (float) $l->quantity))
                <div class="card"><div class="card-header"><h2 class="card-title">Stores — issue parts</h2>
                    @unless ($allIssued)<form method="POST" action="{{ route('workshop.jobs.reserve', $job) }}">@csrf<button class="btn btn-ghost btn-sm"><x-icon name="refresh"/> Re-check stock</button></form>@endunless</div>
                    <form method="POST" action="{{ route('workshop.jobs.issue', $job) }}" novalidate>@csrf
                        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm"><thead><tr><th>#</th><th>Part</th><th class="text-end">Authorised</th><th class="text-end">Issued</th><th class="text-end">Held</th><th>Issue now</th></tr></thead>
                            <tbody>@foreach ($partLines as $l) @php($left = (float) $l->quantity - (float) $l->quantity_issued) @php($held = $l->reservedQty())
                                <tr><td>{{ $l->line_no }}</td><td class="wrap">{{ $l->description }}</td><td class="text-end">{{ (float) $l->quantity }}</td><td class="text-end">{{ (float) $l->quantity_issued }}</td>
                                    <td class="text-end {{ $held + 0.0001 < $left ? 'text-danger strong' : '' }}">{{ $held }}</td>
                                    <td>@if ($left > 0)<input type="number" name="issue[{{ $l->id }}]" class="input input-sm" step="any" min="0" max="{{ $left }}" value="{{ min($left, $held) ?: '' }}" style="max-width:7rem">@else<span class="badge badge-success">Done</span>@endif</td></tr>@endforeach</tbody></table></div>
                        <div class="card-body">@if ($allIssued)<span class="badge badge-success">All authorised parts issued</span>@else<button class="btn btn-primary btn-sm">Issue to job</button> <span class="hint">Red = not enough in stock; stores has a task.</span>@endif</div></form></div>
                @endcan
            @endif

            {{-- Step 5: work log --}}
            @if (in_array($job->status, ['in_progress', 'on_hold', 'quality_check', 'ready', 'released'], true))
                <div class="card"><div class="card-header"><h2 class="card-title">Step 5 — Work log</h2>
                    @php($loggedMin = $job->timeLogs->sum(fn ($l) => $l->liveMinutes()))<span class="muted small">{{ round($loggedMin / 60, 1) }} h logged</span></div>
                    @if (in_array($job->status, ['in_progress', 'on_hold'], true))
                        @can('workshop.technician')
                        <form method="POST" action="{{ route('workshop.jobs.work', $job) }}" class="card-body form-grid" novalidate>@csrf
                            <div class="form-group"><label class="label">Hours</label><input type="number" name="hours" class="input" step="0.1" min="0.1" max="24" required></div>
                            <div class="form-group"><label class="label">Against line</label><select name="line_id" class="input input-sm"><option value="">Whole job</option>@foreach ($job->lines->where('type', 'labour')->where('status', 'authorised') as $l)<option value="{{ $l->id }}">{{ $l->line_no }}. {{ \Illuminate\Support\Str::limit($l->description, 40) }}</option>@endforeach</select></div>
                            <div class="form-group span-2"><label class="label">What was done</label><input type="text" name="notes" class="input" maxlength="255" required placeholder="Replaced front pads, skimmed discs, road tested"></div>
                            <div class="span-2"><button class="btn btn-primary btn-sm">Log work</button> <span class="hint">Or clock on/off on the right. Finishing the job needs at least one entry.</span></div>
                        </form>
                        @endcan
                    @endif
                    <div class="card-body small stack-sm">@forelse ($job->timeLogs as $t)
                        <div><span class="strong">{{ $t->technician?->name }}</span> · {{ $t->started_at->format('d M H:i') }} · {{ round($t->liveMinutes() / 60, 2) }} h{{ $t->line ? ' · line ' . $t->line->line_no : '' }}{{ $t->ended_at ? '' : ' · clocked on' }}{{ $t->notes ? ' — ' . $t->notes : '' }}</div>
                    @empty<div class="muted">Nothing logged yet.</div>@endforelse</div></div>
            @endif

            {{-- QC --}}
            @if ($job->status === 'quality_check')
                @can('workshop.qc')
                <div class="card"><div class="card-header"><h2 class="card-title">Quality check</h2></div>
                    @if (config('workshop.qc_by_other') && $job->technician_id === auth()->id() && ! auth()->user()->is_platform_admin)
                        <div class="card-body muted">You led this job — another person must do its quality check.</div>
                    @else
                    <form method="POST" action="{{ route('workshop.jobs.inspect', $job) }}" class="card-body stack" novalidate>@csrf<input type="hidden" name="stage" value="qc">
                        @include('workshop.partials.checklist', ['stage' => 'qc'])
                        <div class="form-grid">
                            @include('partials.forms.select', ['name' => 'outcome', 'label' => 'Result', 'options' => ['pass' => 'Pass — ready for the customer', 'fail' => 'Fail — back to the technician'], 'value' => 'pass', 'required' => true])
                            @include('partials.forms.field', ['name' => 'odometer', 'label' => 'Odometer after road test', 'type' => 'number'])
                            @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes (required on fail)', 'type' => 'textarea', 'maxlength' => 3000, 'full' => true])
                        </div>
                        <div><button class="btn btn-primary btn-sm">Record quality check</button> <span class="hint">Any “Fail” item fails the check. Passing invoices the authorised work.</span></div>
                    </form>
                    @endif</div>
                @endcan
            @endif

            {{-- Release --}}
            @if ($job->status === 'ready')
                @can('workshop.release')
                <div class="card"><div class="card-header"><h2 class="card-title">Release to the customer</h2></div>
                    @if ($releaseBlocker)<div class="card-body"><div class="alert alert-error">{{ $releaseBlocker }}</div>
                        @if ($job->invoice)@can('payments.receive')<a href="{{ route('payments.create', ['customer' => $job->customer_id]) }}" class="btn btn-primary btn-sm">Receive payment</a>@endcan @endif</div>
                    @else
                    <form method="POST" action="{{ route('workshop.jobs.release', $job) }}" class="card-body stack" novalidate>@csrf
                        <div class="form-grid">
                            @include('partials.forms.field', ['name' => 'odometer_out', 'label' => 'Odometer out (km)', 'type' => 'number', 'value' => $job->odometer_in, 'required' => true])
                            @include('partials.forms.field', ['name' => 'collected_by', 'label' => 'Collected by', 'value' => $job->contact_name ?? $job->customer->name, 'required' => true, 'maxlength' => 120])
                            @include('partials.forms.field', ['name' => 'next_service_date', 'label' => 'Next service date', 'type' => 'date', 'value' => today()->addMonths(config('workshop.next_service.months'))->toDateString()])
                            @include('partials.forms.field', ['name' => 'next_service_km', 'label' => 'Next service at (km)', 'type' => 'number', 'value' => (int) $job->odometer_in + (int) config('workshop.next_service.km')])
                        </div>
                        @include('workshop.partials.signature', ['name' => 'signature', 'label' => 'Collected by — signs for the vehicle, work and parts returned'])
                        <div><button class="btn btn-primary btn-sm">Release vehicle</button> <span class="hint">Issues the gate pass the gate officer checks on exit.</span></div>
                    </form>@endif</div>
                @endcan
            @endif

            @if ($job->inspections->isNotEmpty())
                <div class="card"><div class="card-header"><h2 class="card-title">Inspections</h2></div><div class="card-body stack-sm small">
                    @foreach ($job->inspections as $i)
                        <div><span class="strong">{{ \App\Models\ServiceJobInspection::STAGES[$i->stage] ?? $i->stage }}</span>
                            @if ($i->passed === true)<span class="badge badge-success">Passed</span>@elseif ($i->passed === false)<span class="badge badge-danger">Failed</span>@endif
                            <span class="muted">· {{ $i->inspector?->name }} · {{ local_datetime($i->created_at) }}{{ $i->odometer ? ' · ' . number_format($i->odometer) . ' km' : '' }}</span>
                            @foreach ($i->failures() as $f)<div class="{{ $f['result'] === 'fail' ? 'text-danger' : '' }}">• {{ $f['label'] }}: {{ $f['result'] }}{{ $f['note'] ? ' — ' . $f['note'] : '' }}</div>@endforeach
                            @if ($i->notes)<div>{{ $i->notes }}</div>@endif</div>
                    @endforeach</div></div>
            @endif

            @if ($movements->isNotEmpty())
                <div class="card"><div class="card-header"><h2 class="card-title">Gate and custody</h2></div><div class="card-body stack-sm small">
                    @foreach ($movements as $m)
                        <div><span class="badge badge-{{ $m->direction === 'in' ? 'info' : 'success' }}">{{ strtoupper($m->direction) }}</span> {{ local_datetime($m->occurred_at) }} · {{ $m->custody_from }} → {{ $m->custody_to }}
                            {{ $m->odometer ? '· ' . number_format($m->odometer) . ' km' : '' }} {{ $m->fuel_level ? '· fuel ' . $m->fuel_level : '' }} · recorded by {{ $m->recorder?->name }}
                            @if ($m->condition === 'damage')<div class="text-danger">Condition: {{ $m->condition_notes ?: 'damage noted' }}</div>@endif
                            @if ($m->photos->isNotEmpty() || $m->signature)<div class="photo-strip mt-1">
                                @foreach ($m->photos as $p)<a href="{{ route('gate.evidence', [$m, $p]) }}" target="_blank"><img src="{{ route('gate.evidence', [$m, $p]) }}" alt="Photo" loading="lazy"></a>@endforeach
                                @if ($m->signature)<a href="{{ route('gate.evidence', [$m, $m->signature]) }}" target="_blank" title="Signature"><img src="{{ route('gate.evidence', [$m, $m->signature]) }}" alt="Signature" style="object-fit:contain;background:#fff"></a>@endif
                            </div>@endif</div>
                    @endforeach</div></div>
            @endif
        </div>

        <div class="stack">
            @if ($next[0])
                <div class="card"><div class="card-header"><h2 class="card-title">Next step</h2></div><div class="card-body small stack-sm">
                    <div class="strong">{{ $next[0] }}</div>
                    @if ($next[1])<div class="alert alert-error">Blocked: {{ $next[1] }}</div>@endif
                </div></div>
            @endif
            @include('workflow.panel', ['subject' => $job, 'workflow' => 'service_job'])

            @if ($job->status === 'in_progress')
                @can('workshop.technician')
                <div class="card"><div class="card-header"><h2 class="card-title">My time</h2></div><div class="card-body">
                    <form method="POST" action="{{ route('workshop.jobs.clock', $job) }}" class="stack-sm">@csrf
                        @if ($myClock)
                            <input type="hidden" name="action" value="off"><div class="small">Clocked on since {{ $myClock->started_at->format('H:i') }} ({{ $myClock->liveMinutes() }} min)</div>
                            <input type="text" name="notes" class="input" maxlength="255" placeholder="What was done (optional)"><button class="btn btn-secondary btn-sm">Clock off</button>
                        @else
                            <input type="hidden" name="action" value="on">
                            <select name="line_id" class="input input-sm"><option value="">Whole job</option>@foreach ($job->lines->where('type', 'labour')->where('status', 'authorised') as $l)<option value="{{ $l->id }}">{{ $l->line_no }}. {{ \Illuminate\Support\Str::limit($l->description, 40) }}</option>@endforeach</select>
                            <button class="btn btn-primary btn-sm">Clock on</button>
                        @endif
                    </form></div></div>
                @endcan
            @endif

            <div class="card"><div class="card-header"><h2 class="card-title">Assignment</h2></div><div class="card-body small stack-sm">
                <div>Bay: <span class="strong">{{ $job->bay?->name ?? '—' }}</span> · Lead technician: <span class="strong">{{ $job->technician?->name ?? '—' }}</span></div>
                <div>Advisor: {{ $job->advisor?->name ?? '—' }} · Parts from {{ $job->warehouse?->name }}</div>
                @if (! in_array($job->status, ['released', 'cancelled'], true))
                    @can('workshop.manage')
                    <details class="inline-pop inline-pop-wide"><summary class="btn btn-secondary btn-sm">Assign</summary>
                        <form method="POST" action="{{ route('workshop.jobs.assign', $job) }}" class="inline-pop-body" novalidate>@csrf
                            <div class="form-grid">
                                <div class="form-group"><label class="label">Bay</label><select name="bay_id" class="input input-sm"><option value="">—</option>@foreach ($bays as $b) @php($busy = $b->currentJob && $b->currentJob->id !== $job->id)<option value="{{ $b->id }}" @selected($job->bay_id === $b->id) @disabled($busy)>{{ $b->code }} — {{ $b->name }}{{ $busy ? ' (occupied: ' . $b->currentJob->number . ')' : '' }}</option>@endforeach</select>
                                    @if ($bays->isEmpty())<span class="hint text-danger">No bays at {{ $job->branch?->name }}.@can('workshop.settings') <a href="{{ route('workshop.bays') }}">Add one</a>.@endcan</span>
                                    @elseif ($bays->every(fn ($b) => $b->currentJob && $b->currentJob->id !== $job->id))<span class="hint text-danger">All bays are occupied. Finish, hold or reassign a job to free one.</span>@endif</div>
                                <div class="form-group"><label class="label">Lead technician</label><select name="technician_id" class="input input-sm"><option value="">—</option>@foreach ($technicians as $id => $n)<option value="{{ $id }}" @selected($job->technician_id === $id)>{{ $n }}</option>@endforeach</select></div>
                                <div class="form-group"><label class="label">Advisor</label><select name="advisor_id" class="input input-sm">@foreach ($advisors as $id => $n)<option value="{{ $id }}" @selected($job->advisor_id === $id)>{{ $n }}</option>@endforeach</select></div>
                                <div class="form-group"><label class="label">Promised</label><input type="datetime-local" name="promised_at" class="input" value="{{ $job->promised_at?->format('Y-m-d\TH:i') }}"></div>
                                <div class="form-group"><label class="label">Priority</label><select name="priority" class="input input-sm"><option value="normal" @selected($job->priority === 'normal')>Normal</option><option value="urgent" @selected($job->priority === 'urgent')>Urgent</option></select></div>
                            </div><button class="btn btn-primary btn-sm mt-1">Save</button></form></details>
                    @endcan
                @endif
            </div></div>

            <div class="card"><div class="card-header"><h2 class="card-title">Vehicle</h2></div><div class="card-body small stack-sm">
                <div class="strong">{{ $job->vehicle->label() }}</div>
                <div>VIN {{ $job->vehicle->vin ?? '—' }} · Odometer in {{ $job->odometer_in ? number_format($job->odometer_in) . ' km' : '—' }}{{ $job->fuel_in ? ' · fuel ' . $job->fuel_in : '' }}</div>
                <div>Last service {{ $job->vehicle->last_service_at?->format('d M Y') ?? '—' }}{{ $job->vehicle->last_service_km ? ' at ' . number_format($job->vehicle->last_service_km) . ' km' : '' }}
                    · next {{ $job->vehicle->next_service_date?->format('d M Y') ?? '—' }}{{ $job->vehicle->next_service_km ? ' / ' . number_format($job->vehicle->next_service_km) . ' km' : '' }}</div>
                <div>Contact: {{ $job->contact_name ?? $job->customer->name }} · {{ $job->contact_phone }}</div>
                @if ($history->isNotEmpty())<div class="mt-1"><span class="muted">Previous jobs</span>
                    @foreach ($history as $h)<div><a href="{{ route('workshop.jobs.show', $h) }}" class="mono">{{ $h->number }}</a> {{ $h->booked_for?->format('d M Y') }} · {{ \Illuminate\Support\Str::limit($h->complaint, 50) }}</div>@endforeach</div>@endif
            </div></div>

            <div class="card"><div class="card-header"><h2 class="card-title">Invoice and gate</h2></div><div class="card-body small stack-sm">
                @if ($job->invoice)
                    <div>Invoice <a href="{{ route('invoices.show', $job->invoice) }}" class="mono strong">{{ $job->invoice->number }}</a> · KES {{ number_format((float) $job->invoice->total, 2) }} · balance {{ number_format((float) $job->invoice->balance, 2) }}</div>
                @elseif ($job->status === 'ready')
                    @can('invoices.issue')<form method="POST" action="{{ route('workshop.jobs.invoice', $job) }}">@csrf<button class="btn btn-primary btn-sm">Invoice authorised work</button></form>@endcan
                @else<div class="muted">Invoiced automatically when quality check passes.</div>@endif
                @foreach ($job->gatePasses as $p)<div>Pass <a href="{{ route('gate.passes.pdf', $p) }}" target="_blank" class="mono">{{ $p->number }}</a> {!! $p->statusBadge() !!}</div>@endforeach
                @if ($job->exited_at)<div>Left site {{ local_datetime($job->exited_at) }}</div>@endif
                @if ($handover)<div>Handover signature: <a href="{{ $evUrl($handover) }}" target="_blank">view</a></div>@endif
            </div></div>

            @if ($job->authorisations->isNotEmpty())
                <div class="card"><div class="card-header"><h2 class="card-title">Authorisations</h2></div><div class="card-body small stack-sm">
                    @foreach ($job->authorisations as $a)<div><span class="strong">{{ ucfirst($a->kind) }}</span> KES {{ number_format((float) $a->amount, 2) }} — {{ $a->authorised_by_name }} ({{ \App\Models\ServiceJobAuthorisation::METHODS[$a->method] ?? $a->method }}{{ $a->reference ? ', ' . $a->reference : '' }})
                        <div class="muted">recorded by {{ $a->recorder?->name }} · {{ local_datetime($a->created_at) }}@if ($a->evidence) · <a href="{{ $evUrl($a->evidence) }}" target="_blank">evidence</a>@endif</div></div>@endforeach</div></div>
            @endif

            @if ($job->timeLogs->isNotEmpty())
                @php($clockedMin = $job->timeLogs->sum(fn ($l) => $l->liveMinutes())) @php($soldH = (float) $job->lines->where('type', 'labour')->where('status', 'authorised')->sum('quantity'))
                <div class="card"><div class="card-header"><h2 class="card-title">Time</h2><span class="muted small">{{ round($clockedMin / 60, 1) }} h logged · {{ $soldH }} h sold{{ $clockedMin ? ' · efficiency ' . round($soldH * 60 / $clockedMin * 100) . '%' : '' }}</span></div></div>
            @endif
        </div>
    </div>
@endsection
