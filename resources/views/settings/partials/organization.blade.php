<div class="card">
    <div class="card-header"><h2 class="card-title">Organisation details</h2></div>
    <div class="card-body">
        <p class="hint mb-3">Printed on quotations, invoices, statements and other documents.</p>
        <div class="form-grid">
            @include('settings.partials.field', ['name' => 'legal_name', 'label' => 'Legal name', 'maxlength' => 150, 'placeholder' => 'Company Limited'])
            @include('settings.partials.field', ['name' => 'trading_name', 'label' => 'Trading name', 'maxlength' => 150])
            @include('settings.partials.field', ['name' => 'registration_no', 'label' => 'Registration number', 'maxlength' => 50])
            @include('settings.partials.field', ['name' => 'kra_pin', 'label' => 'KRA PIN', 'maxlength' => 11, 'placeholder' => 'P051234567X'])
            @include('settings.partials.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'maxlength' => 150])
            @include('settings.partials.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'maxlength' => 20, 'placeholder' => '+254 7XX XXX XXX'])
            @include('settings.partials.field', ['name' => 'website', 'label' => 'Website', 'type' => 'url', 'maxlength' => 150, 'placeholder' => 'https://'])
            @include('settings.partials.field', ['name' => 'po_box', 'label' => 'P.O. Box', 'maxlength' => 60, 'placeholder' => 'P.O. Box 12345-80100'])
            @include('settings.partials.field', ['name' => 'address', 'label' => 'Physical address', 'type' => 'textarea', 'maxlength' => 255, 'full' => true])
            @include('settings.partials.field', ['name' => 'city', 'label' => 'City / town', 'maxlength' => 80])
            @include('settings.partials.field', ['name' => 'country', 'label' => 'Country', 'maxlength' => 80])
        </div>
    </div>
</div>
