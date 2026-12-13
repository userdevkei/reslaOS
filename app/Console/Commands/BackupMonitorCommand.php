<?php

namespace App\Console\Commands;

use App\Models\BackupRun;
use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

class BackupMonitorCommand extends Command
{
    protected $signature = 'backup:monitor {--verify : also re-check fingerprints of every kept backup}';
    protected $description = 'M050: check RPO, restore-test cadence and disk space; open or resolve incidents';

    public function handle(BackupService $backups): int
    {
        if ($this->option('verify')) {
            BackupRun::where('status', 'succeeded')->whereNull('purged_at')->each(fn ($r) => $this->line("{$r->number}: " . $backups->verify($r)));
        }
        $new = $backups->monitor();
        $this->info(count($new) . ' new incident(s).');

        return self::SUCCESS;
    }
}
