<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

class BackupDecryptCommand extends Command
{
    protected $signature = 'backup:decrypt {input : .enc file} {output : where to write the decrypted file}';
    protected $description = 'M050: decrypt a backup artifact for a manual restore (uses BACKUP_KEY)';

    public function handle(BackupService $backups): int
    {
        $backups->decrypt($this->argument('input'), $this->argument('output'));
        $this->info('Decrypted and authenticated: ' . $this->argument('output'));
        $this->line('Database: gunzip it, then: mysql --defaults-extra-file=~/.my.cnf <database> < database.sql');
        $this->line('Files:    tar -xzf files.tar.gz -C /path/to/app');

        return self::SUCCESS;
    }
}
