<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class BackupKeyCommand extends Command
{
    protected $signature = 'backup:key';
    protected $description = 'M050: generate a backup encryption key (put it in .env as BACKUP_KEY and store a copy OFF this server)';

    public function handle(): int
    {
        $this->line('BACKUP_KEY=base64:' . base64_encode(random_bytes(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES)));
        $this->warn('Store this key in the password manager or a sealed envelope. Without it no encrypted backup can be restored.');
        $this->warn('Changing the key later does not re-encrypt old backups — keep old keys until those backups expire.');

        return self::SUCCESS;
    }
}
