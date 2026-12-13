<div class="settings-grid">
    <div class="stack">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Date & time</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    @include('settings.partials.select', ['name' => 'timezone', 'label' => 'Timezone', 'hint' => 'Data is stored in UTC and shown in this timezone.'])
                    @include('settings.partials.select', ['name' => 'week_starts_on', 'label' => 'Week starts on'])
                    @include('settings.partials.select', ['name' => 'date_format', 'label' => 'Date format'])
                    @include('settings.partials.select', ['name' => 'time_format', 'label' => 'Time format'])
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">Currency & numbers</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    @include('settings.partials.field', ['name' => 'currency', 'label' => 'Base currency (ISO)', 'required' => true, 'maxlength' => 3, 'placeholder' => 'KES'])
                    @include('settings.partials.field', ['name' => 'currency_symbol', 'label' => 'Currency symbol', 'required' => true, 'maxlength' => 6, 'placeholder' => 'KSh'])
                    @include('settings.partials.select', ['name' => 'currency_position', 'label' => 'Symbol position'])
                    @include('settings.partials.select', ['name' => 'decimal_places', 'label' => 'Decimal places'])
                    @include('settings.partials.select', ['name' => 'thousand_separator', 'label' => 'Thousand separator'])
                    @include('settings.partials.select', ['name' => 'decimal_separator', 'label' => 'Decimal separator'])
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">Interface & security</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    @include('settings.partials.select', ['name' => 'font_family', 'label' => 'Font', 'hint' => 'Used on every screen. Fonts are stored on this server (no Google calls).'])
                    @include('settings.partials.select', ['name' => 'font_size', 'label' => 'Text size', 'hint' => 'Scales text, spacing and tables across the system.'])
                    @include('settings.partials.select', ['name' => 'theme', 'label' => 'Default theme', 'hint' => 'Users can still toggle dark mode on their own device.'])
                    @include('settings.partials.select', ['name' => 'per_page', 'label' => 'Rows per page', 'hint' => 'Default page size for lists.'])
                    @include('settings.partials.field', ['name' => 'session_lifetime', 'label' => 'Session timeout (minutes)', 'type' => 'number', 'required' => true, 'hint' => 'Idle time before sign-out. 15–1440.'])
                </div>
            </div>
        </div>
    </div>

    <div class="stack">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Current format</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>Date & time</dt><dd>{{ local_datetime(now()) }}</dd>
                    <dt>Date only</dt><dd>{{ local_datetime(now(), false) }}</dd>
                    <dt>Amount</dt><dd>{{ format_money(1234567.5) }}</dd>
                    <dt>Font</dt><dd>{{ config('fonts.families.' . ($prefs['font_family'] ?? 'inter') . '.label') }}, {{ strtolower(config('fonts.sizes.' . ($prefs['font_size'] ?? 'normal') . '.label')) }}</dd>
                </dl>
                <p class="font-sample" aria-hidden="true">The quick brown fox — KDA 123A · 8-97367-552-0 · KES 12,450.00</p>
                <p class="hint mt-2">Reflects saved settings.</p>
            </div>
        </div>
    </div>
</div>
