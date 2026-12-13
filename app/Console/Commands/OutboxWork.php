<?php

namespace App\Console\Commands;

use App\Services\Workflow\EventBus;
use Illuminate\Console\Command;

class OutboxWork extends Command
{
    protected $signature = 'outbox:work {--batch= : Events per run} {--loop : Keep running (for a supervised worker)}';

    protected $description = 'Deliver pending outbox events to their handlers (retries with back-off, dead letters)';

    public function handle(EventBus $bus): int
    {
        $batch = (int) ($this->option('batch') ?: config('events.batch', 100));

        do {
            $s = $bus->process($batch);
            if ($s['processed'] || ! $this->option('loop')) {
                $this->line(sprintf('Processed %d: %d delivered, %d retrying, %d dead.', $s['processed'], $s['done'], $s['failed'], $s['dead']));
            }
            if ($this->option('loop') && ! $s['processed']) {
                sleep(5);
            }
        } while ($this->option('loop'));

        return self::SUCCESS;
    }
}
