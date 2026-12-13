<?php

namespace App\Services\Settings;

use App\Models\Setting;
use App\Services\Audit\Auditor;
use App\Services\Files\FileServer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class SettingsService
{
    public const CACHE_KEY = 'settings.all';

    public const BRAND_FILES = ['logo_light', 'logo_dark', 'logo_document', 'favicon', 'login_background'];

    /** Folder inside /files where branding uploads live (must be listed in config/files.php 'public'). */
    public const BRAND_FOLDER = 'branding';

    public const DATE_FORMATS = [
        'd/m/Y'  => 'DD/MM/YYYY',
        'd-m-Y'  => 'DD-MM-YYYY',
        'Y-m-d'  => 'YYYY-MM-DD',
        'd.m.Y'  => 'DD.MM.YYYY',
        'd M Y'  => 'DD Mon YYYY',
        'M j, Y' => 'Mon D, YYYY',
    ];

    public const TIME_FORMATS = ['H:i' => '24-hour', 'h:i A' => '12-hour'];

    // Stored as tokens: TrimStrings middleware would turn a literal ' ' into null.
    public const SEPARATORS = ['comma' => ',', 'period' => '.', 'space' => ' ', 'apostrophe' => "'"];

    private ?array $loaded = null;

    public function defaults(): array
    {
        return [
            'branding' => [
                'system_name'      => 'RESLA OS',
                'short_name'       => 'RESLA',
                'tagline'          => 'One customer, one history, one operating system.',
                'primary_color'    => '#0f4c81',
                'accent_color'     => '#0b1220',
                'logo_light'       => null,
                'logo_dark'        => null,
                'logo_document'    => null,   // full-colour logo for PDFs and Excel exports (falls back to logo_light)
                'favicon'          => null,
                'login_background' => null,
                'footer_text'      => null,
                'mail_from_name'   => 'RESLA OS',
            ],
            'organization' => [
                'legal_name'      => null,
                'trading_name'    => null,
                'registration_no' => null,
                'kra_pin'         => null,
                'email'           => null,
                'phone'           => null,
                'website'         => null,
                'po_box'          => null,
                'address'         => null,
                'city'            => null,
                'country'         => 'Kenya',
            ],
            'preferences' => [
                'timezone'           => 'Africa/Nairobi',
                'date_format'        => 'd/m/Y',
                'time_format'        => 'H:i',
                'currency'           => 'KES',
                'currency_symbol'    => 'KSh',
                'currency_position'  => 'before',
                'decimal_places'     => 2,
                'thousand_separator' => 'comma',
                'decimal_separator'  => 'period',
                'per_page'           => 25,
                'session_lifetime'   => 120,
                'theme'              => 'system',
                'week_starts_on'     => 'monday',
                'font_family'        => 'inter',
                'font_size'          => 'normal',
            ],
            // M021 payroll — employer registration numbers and payslip text (edited under Payroll → Settings).
            'payroll' => [
                'employer_nssf_no' => null,
                'employer_shif_no' => null,
                'employer_nita_no' => null,
                'pay_day'          => 25,
                'payslip_note'     => null,
                'email_payslips'   => true,
            ],
            // Dashboard KPI targets / alert thresholds set by the owner (JSON by KPI key; see config/dashboard.php).
            'kpi' => [
                'targets' => '',
            ],
            // M050 backups (edited under Administration → Backups).
            'backups' => [
                'enabled'           => true,
                'daily_at'          => '01:30',
                'scope'             => 'full',     // database | files | full
                'encrypt'           => true,
                'keep_daily'        => 7,
                'keep_weekly'       => 4,
                'keep_monthly'      => 6,
                'rpo_hours'         => 26,         // newest good backup may be at most this old
                'rto_hours'         => 4,          // a restore must finish within this
                'restore_test_days' => 30,         // a passed restore test is required at least this often
                'min_free_gb'       => 5,
                'runbook'           => null,       // site-specific recovery notes (contacts, server access, off-site copy)
            ],
        ];
    }

    public function all(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        try {
            $rows = Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()
                ->get(['group', 'key', 'value'])
                ->map(fn (Setting $s) => [$s->group, $s->key, $s->value])
                ->all());
        } catch (Throwable) {
            return $this->defaults(); // fresh install / migrations not run yet
        }

        $merged = $this->defaults();
        foreach ($rows as [$group, $key, $value]) {
            if (isset($merged[$group]) && array_key_exists($key, $merged[$group])) {
                $merged[$group][$key] = $value;
            }
        }

        return $this->loaded = $merged;
    }

    public function group(string $group): array
    {
        return $this->all()[$group] ?? throw new InvalidArgumentException("Unknown settings group [{$group}]");
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->all(), $key, $default);
    }

    public function set(string $group, array $values, ?string $userId = null): void
    {
        $defaults = $this->defaults()[$group] ?? throw new InvalidArgumentException("Unknown settings group [{$group}]");
        $values   = array_intersect_key($values, $defaults);

        $before = $this->group($group);

        DB::transaction(function () use ($group, $values, $defaults, $userId, $before) {
            $old = [];
            $new = [];

            foreach ($values as $key => $value) {
                $value = $this->cast($value, $defaults[$key]);

                if ($before[$key] !== $value) {
                    $old[$key] = $before[$key];
                    $new[$key] = $value;
                }

                $row = Setting::firstOrNew(['group' => $group, 'key' => $key]);
                $row->value      = $value;
                $row->updated_by = $userId;
                $row->save();
            }

            if ($new !== []) {
                app(Auditor::class)->record(
                    'settings.updated',
                    'Updated ' . Str::lower(Str::headline($group)) . ' settings: ' . implode(', ', array_keys($new)),
                    ['type' => 'settings', 'id' => $group, 'label' => Str::headline($group) . ' settings'],
                    $old,
                    $new,
                );
            }
        });

        $this->flush();
    }

    /** Stores in /files/branding/<random>.<ext> and replaces the previous file. */
    public function storeFile(string $group, string $key, UploadedFile $file, ?string $userId = null): void
    {
        $old  = $this->get("{$group}.{$key}");
        $path = $file->store(self::BRAND_FOLDER, FileServer::DISK);

        $this->set($group, [$key => $path], $userId);

        if ($old && $old !== $path) {
            Storage::disk(FileServer::DISK)->delete($old);
        }
    }

    public function removeFile(string $group, string $key, ?string $userId = null): void
    {
        if ($old = $this->get("{$group}.{$key}")) {
            Storage::disk(FileServer::DISK)->delete($old);
        }
        $this->set($group, [$key => null], $userId);
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->loaded = null;
    }

    private function cast(mixed $value, mixed $default): mixed
    {
        if ($value === null) {
            return null;
        }

        return match (true) {
            is_int($default)  => (int) $value,
            is_bool($default) => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            default           => (string) $value,
        };
    }
}
