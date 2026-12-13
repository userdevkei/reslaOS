{{-- FR-01: account relationships + consent summary from the consent register (M039) --}}
@php $chans = array_diff_key(config('crm.consent.channels'), ['all' => 1]); @endphp
<div class="card">
    <div class="card-header"><h2 class="card-title">Related accounts</h2><span class="muted small">Group companies, fleet operators and owners, guarantors, referrers</span></div>
    @if ($relations->isEmpty())
        <div class="empty">No relationships recorded.</div>
    @else
        <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
            <thead><tr><th>#</th><th>Relationship</th><th>Account</th><th>Valid</th><th>Note</th><th>Recorded by</th><th data-orderable="false" data-searchable="false" data-class="text-end"></th></tr></thead>
            <tbody>
            @foreach ($relations as $r)
                @php $other = $r->customer_id === $customer->id ? $r->related : $r->customer; @endphp
                <tr class="{{ $r->isCurrent() ? '' : 'muted' }}">
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $r->labelFor($customer) }}</td>
                    <td>@if ($other)<a href="{{ route('customers.show', $other) }}">{{ $other->name }}</a> <span class="muted small mono">{{ $other->code }}</span>@else{{ $r->otherName($customer) }}@endif</td>
                    <td class="small">{{ $r->valid_from?->format('d M Y') ?? '—' }} → {{ $r->valid_to?->format('d M Y') ?? 'open' }}@unless ($r->isCurrent()) <span class="badge">Not current</span>@endunless</td>
                    <td class="small">{{ $r->note ?? '—' }}</td>
                    <td class="small">{{ $r->creator?->name }}<div class="muted">{{ local_datetime($r->created_at) }}</div></td>
                    <td>@if ($canEdit)
                        <form method="POST" action="{{ route('customers.relationships.destroy', [$customer, $r]) }}" data-confirm="Remove this relationship?" data-confirm-button="Remove" class="actions">
                            @csrf @method('DELETE')<button type="submit" class="btn btn-ghost-danger btn-sm" aria-label="Remove"><x-icon name="trash"/></button>
                        </form>
                    @endif</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
</div>

@if ($canEdit)
    <form method="POST" action="{{ route('customers.relationships.store', $customer) }}" class="card" data-loading novalidate>
        @csrf
        <div class="card-header"><h2 class="card-title">Add a relationship</h2></div>
        <div class="card-body"><div class="form-grid">
            @include('partials.forms.select', ['name' => 'type', 'label' => $customer->name . ' is…', 'required' => true,
                'options' => collect(\App\Models\CustomerRelationship::TYPES)->map(fn ($l) => $l[0])->all()])
            <div class="form-group">
                <label class="label" for="f_related">Account <span class="req">*</span></label>
                <select id="f_related" name="related_customer_id" data-remote="{{ route('customers.search') }}" data-placeholder="Name, code or phone…" class="@error('related_customer_id') is-invalid @enderror"><option value=""></option></select>
                @error('related_customer_id')<span class="error">{{ $message }}</span>@enderror
            </div>
            @include('partials.forms.field', ['name' => 'valid_from', 'label' => 'From', 'type' => 'date'])
            @include('partials.forms.field', ['name' => 'valid_to', 'label' => 'To', 'type' => 'date'])
            @include('partials.forms.field', ['name' => 'note', 'label' => 'Note', 'maxlength' => 255, 'full' => true])
        </div></div>
        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="plus"/> Add</button></div>
    </form>
@endif

<div class="card">
    <div class="card-header"><h2 class="card-title">Consent summary</h2>
        @can('consent.view')<a href="{{ route('consent.party', $party) }}" class="btn btn-sm">Consent register</a>@endcan</div>
    <div class="dt-wrap"><table class="table table-striped table-sm fs-sm">
        <thead><tr><th>#</th><th>Purpose</th>@foreach ($chans as $c => $cl)<th>{{ $cl }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach (config('crm.consent.purposes') as $p => $pl)
            <tr><td>{{ $loop->iteration }}</td><td>{{ $pl }}</td>
                @foreach ($chans as $c => $cl)
                    @php $row = $consent[$p][$c] ?? null; @endphp
                    <td>@if (! $row)<span class="muted small">{{ $p === 'service' ? 'Not needed' : 'Not asked' }}</span>
                        @else<span class="badge badge-{{ $row->status === 'granted' ? 'success' : 'danger' }}" title="{{ config("crm.consent.sources.{$row->source}", $row->source) }}{{ $row->wording_version ? ' · ' . $row->wording_version : '' }}">{{ $row->status === 'granted' ? 'Granted' : 'Withdrawn' }}</span>
                            <div class="muted small">{{ local_datetime($row->captured_at) }}</div>@endif</td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table></div>
</div>
