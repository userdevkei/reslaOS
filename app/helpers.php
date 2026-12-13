<?php

use App\Services\Audit\Auditor;
use App\Services\Settings\SettingsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

if (! function_exists('setting')) {
    function setting(?string $key = null, mixed $default = null): mixed
    {
        $settings = app(SettingsService::class);
        return $key === null ? $settings->all() : $settings->get($key, $default);
    }
}

if (! function_exists('file_url')) {
    /** URL for a file stored under /files (path relative to that folder, e.g. "branding/abc.png"). */
    function file_url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        return route('files.show', ['path' => ltrim(str_replace('\\', '/', $path), '/')]);
    }
}

if (! function_exists('brand_asset')) {
    function brand_asset(string $key): ?string
    {
        return file_url(setting("branding.{$key}"));
    }
}

if (! function_exists('name_initials')) {
    function name_initials(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
        $first = $parts[0] ?? '';
        $last  = count($parts) > 1 ? end($parts) : '';
        return Str::upper(Str::substr($first, 0, 1) . Str::substr($last, 0, 1)) ?: '?';
    }
}

if (! function_exists('brand_initials')) {
    function brand_initials(): string
    {
        return Str::upper(Str::substr((string) setting('branding.short_name', 'RS'), 0, 2));
    }
}

if (! function_exists('hex_to_rgb')) {
    function hex_to_rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}

if (! function_exists('color_shade')) {
    /** Negative percent darkens, positive lightens. */
    function color_shade(string $hex, float $percent): string
    {
        $fn = fn (int $c) => (int) round(max(0, min(255,
            $percent < 0 ? $c * (1 + $percent / 100) : $c + (255 - $c) * ($percent / 100)
        )));
        [$r, $g, $b] = hex_to_rgb($hex);
        return sprintf('#%02x%02x%02x', $fn($r), $fn($g), $fn($b));
    }
}

if (! function_exists('readable_text')) {
    function readable_text(string $hex): string
    {
        [$r, $g, $b] = hex_to_rgb($hex);
        return ((0.299 * $r + 0.587 * $g + 0.114 * $b) / 255) > 0.6 ? '#111827' : '#ffffff';
    }
}

if (! function_exists('format_money')) {
    /** Display only. Do money arithmetic with DECIMAL/brick-math, never floats. */
    function format_money(int|float|string|null $amount, ?string $symbol = null): string
    {
        $p   = setting('preferences');
        $sep = SettingsService::SEPARATORS;
        $num = number_format(
            (float) $amount,
            (int) $p['decimal_places'],
            $sep[$p['decimal_separator']] ?? '.',
            $sep[$p['thousand_separator']] ?? ','
        );
        $sym = $symbol ?? $p['currency_symbol'];
        return $p['currency_position'] === 'after' ? "{$num} {$sym}" : "{$sym} {$num}";
    }
}

if (! function_exists('local_datetime')) {
    /** Stored values are UTC; display in the configured timezone. */
    function local_datetime(mixed $value, bool $withTime = true): string
    {
        if (! $value) {
            return '—';
        }
        $p  = setting('preferences');
        $dt = Carbon::parse($value)->setTimezone($p['timezone']);
        return $dt->format($withTime ? $p['date_format'] . ' ' . $p['time_format'] : $p['date_format']);
    }
}

if (! function_exists('audit')) {
    /**
     * Record a custom audit entry, e.g.
     * audit('export', 'Exported 120 invoices', meta: ['format' => 'xlsx']);
     * audit('approved', "Approved PO {$po->number}", $po, ['status' => 'pending'], ['status' => 'approved']);
     */
    function audit(string $event, string $description, Model|array|null $subject = null, array $old = [], array $new = [], array $meta = []): void
    {
        app(Auditor::class)->record($event, $description, $subject, $old, $new, $meta);
    }
}


if (! function_exists('app_path_url')) {
    /**
     * Store in-app links as a path ("/invoices/abc") so they open on whatever host the user is on.
     * route() in a queue worker or console uses APP_URL, which may differ from the browser's host
     * (resla.test vs relsaos.test) — absolute links saved then break. Foreign URLs are left as they are.
     */
    function app_path_url(?string $url): ?string
    {
        if (blank($url) || str_starts_with($url, '/')) {
            return $url;
        }
        $parts = parse_url($url);
        if (! isset($parts['host'])) {
            return $url;
        }
        $own = array_filter([parse_url((string) config('app.url'), PHP_URL_HOST), request()?->getHost()]);
        $local = preg_match('/\.(test|local|localhost)$|^localhost$|^127\.0\.0\.1$/', $parts['host']);
        if (! in_array($parts['host'], $own, true) && ! $local) {
            return $url;
        }

        return ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '') . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
    }
}
