<div class="settings-grid">
    <div class="stack">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Identity</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    @include('settings.partials.field', ['name' => 'system_name', 'label' => 'System name', 'required' => true, 'maxlength' => 60, 'hint' => 'Browser tab, sign-in page and emails.'])
                    @include('settings.partials.field', ['name' => 'short_name', 'label' => 'Short name', 'required' => true, 'maxlength' => 20, 'hint' => 'Used when no logo is uploaded.'])
                    @include('settings.partials.field', ['name' => 'tagline', 'label' => 'Tagline', 'maxlength' => 120, 'full' => true, 'hint' => 'Shown on the sign-in page.'])
                    @include('settings.partials.field', ['name' => 'mail_from_name', 'label' => 'Email sender name', 'required' => true, 'maxlength' => 60])
                    @include('settings.partials.field', ['name' => 'footer_text', 'label' => 'Footer text', 'maxlength' => 160, 'placeholder' => '© ' . date('Y') . ' Your company'])
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">Logos & images</h2></div>
            <div class="card-body">
                @include('settings.partials.image', ['key' => 'logo_light', 'label' => 'Logo for light backgrounds', 'accept' => '.png,.jpg,.jpeg,.webp', 'hint' => 'PNG/JPG/WebP, max 2 MB. Transparent PNG, about 400×120 px.'])
                @include('settings.partials.image', ['key' => 'logo_dark', 'label' => 'Logo for dark backgrounds', 'accept' => '.png,.jpg,.jpeg,.webp', 'dark' => true, 'hint' => 'Used on dark sidebar, sign-in panel and dark mode.'])
                @include('settings.partials.image', ['key' => 'logo_document', 'label' => 'Colour logo for documents', 'accept' => '.png,.jpg,.jpeg', 'hint' => 'Full-colour logo printed on PDFs (LPOs, GRNs…) and Excel exports. PNG/JPG, max 2 MB. Blank = logo for light backgrounds.'])
                @include('settings.partials.image', ['key' => 'favicon', 'label' => 'Favicon', 'accept' => '.png,.ico', 'hint' => 'PNG or ICO, max 512 KB, square (e.g. 64×64).'])
                @include('settings.partials.image', ['key' => 'login_background', 'label' => 'Sign-in background', 'accept' => '.png,.jpg,.jpeg,.webp', 'hint' => 'JPG/PNG/WebP, max 3 MB, landscape.'])
            </div>
        </div>
    </div>

    <div class="stack">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Colours</h2></div>
            <div class="card-body">
                @foreach ([
                    'primary_color' => ['Primary colour', 'Buttons, links and active states.', '--brand'],
                    'accent_color'  => ['Sidebar colour', 'Sidebar and sign-in panel background.', '--accent'],
                ] as $key => [$label, $hint, $var])
                    <div class="form-group">
                        <label class="label" for="f_{{ $key }}">{{ $label }} <span class="req">*</span></label>
                        <div class="color-field" data-color="{{ $var }}">
                            <input type="color" value="{{ old($key, $values[$key]) }}" aria-label="{{ $label }} picker">
                            <input id="f_{{ $key }}" type="text" name="{{ $key }}" value="{{ old($key, $values[$key]) }}"
                                   class="input @error($key) is-invalid @enderror" maxlength="7" required>
                        </div>
                        <span class="hint">{{ $hint }}</span>
                        @error($key)<span class="error">{{ $message }}</span>@enderror
                    </div>
                @endforeach

                <div class="label">Live preview</div>
                <div class="brand-preview" aria-hidden="true">
                    <div class="brand-preview-side"><span class="on"></span><span></span><span></span><span></span></div>
                    <div class="brand-preview-main">
                        <strong>Quotation Q-0001</strong>
                        <span class="muted small">Links look <a href="#" onclick="return false">like this</a>.</span>
                        <button type="button" class="btn btn-primary">Primary action</button>
                    </div>
                </div>
                <p class="hint mt-2">Preview updates the whole page; nothing is saved until you click Save.</p>
            </div>
        </div>
    </div>
</div>
