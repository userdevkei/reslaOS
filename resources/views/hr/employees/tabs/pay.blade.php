<div class="card">
    <div class="card-header"><h2 class="card-title">Pay</h2>
        @can('hr.manage')<a href="{{ route('hr.events.create', [$emp, 'type' => 'salary_change']) }}" class="btn btn-secondary btn-sm">Change salary</a>@endcan</div>
    <div class="card-body"><dl class="kv kv-2">
        <dt>Basic salary</dt><dd class="strong">KES {{ number_format((float) $emp->basic_salary, 2) }} / month</dd>
        <dt>On payroll</dt><dd>{{ $emp->on_payroll ? 'Yes' : 'No' }}</dd>
        <dt>Paid by</dt><dd>{{ $emp->paymentLabel() }}{{ $emp->payment_method === 'bank' && $emp->bank_branch ? ', ' . $emp->bank_branch : '' }}</dd>
        <dt>Account name</dt><dd>{{ $emp->account_name ?? '—' }}</dd>
        <dt>Tax</dt><dd>{{ $emp->is_resident ? 'Resident' : 'Non-resident (no personal relief)' }}{{ $emp->disability_exempt ? ' · disability exemption' . ($emp->disability_cert_expiry ? ' to ' . $emp->disability_cert_expiry->format('d M Y') : '') : '' }}</dd>
        <dt>NSSF</dt><dd>{{ $emp->nssf_exempt ? 'Exempt' : ($emp->nssf_tier2_contracted_out ? 'Tier II contracted out' : 'Tier I + II to NSSF') }}</dd>
    </dl></div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Payment details</h2><span class="small muted">Changes take effect only after a second person approves.</span></div>
    <div class="card-body stack-sm">
        @if ($pending)
            <div class="notice notice-warning"><x-icon name="clock"/><span>Change requested by {{ $pending->requester?->name }} {{ local_datetime($pending->created_at) }}:
                {{ ['bank' => 'Bank', 'mpesa' => 'M-Pesa', 'cash' => 'Cash'][$pending->payload['payment_method'] ?? 'bank'] ?? '' }}
                {{ $pending->payload['bank_name'] ?? '' }} {{ isset($pending->payload['account_no']) ? '•••' . substr($pending->payload['account_no'], -4) : '' }} {{ isset($pending->payload['mpesa_phone']) ? '•••' . substr($pending->payload['mpesa_phone'], -4) : '' }}</span></div>
            @can('hr.approve')
                @if ($pending->requested_by !== auth()->id() || auth()->user()->is_platform_admin)
                    <form method="POST" action="{{ route('hr.employees.bank.decide', [$emp, $pending]) }}" class="inline-form">@csrf
                        <input type="text" name="note" class="input" placeholder="Note (e.g. verified by phone call)" maxlength="255" aria-label="Note">
                        <button type="submit" name="decision" value="approve" class="btn btn-primary btn-sm">Approve change</button>
                        <button type="submit" name="decision" value="reject" class="btn btn-ghost btn-sm">Reject</button></form>
                @else<div class="small muted">Someone else must approve your request.</div>@endif
            @endcan
        @else
            <details class="inline-pop inline-pop-wide"><summary class="btn btn-secondary btn-sm">Request a change</summary>
                <form method="POST" action="{{ route('hr.employees.bank', $emp) }}" class="inline-pop-body" novalidate>@csrf
                    <div class="form-grid">
                        @include('partials.forms.select', ['name' => 'payment_method', 'label' => 'Paid by', 'options' => ['bank' => 'Bank transfer', 'mpesa' => 'M-Pesa', 'cash' => 'Cash'], 'value' => $emp->payment_method, 'id' => 'pm_bank'])
                        @include('partials.forms.select', ['name' => 'bank_name', 'label' => 'Bank', 'options' => array_combine(config('hr.payroll.banks'), config('hr.payroll.banks')), 'value' => $emp->bank_name, 'empty' => '—', 'showIf' => 'payment_method:bank'])
                        @include('partials.forms.field', ['name' => 'bank_branch', 'label' => 'Branch', 'value' => $emp->bank_branch, 'showIf' => 'payment_method:bank'])
                        @include('partials.forms.field', ['name' => 'bank_code', 'label' => 'Bank / branch code', 'value' => $emp->bank_code, 'showIf' => 'payment_method:bank'])
                        @include('partials.forms.field', ['name' => 'account_no', 'label' => 'Account number', 'value' => '', 'autocomplete' => 'off', 'showIf' => 'payment_method:bank'])
                        @include('partials.forms.field', ['name' => 'account_name', 'label' => 'Account name', 'value' => $emp->account_name, 'showIf' => 'payment_method:bank'])
                        @include('partials.forms.field', ['name' => 'mpesa_phone', 'label' => 'M-Pesa number', 'type' => 'tel', 'value' => $emp->mpesa_phone, 'showIf' => 'payment_method:mpesa'])
                    </div>
                    <div class="small muted mt-1">Confirm new account details with the employee directly (not by email) before approving — payroll diversion fraud starts with a fake change request.</div>
                    <button type="submit" class="btn btn-primary btn-sm mt-1">Send for approval</button></form></details>
        @endif
    </div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Recurring pay items</h2><span class="small muted">Allowances, pension, SACCO, loans — applied every run within their periods.</span></div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable>
            <thead><tr><th>Item</th><th>Type</th><th data-class="text-end">Amount</th><th>From</th><th>To</th><th data-class="text-end">Balance</th><th>Reference</th><th>Status</th><th data-orderable="false"></th></tr></thead>
            <tbody>
            @foreach ($payItems as $pi)
                <tr class="{{ $pi->is_active ? '' : 'row-muted' }}">
                    <td class="strong">{{ $pi->item->name }} <span class="mono small muted">{{ $pi->item->code }}</span></td>
                    <td class="small">{{ ucfirst($pi->item->kind) }} · {{ $pi->item->treatmentLabel() }}</td>
                    <td>{{ $pi->item->calc === 'percent' ? rtrim(rtrim(number_format((float) $pi->amount, 2), '0'), '.') . '% of basic' : number_format((float) $pi->amount, 2) }}</td>
                    <td>{{ $pi->start_period }}</td><td>{{ $pi->end_period ?? 'Open' }}</td>
                    <td>{{ $pi->balance !== null ? number_format((float) $pi->balance, 2) : '—' }}</td><td class="small">{{ $pi->reference ?? '—' }}</td>
                    <td>{!! $pi->is_active ? '<span class="badge badge-success">Active</span>' : '<span class="badge">Ended</span>' !!}</td>
                    <td>@can('payroll.prepare')
                        <details class="inline-pop"><summary class="btn btn-ghost btn-sm">Edit</summary>
                            <form method="POST" action="{{ route('payroll.employee-items.update', [$emp, $pi]) }}" class="inline-pop-body stack-sm">@csrf @method('PUT')
                                <input type="number" step="any" min="0" name="amount" class="input" value="{{ (float) $pi->amount }}" aria-label="Amount">
                                <input type="month" name="start_period" class="input" value="{{ $pi->start_period }}" aria-label="From">
                                <input type="month" name="end_period" class="input" value="{{ $pi->end_period }}" aria-label="To">
                                @if ($pi->item->is_loan)<input type="number" step="any" min="0" name="balance" class="input" value="{{ $pi->balance !== null ? (float) $pi->balance : '' }}" placeholder="Balance" aria-label="Balance">@endif
                                <input type="text" name="reference" class="input" value="{{ $pi->reference }}" maxlength="60" placeholder="Reference" aria-label="Reference">
                                <input type="hidden" name="is_active" value="0"><label class="check small"><input type="checkbox" name="is_active" value="1" @checked($pi->is_active)> Active</label>
                                <button type="submit" class="btn btn-primary btn-sm">Save</button></form></details>
                    @endcan</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @can('payroll.prepare')
        <form method="POST" action="{{ route('payroll.employee-items.store', $emp) }}" class="card-footer-bar inline-form" novalidate>@csrf
            <select name="pay_item_id" class="input input-sm" aria-label="Pay item" required>@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }} ({{ $i->kind }}{{ $i->calc === 'percent' ? ', % of basic' : '' }})</option>@endforeach</select>
            <input type="number" step="any" min="0" name="amount" class="input" placeholder="Amount or %" required aria-label="Amount" style="max-width:130px">
            <input type="month" name="start_period" class="input" value="{{ now()->format('Y-m') }}" aria-label="From" style="max-width:150px">
            <input type="month" name="end_period" class="input" aria-label="To (optional)" style="max-width:150px">
            <input type="number" step="any" min="0" name="balance" class="input" placeholder="Loan balance" aria-label="Loan balance" style="max-width:130px">
            <input type="text" name="reference" class="input" placeholder="Reference" maxlength="60" aria-label="Reference" style="max-width:140px">
            <button type="submit" class="btn btn-primary btn-sm"><x-icon name="plus"/> Add</button>
        </form>
    @endcan
</div>
