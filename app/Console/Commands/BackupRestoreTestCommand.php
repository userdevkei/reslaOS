<?php

namespace App\Console\Commands;

use App\Models\BackupRun;
use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

class BackupRestoreTestCommand extends Command
{
    protected $signature = 'backup:restore-test {number? : backup number (default: newest database backup)}';
    protected $description = 'M050: restore a backup into a scratch database, check it, drop it';

    public function handle(BackupService $backups): int
    {
        $run = $this->argument('number')
            ? BackupRun::where('number', $this->argument('number'))->firstOrFail()
            : BackupRun::where('status', 'succeeded')->whereNull('purged_at')->whereIn('scope', ['database', 'full'])->latest('started_at')->first();
        if (! $run) {
            $this->error('No backup to test.');

            return self::FAILURE;
        }
        $t = $backups->restoreTest($run);
        foreach ($t->checks ?? [] as [$label, $ok, $note]) {
            $this->line(($ok ? '  ✔ ' : '  ✘ ') . $label . ($note ? " — {$note}" : ''));
        }
        $this->{$t->status === 'passed' ? 'info' : 'error'}("{$t->number} {$t->status} in " . gmdate('H:i:s', (int) $t->duration_seconds));

        return $t->status === 'passed' ? self::SUCCESS : self::FAILURE;
    }
}
