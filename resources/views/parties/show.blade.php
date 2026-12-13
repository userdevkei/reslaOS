@extends('layouts.app')
@section('title', $party->display_name)

@section('content')
    @php $canEdit = auth()->user()->can('parties.manage') && $party->status !== 'merged'; @endphp
    <div class="page-header">
        <div>
            <a href="{{ route('parties.index') }}" class="back-link"><x-icon name="arrow-left"/> Back to parties</a>
            <h1>{{ $party->display_name }} {!! $party->statusBadge() !!}</h1>
            <p>{{ \App\Models\Party::KINDS[$party->kind] ?? $party->kind }}{{ $party->rolesLabel() ? ' · ' . $party->rolesLabel() : '' }}</p>
        </div>
    </div>

    @if ($party->status === 'merged' && $party->mergedInto)
        <div class="notice"><x-icon name="repeat"/><span>Merged into <a href="{{ route('parties.show', $party->mergedInto) }}">{{ $party->mergedInto->display_name }}</a>. This record is kept for history only.</span></div>
    @endif

    @if ($errors->any())
        <div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>
    @endif

    <div class="product-layout">
        <div class="stack">
            <form method="POST" action="{{ route('parties.update', $party) }}" class="card" data-loading novalidate autocomplete="off">
                @csrf @method('PUT')
                <div class="card-header"><h2 class="card-title">Details</h2></div>
                <div class="card-body">@include('parties.partials.form', ['readonly' => ! $canEdit])</div>
                @if ($canEdit)<div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm" data-loading-text="Saving…"><x-icon name="check"/> Save</button></div>@endif
            </form>

            <div class="card">
                <div class="card-header"><h2 class="card-title">Contacts</h2></div>
                <div class="dt-wrap">
                    <table class="table table-striped table-sm fs-sm" data-datatable>
                        <thead><tr><th>Name</th><th>Role</th><th>Phone</th><th>Email</th><th data-orderable="false" data-searchable="false" data-class="text-end"></th></tr></thead>
                        <tbody>
                        @foreach ($party->contacts as $c)
                            <tr>
                                <td class="strong">{{ $c->name }} @if ($c->is_primary)<span class="badge badge-success">Primary</span>@endif</td>
                                <td>{{ $c->title ?? '—' }}</td>
                                <td>{{ $c->phone ?? '—' }}</td>
                                <td>{{ $c->email ?? '—' }}</td>
                                <td>@if ($canEdit)
                                    <form method="POST" action="{{ route('parties.contacts.destroy', [$party, $c]) }}" data-confirm="Remove {{ $c->name }}?" data-confirm-button="Remove" class="actions">
                                        @csrf @method('DELETE')<button type="submit" class="btn btn-ghost-danger btn-sm" aria-label="Remove"><x-icon name="trash"/></button>
                                    </form>
                                @endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($canEdit)
                    <form method="POST" action="{{ route('parties.contacts.store', $party) }}" class="card-footer-bar" novalidate>
                        @csrf
                        <input type="text" name="name" class="input input-sm" placeholder="Name" required maxlength="120" aria-label="Name">
                        <input type="text" name="title" class="input input-sm" placeholder="Role" maxlength="80" aria-label="Role">
                        <input type="tel" name="phone" class="input input-sm" placeholder="Phone" aria-label="Phone">
                        <input type="email" name="email" class="input input-sm" placeholder="Email" aria-label="Email">
                        <button type="submit" class="btn btn-primary btn-sm"><x-icon name="plus"/> Add</button>
                    </form>
                @endif
            </div>
        </div>

        <aside class="stack">
            @if ($party->suppliers->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Supplier</h2></div>
                    <div class="card-body stack-sm">
                        @foreach ($party->suppliers as $s)
                            <div><a href="{{ route('suppliers.show', $s) }}" class="strong">{{ $s->code }}</a> {!! $s->statusBadge() !!}</div>
                        @endforeach
                    </div>
                </div>
            @endif

            @php $partyCustomers = $party->customers()->get(); @endphp
            @if ($partyCustomers->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Customer</h2></div>
                    <div class="card-body stack-sm">
                        @foreach ($partyCustomers as $c)
                            <div>@can('customers.view')<a href="{{ route('customers.show', $c) }}" class="strong">{{ $c->code }}</a>@else{{ $c->code }}@endcan {!! $c->statusBadge() !!}</div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($candidates->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Possible duplicates</h2></div>
                    <div class="card-body stack-sm">
                        @foreach ($candidates as $c)
                            <div class="dupe-row">
                                <div>
                                    <a href="{{ route('parties.show', $c['party']) }}" class="strong">{{ $c['party']->display_name }}</a>
                                    <span class="badge {{ $c['score'] >= config('parties.match.block') ? 'badge-danger' : 'badge-warning' }}">{{ $c['score'] }}%</span>
                                    <div class="muted small">{{ implode(', ', $c['reasons']) }}</div>
                                </div>
                                @can('parties.merge')
                                    <form method="POST" action="{{ route('parties.merge', $party) }}"
                                          data-confirm="Merge {{ $c['party']->display_name }} into {{ $party->display_name }}? Its contacts and supplier records move here and it is marked as merged. This cannot be undone." data-confirm-button="Merge">
                                        @csrf
                                        <input type="hidden" name="duplicate_id" value="{{ $c['party']->id }}">
                                        <button type="submit" class="btn btn-secondary btn-sm">Merge into this</button>
                                    </form>
                                @endcan
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($merged->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Merged records</h2></div>
                    <div class="card-body stack-sm">
                        @foreach ($merged as $m)<div><a href="{{ route('parties.show', $m) }}">{{ $m->display_name }}</a> <span class="muted small">{{ local_datetime($m->updated_at) }}</span></div>@endforeach
                    </div>
                </div>
            @endif

            <div class="card"><div class="card-body">
                <dl class="kv">
                    <dt>ID</dt><dd class="mono">{{ $party->id }}</dd>
                    <dt>Match key</dt><dd class="mono small">{{ $party->name_key }}</dd>
                    <dt>Created</dt><dd>{{ local_datetime($party->created_at) }}@if ($party->creator)<div class="muted small">by {{ $party->creator->name }}</div>@endif</dd>
                </dl>
            </div></div>
        </aside>
    </div>
@endsection
