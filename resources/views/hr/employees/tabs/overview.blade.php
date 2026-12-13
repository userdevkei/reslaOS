@php $sens = auth()->user()->can('hr.sensitive'); @endphp
<div class="card">
    <div class="card-header"><h2 class="card-title">Profile</h2></div>
    <div class="card-body"><dl class="kv kv-2">
        <dt>Full name</dt><dd>{{ $emp->name }}</dd>
        <dt>Sex</dt><dd>{{ $emp->sex ? ucfirst($emp->sex) : '—' }}</dd>
        <dt>Phone</dt><dd>{{ $emp->phone ?? '—' }}</dd>
        <dt>Work email</dt><dd>{{ $emp->work_email ?? '—' }}</dd>
        @if ($sens)
            <dt>Personal email</dt><dd>{{ $emp->personal_email ?? '—' }}</dd>
            <dt>Address</dt><dd>{{ $emp->address ?? '—' }}</dd>
            <dt>Date of birth</dt><dd>{{ $emp->date_of_birth ? $emp->date_of_birth->format('d M Y') . ' (' . $emp->date_of_birth->age . ')' : '—' }}</dd>
            <dt>ID / passport</dt><dd class="mono">{{ $emp->national_id ?: '—' }}</dd>
            <dt>KRA PIN</dt><dd class="mono">{{ $emp->kra_pin ?? '—' }}</dd>
            <dt>NSSF / SHA</dt><dd class="mono">{{ $emp->nssf_no ?? '—' }} / {{ $emp->shif_no ?? '—' }}</dd>
        @else
            <dt>Personal & statutory</dt><dd class="muted small">Restricted to HR.</dd>
        @endif
    </dl></div>
</div>
@if ($emp->notes)<div class="card"><div class="card-header"><h2 class="card-title">Notes</h2></div><div class="card-body small">{!! nl2br(e($emp->notes)) !!}</div></div>@endif
@php $missing = collect(['KRA PIN' => $emp->kra_pin, 'NSSF number' => $emp->nssf_no, 'SHA number' => $emp->shif_no, 'ID number' => $emp->national_id, 'Emergency contact' => $emp->contacts->where('is_emergency', true)->first(), 'Login' => $emp->user_id])->filter(fn ($v) => blank($v))->keys(); @endphp
@if ($missing->isNotEmpty() && $sens)
    <div class="notice notice-warning"><x-icon name="alert"/><span><span class="strong">Incomplete record:</span> {{ $missing->implode(', ') }}. Statutory numbers are needed for P10, NSSF and SHIF returns.</span></div>
@endif
