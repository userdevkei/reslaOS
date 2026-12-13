<div class="form-grid">
    @if ($quote->lead_id)<input type="hidden" name="lead_id" value="{{ $quote->lead_id }}">@endif
    <div class="form-group">
        <label class="label" for="q_customer">Customer <span class="req">*</span></label>
        <select id="q_customer" name="customer_id" data-remote="{{ route('customers.search') }}" data-placeholder="Name, code, phone or reg. no." class="@error('customer_id') is-invalid @enderror">
            @php $cid = old('customer_id', $quote->customer_id); $c = $cid ? \App\Models\Customer::find($cid) : null; @endphp
            @if ($c)
                <option value="{{ $c->id }}" selected>{{ $c->name }} ({{ $c->code }})</option>
            @else
                <option value="">Name, code, phone or reg. no.</option>
            @endif
        </select>
        @error('customer_id')<span class="error">{{ $message }}</span>@enderror
        @can('customers.manage')<span class="hint"><a href="{{ route('customers.create') }}" target="_blank" rel="noopener">New customer</a></span>@endcan
    </div>
    @include('partials.forms.select', ['name' => 'vehicle_id', 'label' => 'Vehicle (fitment)', 'options' => $vehicles ?? [], 'value' => $quote->vehicle_id, 'empty' => 'Not for a specific vehicle'])
    @include('partials.forms.select', ['name' => 'warehouse_id', 'label' => 'Supply from', 'options' => $warehouses, 'value' => $quote->warehouse_id, 'required' => true, 'hint' => 'Stock shown and later reserved here.'])
    @include('partials.forms.field', ['name' => 'valid_until', 'label' => 'Valid until', 'type' => 'date', 'value' => $quote->valid_until?->toDateString(), 'required' => true])
    @include('partials.forms.field', ['name' => 'customer_reference', 'label' => 'Customer enquiry / RFQ ref.', 'value' => $quote->customer_reference, 'maxlength' => 60])
    @include('partials.forms.field', ['name' => 'contact_name', 'label' => 'Attention', 'value' => $quote->contact_name, 'maxlength' => 120])
    @if ($quote->exists)
        @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes on the quotation', 'type' => 'textarea', 'value' => $quote->notes, 'maxlength' => 2000])
        @include('partials.forms.field', ['name' => 'internal_notes', 'label' => 'Internal notes (not printed)', 'type' => 'textarea', 'value' => $quote->internal_notes, 'maxlength' => 2000])
        @include('partials.forms.field', ['name' => 'terms', 'label' => 'Terms', 'type' => 'textarea', 'value' => $quote->terms, 'maxlength' => 2000, 'full' => true])
    @endif
</div>
