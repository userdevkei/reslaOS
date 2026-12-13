<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Backup\BackupService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** M050: backup or restore test started from the screen (runs on the queue, not in the web request). */
class RunBackup implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 7200;
    public int $uniqueFor = 7200;

    public function __construct(public string $action, public ?string $arg, public ?string $userId) {}

    public function uniqueId(): string
    {
        return 'backup';
    }

    public function handle(BackupService $backups): void
    {
        $by = $this->userId ? User::find($this->userId) : null;
        if ($this->action === 'backup') {
            $run = $backups->run($this->arg ?: 'full', 'manual', $by);
            $by && \App\Services\Workflow\Flow::notify($by->id, "Backup {$run->number} {$run->status}", $run->error, route('backups.index'), $run->status === 'succeeded' ? 'success' : 'danger');
        } elseif ($this->action === 'restore_test' && ($run = \App\Models\BackupRun::find($this->arg))) {
            $t = $backups->restoreTest($run, $by);
            $by && \App\Services\Workflow\Flow::notify($by->id, "Restore test {$t->number} {$t->status}", null, route('backups.index'), $t->status === 'passed' ? 'success' : 'danger');
        }
    }
}
