<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * X-20 export controls. Routes that hand out personal data in bulk ask for a purpose first. The export is audited with
 * route, purpose and parameters, and the requester, time and purpose are printed on the file (SimpleSheet header line,
 * PDF watermark). Permission to the route is checked by its own `can:` middleware before this runs.
 */
class RequireExportPurpose
{
    public function handle(Request $request, Closure $next): Response
    {
        $purposes = config('access.export_purposes');
        $key = (string) $request->query('export_purpose', '');
        $detail = trim((string) $request->query('export_detail', ''));
        if (! isset($purposes[$key]) || ($key === 'other' && mb_strlen($detail) < 5)) {
            return response()->view('exports.purpose', ['purposes' => $purposes, 'params' => $request->except(['export_purpose', 'export_detail']),
                'action' => $request->url(), 'title' => $request->route()?->getName(), 'error' => $request->has('export_purpose')], 200);
        }
        $user = $request->user();
        $text = $purposes[$key] . ($detail !== '' ? ': ' . mb_substr($detail, 0, 120) : '');
        $request->attributes->set('export_watermark', "Exported by {$user->name} · " . now(setting('preferences.timezone') ?: config('app.timezone'))->format('d M Y H:i') . " · Purpose: {$text}");
        audit('export.personal_data', "{$user->name} exported " . ($request->route()?->getName() ?? $request->path()) . " — {$text}", null, [], [],
            ['purpose' => $key, 'detail' => $detail, 'params' => $request->except(['export_purpose', 'export_detail', '_token'])]);

        return $next($request);
    }
}
