<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    private const FILTERS = ['q', 'event', 'user', 'subject', 'from', 'to'];

    public function index(): View
    {
        return view('audit.index', [
            'events'   => AuditLog::eventOptions(),
            'users'    => User::withTrashed()->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'email']),
            'subjects' => AuditLog::query()->whereNotNull('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type'),
        ]);
    }

    /** DataTables server-side endpoint. Filter form values arrive alongside the DataTables params. */
    public function data(Request $request): JsonResponse
    {
        $filters      = $this->validatedFilters($request);
        $filters['q'] = null; // the DataTables search box is applied by DataTable::respond

        return DataTable::respond($request, $this->query($filters), [
            'when'        => ['order' => 'seq'],
            'user'        => ['search' => ['causer_name', 'causer_email'], 'order' => 'causer_name'],
            'event'       => ['order' => 'event'],
            'description' => ['search' => ['description'], 'order' => 'description'],
            'record'      => [
                'search' => fn ($w, string $like, string $term) => $w->orWhere('subject_label', 'like', $like)
                    ->orWhere('subject_id', $term)
                    ->orWhere('request_id', $term),
                'order'  => 'subject_type',
            ],
            'ip'          => ['search' => ['ip_address'], 'order' => 'ip_address'],
        ], fn (AuditLog $log) => [
            'when'        => e(local_datetime($log->created_at)),
            'user'        => $log->causer_name
                ? '<div class="strong">' . e($log->causer_name) . '</div><div class="muted small">' . e($log->causer_email) . '</div>'
                : '<span class="muted">System</span>',
            'event'       => '<span class="badge badge-' . e($log->event_tone) . '">' . e($log->event_label) . '</span>',
            'description' => e($log->description),
            'record'      => $log->subject_type
                ? '<div class="small strong">' . e($log->subject_name) . '</div><div class="muted small">' . e($log->subject_label ?? $log->subject_id) . '</div>'
                : '<span class="muted">—</span>',
            'ip'          => '<span class="mono">' . e($log->ip_address ?? '—') . '</span>',
            'actions'     => '<a href="' . e(route('audit.show', $log)) . '" class="btn btn-secondary btn-sm">View</a>',
        ], fn ($q) => $q->orderByDesc('seq'));
    }

    public function show(AuditLog $auditLog): View
    {
        $previous = url()->previous();
        $back = str_starts_with($previous, route('audit.index')) && ! str_contains($previous, '/export')
            ? $previous
            : route('audit.index');

        return view('audit.show', ['log' => $auditLog, 'back' => $back]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request);
        $query   = $this->query($filters);
        $count   = (clone $query)->count();

        audit('export', "Exported {$count} audit log entries (CSV)", ['type' => 'audit_logs', 'label' => 'Audit logs'], meta: [
            'format'  => 'csv',
            'rows'    => $count,
            'filters' => array_filter($filters, fn ($v) => $v !== null && $v !== ''),
        ]);

        $tz       = setting('preferences.timezone');
        $filename = 'audit-logs-' . now($tz)->format('Ymd-His') . '.csv';

        $wm = $request->attributes->get('export_watermark');   // X-20

        return response()->streamDownload(function () use ($query, $wm) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows accents/symbols correctly
            if ($wm) {
                $this->csvRow($out, [$wm]);
            }

            $this->csvRow($out, ['Seq', 'When', 'User', 'Email', 'Event', 'Description', 'Record type', 'Record ID', 'Record', 'Changed fields', 'Before', 'After', 'IP address', 'Channel', 'Request ID', 'Hash']);

            foreach ($query->lazyByIdDesc(1000, 'seq') as $log) {
                $this->csvRow($out, [
                    $log->seq,
                    local_datetime($log->created_at),
                    $log->causer_name ?? 'System',
                    $log->causer_email,
                    $log->event_label,
                    $log->description,
                    $log->subject_name,
                    $log->subject_id,
                    $log->subject_label,
                    implode(', ', $log->changedFields()),
                    $log->old_values ? json_encode($log->old_values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                    $log->new_values ? json_encode($log->new_values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                    $log->ip_address,
                    $log->channel,
                    $log->request_id,
                    $log->hash,
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ------------------------------------------------------------------ */

    private function validatedFilters(Request $request): array
    {
        $request->validate([
            'q'       => ['nullable', 'string', 'max:100'],
            'event'   => ['nullable', 'string', 'max:40'],
            'user'    => ['nullable', 'string', 'max:12'],
            'subject' => ['nullable', 'string', 'max:120'],
            'from'    => ['nullable', 'date_format:Y-m-d'],
            'to'      => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return array_merge(array_fill_keys(self::FILTERS, null), $request->only(self::FILTERS));
    }

    private function query(array $f): Builder
    {
        $tz    = setting('preferences.timezone');
        $query = AuditLog::query();

        if (filled($f['q'])) {
            $term = '%' . addcslashes(trim($f['q']), '%_\\') . '%';
            $query->where(fn (Builder $w) => $w
                ->where('description', 'like', $term)
                ->orWhere('subject_label', 'like', $term)
                ->orWhere('causer_name', 'like', $term)
                ->orWhere('causer_email', 'like', $term)
                ->orWhere('subject_id', trim($f['q']))
                ->orWhere('request_id', trim($f['q'])));
        }

        if (filled($f['event']))   $query->where('event', $f['event']);
        if (filled($f['user']))    $query->where('causer_id', $f['user']);
        if (filled($f['subject'])) $query->where('subject_type', $f['subject']);

        // Dates are picked in local time; stored in UTC.
        if (filled($f['from'])) {
            $query->where('created_at', '>=', Carbon::createFromFormat('Y-m-d', $f['from'], $tz)->startOfDay()->utc()->format('Y-m-d H:i:s.u'));
        }
        if (filled($f['to'])) {
            $query->where('created_at', '<=', Carbon::createFromFormat('Y-m-d', $f['to'], $tz)->endOfDay()->utc()->format('Y-m-d H:i:s.u'));
        }

        return $query;
    }

    /** fputcsv with explicit escape (PHP 8.4+ deprecates the default) and formula-injection guard. */
    private function csvRow($handle, array $values): void
    {
        $values = array_map(function ($value) {
            $value = (string) ($value ?? '');
            return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
        }, $values);

        fputcsv($handle, $values, ',', '"', '');
    }
}
