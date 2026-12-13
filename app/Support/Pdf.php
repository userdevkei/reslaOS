<?php

namespace App\Support;

use App\Services\Files\FileServer;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;

/**
 * Every PDF in the system: Blade view → mPDF → streamed INLINE (the browser opens it in the tab the link opened,
 * use target="_blank"). Requires: composer require mpdf/mpdf
 *
 * mPDF supports tables, floats and basic CSS — not flexbox or grid — so PDF views use table layouts.
 *
 * Options: title, orientation (P|L), format (A4…), watermark (text), download (bool: attachment instead of inline),
 *          margins [top, right, bottom, left] in mm, footer (bool, default true).
 */
class Pdf
{
    public static function stream(string $view, array $data, string $filename, array $options = []): Response
    {
        $mpdf = static::make($options);
        $mpdf->WriteHTML(view($view, $data + ['pdf' => true])->render());

        $filename = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?: 'document.pdf';

        return new Response($mpdf->Output($filename, 'S'), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => (empty($options['download']) ? 'inline' : 'attachment') . '; filename="' . $filename . '"',
            'Cache-Control'       => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function make(array $options = []): Mpdf
    {
        $tmp = storage_path('app/mpdf');
        if (! is_dir($tmp)) {
            @mkdir($tmp, 0775, true);
        }
        [$top, $right, $bottom, $left] = $options['margins'] ?? [14, 12, 16, 12];

        $defaults = (new \Mpdf\Config\ConfigVariables())->getDefaults();
        $fonts    = (new \Mpdf\Config\FontVariables())->getDefaults();

        $mpdf = new Mpdf([
            'mode'          => 'utf-8',
            'format'        => $options['format'] ?? 'A4',
            'orientation'   => $options['orientation'] ?? 'P',
            'margin_top'    => $top,
            'margin_right'  => $right,
            'margin_bottom' => $bottom,
            'margin_left'   => $left,
            'margin_footer' => 6,
            'tempDir'       => $tmp,
            // Inter + JetBrains Mono (resources/fonts, SIL OFL). mPDF families have R/B/I/BI only, so weights are separate families.
            'fontDir'       => array_merge($defaults['fontDir'], [resource_path('fonts')]),
            'fontdata'      => $fonts['fontdata'] + [
                'inter'         => ['R' => 'Inter-Regular.ttf', 'B' => 'Inter-Bold.ttf'],
                'intermedium'   => ['R' => 'Inter-Medium.ttf', 'B' => 'Inter-SemiBold.ttf'],
                'intersemibold' => ['R' => 'Inter-SemiBold.ttf', 'B' => 'Inter-Bold.ttf'],
                'jetbrainsmono' => ['R' => 'JetBrainsMono-Regular.ttf', 'B' => 'JetBrainsMono-Bold.ttf'],
            ],
            'default_font'  => 'inter',
        ]);

        $system = (string) setting('branding.system_name', config('app.name'));
        $mpdf->SetTitle($options['title'] ?? $system);
        $mpdf->SetAuthor((string) (setting('organization.trading_name') ?: setting('organization.legal_name') ?: $system));
        $mpdf->SetCreator($system);

        // X-20: bulk personal-data exports carry requester, time and purpose (footer) and a diagonal mark.
        $wm = app()->runningInConsole() ? null : request()->attributes->get('export_watermark');
        if ($wm && empty($options['watermark'])) {
            $options['watermark'] = 'CONFIDENTIAL · ' . mb_strtoupper((string) auth()->user()?->name);
        }
        if (! empty($options['watermark'])) {
            $mpdf->SetWatermarkText($options['watermark'], 0.08);
            $mpdf->showWatermarkText = true;
        }
        if ($options['footer'] ?? true) {
            $mpdf->SetHTMLFooter('<table width="100%" style="font-family:inter;font-size:7pt;color:#8a8f98;border-top:0.2mm solid #e3e6ea"><tr>'
                . '<td>' . ($wm ? e($wm) : e($system) . ' · printed ' . e(now()->format('d M Y H:i')) . ' by ' . e(auth()->user()?->name ?? 'system')) . '</td>'
                . '<td align="right">Page {PAGENO} of {nbpg}</td></tr></table>');
        }

        return $mpdf;
    }

    /**
     * Local path of the full-colour document logo (Branding → "Colour logo for documents", else the light-background
     * logo, else the dark one). mPDF reads files directly — no HTTP round-trip to ourselves.
     * The image is re-encoded once with GD (cached by content hash): this drops PNG gamma/colour-profile chunks that
     * make logos look washed out in PDFs, and turns WebP into PNG (mPDF has no WebP support).
     */
    public static function logoPath(): ?string
    {
        $disk = Storage::disk(FileServer::DISK);
        foreach (['branding.logo_document', 'branding.logo_light', 'branding.logo_dark'] as $key) {
            $path = setting($key);
            if ($path && $disk->exists($path)) {
                return static::normalisedImage($disk->path($path));
            }
        }

        return null;
    }

    public static function normalisedImage(string $file): string
    {
        if (! function_exists('imagecreatefromstring')) {
            return $file;
        }
        $dir = storage_path('app/mpdf');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $target = $dir . '/logo-' . md5_file($file) . '.png';
        if (is_file($target)) {
            return $target;
        }

        $src = @imagecreatefromstring((string) file_get_contents($file));
        if (! $src) {
            return $file;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $out = imagecreatetruecolor($w, $h);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 255, 255, 255, 127));
        imagecopy($out, $src, 0, 0, 0, 0, $w, $h);
        imagepng($out, $target, 6);
        imagedestroy($src);
        imagedestroy($out);

        return $target;
    }

    /** Brand colour for document accents (Settings → Branding → primary colour). */
    public static function brandColor(): string
    {
        $c = (string) setting('branding.primary_color', '#0f4c81');

        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : '#0f4c81';
    }
}
