<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Settings\SettingsService;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public const TABS = ['branding', 'organization', 'preferences'];

    private const TAB_META = [
        'branding'     => ['label' => 'Branding',     'icon' => 'palette'],
        'organization' => ['label' => 'Organisation', 'icon' => 'building'],
        'preferences'  => ['label' => 'Preferences',  'icon' => 'sliders'],
    ];

    public function __construct(private SettingsService $settings) {}

    public function edit(string $tab): View
    {
        return view('settings.index', [
            'tab'     => $tab,
            'tabs'    => self::TAB_META,
            'values'  => $this->settings->group($tab),
            'options' => $tab === 'preferences' ? $this->preferenceOptions() : [],
        ]);
    }

    public function update(Request $request, string $tab): RedirectResponse
    {
        $data   = $request->validate($this->rules($tab), $this->messages(), $this->attributes());
        $userId = $request->user()->id;

        if ($tab === 'branding') {
            foreach (SettingsService::BRAND_FILES as $file) {
                if ($request->boolean("remove_{$file}")) {
                    $this->settings->removeFile('branding', $file, $userId);
                }
                if ($request->hasFile($file)) {
                    $this->settings->storeFile('branding', $file, $request->file($file), $userId);
                }
                unset($data[$file], $data["remove_{$file}"]);
            }
            $data['primary_color'] = strtolower($data['primary_color']);
            $data['accent_color']  = strtolower($data['accent_color']);
        }

        if ($tab === 'organization' && filled($data['kra_pin'] ?? null)) {
            $data['kra_pin'] = strtoupper($data['kra_pin']);
        }

        if ($tab === 'preferences') {
            $data['currency'] = strtoupper($data['currency']);
        }

        $this->settings->set($tab, $data, $userId);

        return redirect()->route('settings.edit', $tab)
            ->with('status', self::TAB_META[$tab]['label'] . ' settings saved.');
    }

    private function rules(string $tab): array
    {
        $hex = ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'];

        return match ($tab) {
            'branding' => [
                'system_name'             => ['required', 'string', 'max:60'],
                'short_name'              => ['required', 'string', 'max:20'],
                'tagline'                 => ['nullable', 'string', 'max:120'],
                'footer_text'             => ['nullable', 'string', 'max:160'],
                'mail_from_name'          => ['required', 'string', 'max:60'],
                'primary_color'           => $hex,
                'accent_color'            => $hex,
                'logo_light'              => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
                'logo_dark'               => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
                'logo_document'           => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:2048'],
                'favicon'                 => ['nullable', 'file', 'mimes:png,ico', 'max:512'],
                'login_background'        => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
                'remove_logo_light'       => ['nullable', 'boolean'],
                'remove_logo_dark'        => ['nullable', 'boolean'],
                'remove_logo_document'    => ['nullable', 'boolean'],
                'remove_favicon'          => ['nullable', 'boolean'],
                'remove_login_background' => ['nullable', 'boolean'],
            ],
            'organization' => [
                'legal_name'      => ['nullable', 'string', 'max:150'],
                'trading_name'    => ['nullable', 'string', 'max:150'],
                'registration_no' => ['nullable', 'string', 'max:50'],
                'kra_pin'         => ['nullable', 'regex:/^[AP]\d{9}[A-Z]$/i'],
                'email'           => ['nullable', 'email', 'max:150'],
                'phone'           => ['nullable', 'regex:/^\+?[0-9 ]{7,20}$/'],
                'website'         => ['nullable', 'url', 'max:150'],
                'po_box'          => ['nullable', 'string', 'max:60'],
                'address'         => ['nullable', 'string', 'max:255'],
                'city'            => ['nullable', 'string', 'max:80'],
                'country'         => ['nullable', 'string', 'max:80'],
            ],
            'preferences' => [
                'timezone'           => ['required', 'timezone'],
                'date_format'        => ['required', Rule::in(array_keys(SettingsService::DATE_FORMATS))],
                'time_format'        => ['required', Rule::in(array_keys(SettingsService::TIME_FORMATS))],
                'currency'           => ['required', 'alpha', 'size:3'],
                'currency_symbol'    => ['required', 'string', 'max:6'],
                'currency_position'  => ['required', Rule::in(['before', 'after'])],
                'decimal_places'     => ['required', 'integer', 'between:0,4'],
                'thousand_separator' => ['required', Rule::in(array_keys(SettingsService::SEPARATORS)), 'different:decimal_separator'],
                'decimal_separator'  => ['required', Rule::in(['period', 'comma'])],
                'per_page'           => ['required', Rule::in([10, 25, 50, 100])],
                'session_lifetime'   => ['required', 'integer', 'between:15,1440'],
                'theme'              => ['required', Rule::in(['system', 'light', 'dark'])],
                'week_starts_on'     => ['required', Rule::in(['monday', 'sunday', 'saturday'])],
                'font_family'        => ['required', Rule::in(array_keys(config('fonts.families')))],
                'font_size'          => ['required', Rule::in(array_keys(config('fonts.sizes')))],
            ],
        };
    }

    private function messages(): array
    {
        return [
            'primary_color.regex' => 'Use a 6-digit hex colour, e.g. #0f4c81.',
            'accent_color.regex'  => 'Use a 6-digit hex colour, e.g. #0b1220.',
            'kra_pin.regex'       => 'KRA PIN must look like A012345678Z.',
            'phone.regex'         => 'Use digits only, optionally starting with +, e.g. +254 712 345 678.',
            'thousand_separator.different' => 'Thousand and decimal separators must differ.',
        ];
    }

    private function attributes(): array
    {
        return ['kra_pin' => 'KRA PIN', 'po_box' => 'P.O. Box', 'registration_no' => 'registration number'];
    }

    private function preferenceOptions(): array
    {
        $now = now($this->settings->get('preferences.timezone'));

        return [
            'timezone'           => collect(DateTimeZone::listIdentifiers())->mapWithKeys(fn ($tz) => [$tz => str_replace('_', ' ', $tz)])->all(),
            'date_format'        => collect(SettingsService::DATE_FORMATS)->mapWithKeys(fn ($label, $f) => [$f => $now->format($f) . "  ({$label})"])->all(),
            'time_format'        => collect(SettingsService::TIME_FORMATS)->mapWithKeys(fn ($label, $f) => [$f => $now->format($f) . "  ({$label})"])->all(),
            'currency_position'  => ['before' => 'Before amount (KSh 1,000)', 'after' => 'After amount (1,000 KSh)'],
            'decimal_places'     => [0 => '0', 1 => '1', 2 => '2', 3 => '3', 4 => '4'],
            'thousand_separator' => ['comma' => 'Comma — 1,000,000', 'period' => 'Period — 1.000.000', 'space' => 'Space — 1 000 000', 'apostrophe' => "Apostrophe — 1'000'000"],
            'decimal_separator'  => ['period' => 'Period — 0.50', 'comma' => 'Comma — 0,50'],
            'per_page'           => [10 => '10', 25 => '25', 50 => '50', 100 => '100'],
            'theme'              => ['system' => 'Follow device', 'light' => 'Light', 'dark' => 'Dark'],
            'week_starts_on'     => ['monday' => 'Monday', 'sunday' => 'Sunday', 'saturday' => 'Saturday'],
            'font_family'        => collect(config('fonts.families'))->map(fn ($f) => $f['label'])->all(),
            'font_size'          => collect(config('fonts.sizes'))->map(fn ($s) => $s['label'])->all(),
        ];
    }
}
