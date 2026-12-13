<?php

namespace App\Console\Commands;

use App\Models\CommChannel;
use App\Services\Comms\MailboxSync;
use Illuminate\Console\Command;

/** M016: copy new inbox/sent mail of employees' company mailboxes into the customer threads. */
class SyncMailboxes extends Command
{
    protected $signature = 'comms:sync-mailboxes {--address= : Sync one mailbox only}';

    protected $description = 'Pull new customer email from employees\' company mailboxes into the customer threads';

    public function handle(MailboxSync $sync): int
    {
        if ($address = $this->option('address')) {
            $mb = CommChannel::where('kind', 'mailbox')->where('address', strtolower($address))->first();
            if (! $mb) {
                $this->error("No company mailbox {$address}.");

                return self::FAILURE;
            }
            $n = $sync->sync($mb);
            $mb->refresh();
            $mb->last_error ? $this->error($mb->last_error) : $this->info("{$mb->address}: {$n} message(s) captured.");

            return $mb->last_error ? self::FAILURE : self::SUCCESS;
        }
        [$boxes, $msgs] = $sync->syncAll();
        $this->info("{$boxes} mailbox(es), {$msgs} message(s) captured.");

        return self::SUCCESS;
    }
}
