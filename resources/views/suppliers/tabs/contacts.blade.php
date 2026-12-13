<div class="card">
    <div class="card-header"><h2 class="card-title">Contacts</h2><span class="muted small">People at {{ $party->display_name }} (shared with every module that uses this organisation)</span></div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable>
            <thead><tr><th>Name</th><th>Role</th><th>Phone</th><th>Email</th><th>Notes</th><th data-orderable="false" data-searchable="false" data-class="text-end">Actions</th></tr></thead>
            <tbody>
            @foreach ($contacts as $c)
                <tr>
                    <td class="strong">{{ $c->name }} @if ($c->is_primary)<span class="badge badge-success">Primary</span>@endif</td>
                    <td>{{ $c->title ?? '—' }}</td>
                    <td>{{ $c->phone ?? '—' }}</td>
                    <td>@if ($c->email)<a href="mailto:{{ $c->email }}">{{ $c->email }}</a>@else — @endif</td>
                    <td class="cell-wrap small">{{ $c->notes }}</td>
                    <td>
                        @if ($canEdit)
                            <div class="actions">
                                <details class="inline-pop">
                                    <summary class="btn btn-secondary btn-sm">Edit</summary>
                                    <form method="POST" action="{{ route('suppliers.contacts.update', [$supplier, $c]) }}" class="inline-pop-body stack-sm" novalidate>
                                        @csrf @method('PUT')
                                        <input type="text" name="name" class="input" value="{{ $c->name }}" required maxlength="120" aria-label="Name">
                                        <input type="text" name="title" class="input" value="{{ $c->title }}" maxlength="80" placeholder="Role" aria-label="Role">
                                        <input type="tel" name="phone" class="input" value="{{ $c->phone }}" placeholder="Phone" aria-label="Phone">
                                        <input type="email" name="email" class="input" value="{{ $c->email }}" placeholder="Email" aria-label="Email">
                                        <label class="check small"><input type="checkbox" name="is_primary" value="1" @checked($c->is_primary)> Primary contact</label>
                                        <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                    </form>
                                </details>
                                <form method="POST" action="{{ route('suppliers.contacts.destroy', [$supplier, $c]) }}" data-confirm="Remove {{ $c->name }}?" data-confirm-button="Remove">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-ghost-danger btn-sm" aria-label="Remove"><x-icon name="trash"/></button>
                                </form>
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

@if ($canEdit)
    <form method="POST" action="{{ route('suppliers.contacts.store', $supplier) }}" class="card" data-loading novalidate>
        @csrf
        <div class="card-header"><h2 class="card-title">Add a contact</h2></div>
        <div class="card-body">
            <div class="form-grid">
                @include('partials.forms.field', ['name' => 'name', 'label' => 'Name', 'required' => true, 'maxlength' => 120])
                @include('partials.forms.field', ['name' => 'title', 'label' => 'Role', 'maxlength' => 80, 'placeholder' => 'Sales, Accounts, Dispatch…'])
                @include('partials.forms.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel'])
                @include('partials.forms.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'maxlength' => 150])
                @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'maxlength' => 255, 'full' => true])
                @include('partials.forms.switch', ['name' => 'is_primary', 'label' => 'Primary contact', 'checked' => $contacts->isEmpty()])
            </div>
        </div>
        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm" data-loading-text="Saving…"><x-icon name="plus"/> Add contact</button></div>
    </form>
@endif
