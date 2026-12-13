<div class="card">
    <div class="card-header"><h2 class="card-title">Contacts</h2><span class="muted small">Shared with every module that uses {{ $party->display_name }}</span></div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable>
            <thead><tr><th>Name</th><th>Role</th><th>Phone</th><th>Email</th><th data-orderable="false" data-searchable="false" data-class="text-end">Actions</th></tr></thead>
            <tbody>
            @foreach ($contacts as $c)
                <tr>
                    <td class="strong">{{ $c->name }} @if ($c->is_primary)<span class="badge badge-success">Primary</span>@endif</td>
                    <td>{{ $c->title ?? '—' }}</td>
                    <td>{{ $c->phone ?? '—' }}</td>
                    <td>{{ $c->email ?? '—' }}@if ($c->email && ($sup = \App\Models\EmailSuppression::activeFor($c->email))) {!! $sup->badge() !!}@endif</td>
                    <td>@if ($canEdit)
                        <form method="POST" action="{{ route('customers.contacts.destroy', [$customer, $c]) }}" data-confirm="Remove {{ $c->name }}?" data-confirm-button="Remove" class="actions">
                            @csrf @method('DELETE')<button type="submit" class="btn btn-ghost-danger btn-sm" aria-label="Remove"><x-icon name="trash"/></button>
                        </form>
                    @endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@if ($canEdit)
    <form method="POST" action="{{ route('customers.contacts.store', $customer) }}" class="card" data-loading novalidate>
        @csrf
        <div class="card-header"><h2 class="card-title">Add a contact</h2></div>
        <div class="card-body">
            <div class="form-grid">
                @include('partials.forms.field', ['name' => 'name', 'label' => 'Name', 'required' => true, 'maxlength' => 120])
                @include('partials.forms.field', ['name' => 'title', 'label' => 'Role', 'maxlength' => 80, 'placeholder' => 'Fleet manager, Driver, Accounts…'])
                @include('partials.forms.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel'])
                @include('partials.forms.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'maxlength' => 150])
                @include('partials.forms.switch', ['name' => 'is_primary', 'label' => 'Primary contact', 'checked' => $contacts->isEmpty()])
            </div>
        </div>
        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="plus"/> Add contact</button></div>
    </form>
@endif
