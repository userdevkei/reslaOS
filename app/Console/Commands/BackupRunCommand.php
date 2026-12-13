<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

class BackupRunCommand extends Command
{
    protected $signature = 'backup:run {--scope= : database | files | full (default: setting)} {--manual}';
    protected $description = 'M050: take an encrypted backup of the database and /files';

    public function handle(BackupService $backups): int
    {
        if (! $this->option('manual') && ! setting('backups.enabled', true)) {
            $this->warn('Scheduled backups are switched off in settings.');

            return self::SUCCESS;
        }
        $run = $backups->run($this->option('scope') ?: (string) setting('backups.scope', 'full'), $this->option('manual') ? 'manual' : 'schedule');
        $this->{$run->status === 'succeeded' ? 'info' : 'error'}("{$run->number} {$run->status}" . ($run->error ? ': ' . $run->error : ' — ' . \App\Models\BackupRun::bytes($run->size_bytes)));

        return $run->status === 'succeeded' ? self::SUCCESS : self::FAILURE;
    }
}
