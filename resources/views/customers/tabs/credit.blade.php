<div class="card">
    <div class="card-header"><h2 class="card-title">Credit requests</h2><span class="muted small">Limits and terms change only through an approved request.</span></div>
    <div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"desc"]]'>
            <thead><tr><th>Request</th><th data-class="text-end">From</th><th data-class="text-end">To</th><th>Reason</th><th>Status</th><th>By</th></tr></thead>
            <tbody>
            @foreach ($requests as $r)
                <tr>
                    <td class="mono" data-order="{{ $r->created_at->timestamp }}">{{ $r->number }}<div class="muted small">{{ local_datetime($r->created_at) }}</div></td>
                    <td>KES {{ number_format((float) $r->current_limit, 0) }}<div class="muted small">{{ $r->current_days }} days</div></td>
                    <td class="strong">KES {{ number_format((float) $r->requested_limit, 0) }}<div class="muted small">{{ $r->requested_days }} days</div></td>
                    <td class="cell-wrap small">{{ $r->reason }}</td>
                    <td>
                        @php [$sl, $st] = app(\App\Services\Workflow\WorkflowEngine::class)->stateLabel('credit_request', $r->status); @endphp
                        <span class="badge {{ $st ? 'badge-' . $st : '' }}">{{ $sl }}</span>
                    </td>
                    <td>{{ $r->creator?->name }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

@foreach ($requests->where('status', 'pending') as $r)
    @include('workflow.panel', ['subject' => $r, 'workflow' => 'credit_request'])
@endforeach

@can('customers.credit_request')
    @unless ($requests->contains('status', 'pending'))
        <form method="POST" action="{{ route('customers.credit.store', $customer) }}" class="card" data-loading novalidate>
            @csrf
            <div class="card-header"><h2 class="card-title">Request a credit change</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    @include('partials.forms.field', ['name' => 'requested_limit', 'label' => 'Credit limit (KES)', 'type' => 'number', 'step' => '1', 'required' => true, 'value' => (float) $customer->credit_limit ?: null, 'hint' => '0 = back to cash terms.'])
                    @include('partials.forms.field', ['name' => 'requested_days', 'label' => 'Payment terms (days)', 'type' => 'number', 'step' => '1', 'required' => true, 'value' => $customer->credit_days ?: 30])
                    @include('partials.forms.field', ['name' => 'reason', 'label' => 'Reason / basis', 'type' => 'textarea', 'required' => true, 'maxlength' => 500, 'full' => true,
                        'placeholder' => 'Trading history, references, security held, fleet size…'])
                </div>
            </div>
            <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm" data-loading-text="Sending…"><x-icon name="send"/> Submit for approval</button></div>
        </form>
    @endunless
@endcan
