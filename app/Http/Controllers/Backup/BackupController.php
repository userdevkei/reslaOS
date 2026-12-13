<?php

namespace App\Http\Controllers\Backup;

use App\Http\Controllers\Controller;
use App\Jobs\RunBackup;
use App\Models\BackupIncident;
use App\Models\BackupRun;
use App\Models\RestoreTest;
use App\Services\Backup\BackupService;
use App\Services\Files\EvidenceService;
use App\Services\Numbering\DocumentNumber;
use App\Services\Settings\SettingsService;
use App\Support\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M050: status, history, restore tests, incidents, settings, recovery runbook. Backups are never downloadable from the web. */
class BackupController extends Controller
{
    public function __construct(private BackupService $backups) {}

    public function index(): View
    {
        return view('backups.index', ['status' => $this->backups->status(), 'runs' => BackupRun::latest('started_at')->limit(60)->get(),
            'tests' => RestoreTest::with(['backup:id,number', 'performer'])->latest('started_at')->limit(30)->get(),
            'incidents' => BackupIncident::orderByRaw("status = 'open' DESC")->latest()->limit(40)->get(),
            'settings' => app(SettingsService::class)->group('backups'),
            'usable' => BackupRun::where('status', 'succeeded')->whereNull('purged_at')->latest('started_at')->limit(30)->get()]);
    }

    public function run(Request $request): RedirectResponse
    {
        $scope = $request->validate(['scope' => ['required', Rule::in(['database', 'files', 'full'])]])['scope'];
        RunBackup::dispatch('backup', $scope, $request->user()->id);

        return back()->with('status', 'Backup queued. You will be notified when it finishes.');
    }

    public function test(Request $request, BackupRun $run): RedirectResponse
    {
        abort_unless($run->isUsable() && in_array($run->scope, ['database', 'full', 'files'], true), 422);
        RunBackup::dispatch('restore_test', $run->id, $request->user()->id);

        return back()->with('status', "Restore test of {$run->number} queued.");
    }

    public function verify(BackupRun $run): RedirectResponse
    {
        return back()->with('status', "{$run->number}: integrity " . $this->backups->verify($run) . '.');
    }

    /** A full restore done by hand (e.g. to a spare server): the evidence of it. */
    public function manualTest(Request $request, EvidenceService $evidence): RedirectResponse
    {
        $d = $request->validate(['backup_run_id' => ['nullable', Rule::exists('backup_runs', 'id')], 'target' => ['required', 'string', 'max:120'],
            'minutes' => ['required', 'integer', 'between:1,10080'], 'status' => ['required', Rule::in(['passed', 'failed'])], 'notes' => ['required', 'string', 'max:4000'],
            'file' => ['nullable', 'file', 'max:15360', 'mimes:pdf,png,jpg,jpeg,txt,log']]);
        $t = RestoreTest::create(['number' => DocumentNumber::next('RST'), 'backup_run_id' => $d['backup_run_id'] ?? null, 'method' => 'manual', 'target' => $d['target'],
            'status' => $d['status'], 'started_at' => now()->subMinutes((int) $d['minutes']), 'finished_at' => now(), 'duration_seconds' => (int) $d['minutes'] * 60,
            'checks' => [['Recorded by ' . $request->user()->name, $d['status'] === 'passed', null], ['Restore time within RTO', (int) $d['minutes'] * 60 <= (int) setting('backups.rto_hours', 4) * 3600, null]],
            'notes' => $d['notes'], 'performed_by' => $request->user()->id]);
        if ($request->file('file')) {
            $t->forceFill(['evidence_file_id' => $evidence->store($request->file('file'), 'restore_test', $t, $request->user())->id])->save();
        }
        $d['status'] === 'passed'
            ? $this->backups->resolve(['restore_failed', 'restore_overdue'], "Manual restore test {$t->number} passed.", $request->user())
            : $this->backups->incident('restore_failed', 'critical', "Manual restore test {$t->number} failed", $d['notes']);

        return back()->with('status', "Restore test {$t->number} recorded.");
    }

    public function testShow(RestoreTest $test): View
    {
        return view('backups.test', ['test' => $test->load(['backup', 'performer', 'evidence'])]);
    }

    public function testFile(Request $request, RestoreTest $test, EvidenceService $evidence)
    {
        abort_unless($test->evidence, 404);

        return $evidence->response($request, $test->evidence);
    }

    public function resolve(Request $request, BackupIncident $incident): RedirectResponse
    {
        $incident->update(['status' => 'resolved', 'resolution' => $request->validate(['resolution' => ['required', 'string', 'max:2000']])['resolution'],
            'resolved_by' => $request->user()->id, 'resolved_at' => now()]);

        return back()->with('status', "Incident {$incident->number} resolved.");
    }

    public function settings(Request $request, SettingsService $settings): RedirectResponse
    {
        $d = $request->validate(['daily_at' => ['required', 'date_format:H:i'], 'scope' => ['required', Rule::in(['database', 'files', 'full'])],
            'keep_daily' => ['required', 'integer', 'between:1,60'], 'keep_weekly' => ['required', 'integer', 'between:0,52'], 'keep_monthly' => ['required', 'integer', 'between:0,60'],
            'rpo_hours' => ['required', 'integer', 'between:1,720'], 'rto_hours' => ['required', 'integer', 'between:1,168'], 'restore_test_days' => ['required', 'integer', 'between:1,365'],
            'min_free_gb' => ['required', 'integer', 'between:1,10000'], 'runbook' => ['nullable', 'string', 'max:20000']]);
        $settings->set('backups', $d + ['enabled' => $request->boolean('enabled'), 'encrypt' => $request->boolean('encrypt')], $request->user()->id);

        return back()->with('status', 'Backup settings saved.' . ($request->boolean('encrypt') ? '' : ' Warning: backups will be stored unencrypted.'));
    }

    public function runbook(Request $request)
    {
        $data = ['status' => $this->backups->status(), 'settings' => app(SettingsService::class)->group('backups'), 'db' => config('database.connections.' . config('database.default') . '.database')];

        return $request->query('pdf') ? Pdf::stream('backups.runbook-pdf', $data, 'recovery-runbook.pdf', ['title' => 'Recovery runbook']) : view('backups.runbook', $data);
    }
}
