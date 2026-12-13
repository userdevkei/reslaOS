@php $ro = ! empty($readonly); @endphp
<div class="form-grid">
    @include('partials.forms.field', ['name' => 'title', 'label' => 'What they want', 'value' => $lead->title, 'required' => true, 'maxlength' => 190, 'disabled' => $ro, 'full' => true,
        'placeholder' => 'Brake pads & discs for 3 NQR trucks / New D-Max double cab'])
    @include('partials.forms.select', ['name' => 'interest', 'label' => 'Interest', 'options' => config('crm.leads.interests'), 'value' => $lead->interest, 'required' => true, 'disabled' => $ro])
    @include('partials.forms.select', ['name' => 'source', 'label' => 'Source', 'options' => config('crm.leads.sources'), 'value' => $lead->source, 'required' => true, 'disabled' => $ro])
    @include('partials.forms.field', ['name' => 'name', 'label' => 'Contact name', 'value' => $lead->name, 'required' => true, 'maxlength' => 150, 'disabled' => $ro])
    @include('partials.forms.field', ['name' => 'company', 'label' => 'Company / fleet', 'value' => $lead->company, 'maxlength' => 150, 'disabled' => $ro])
    @include('partials.forms.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'value' => $lead->phone, 'disabled' => $ro])
    @include('partials.forms.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $lead->email, 'maxlength' => 150, 'disabled' => $ro])
    @include('partials.forms.select', ['name' => 'vehicle_model_id', 'label' => 'Vehicle model', 'options' => $models, 'value' => $lead->vehicle_model_id, 'empty' => 'Not specified', 'disabled' => $ro])
    @include('partials.forms.field', ['name' => 'estimated_value', 'label' => 'Estimated value (KES)', 'type' => 'number', 'step' => '1', 'value' => (float) $lead->estimated_value ?: null, 'disabled' => $ro])
    @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'Branch', 'options' => $branches, 'value' => $lead->branch_id, 'empty' => 'Not set', 'disabled' => $ro])
    @include('partials.forms.select', ['name' => 'owner_id', 'label' => 'Owner', 'options' => $owners, 'value' => $lead->owner_id, 'empty' => 'Unassigned',
        'disabled' => $ro || ! auth()->user()->can('leads.view_all'), 'hint' => auth()->user()->can('leads.view_all') ? null : 'Managers reassign leads.'])
    @include('partials.forms.select', ['name' => 'agent_id', 'label' => 'Vehicle sales agent', 'options' => $agents, 'value' => $lead->agent_id, 'empty' => 'None', 'disabled' => $ro, 'showIf' => 'interest:vehicle|fleet'])
    @include('partials.forms.select', ['name' => 'marketing_activity_id', 'label' => 'Campaign', 'options' => $activities, 'value' => $lead->marketing_activity_id, 'empty' => 'None',
        'disabled' => $ro, 'hint' => 'Credits the lead to a marketing activity (cost per lead).'])
</div>
