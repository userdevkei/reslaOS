<?php

namespace App\Console\Commands;

use App\Models\ServiceJobTimeLog;
use App\Services\Workshop\WorkshopService;
use Illuminate\Console\Command;

/** M018: next-service reminders; clocks left running overnight are closed at 12 h and flagged. */
class WorkshopHousekeeping extends Command
{
    protected $signature = 'workshop:housekeeping';

    protected $description = 'Service-due reminders and stale clock-ons';

    public function handle(WorkshopService $workshop): int
    {
        $n = $workshop->reminders();
        $stale = 0;
        foreach (ServiceJobTimeLog::whereNull('ended_at')->where('started_at', '<', now()->subHours(12))->get() as $l) {
            $l->forceFill(['ended_at' => $l->started_at->copy()->addHours(12), 'minutes' => 720, 'notes' => 'Closed automatically after 12 h — check the hours'])->save();
            $stale++;
        }
        $this->info("{$n} service reminder(s); {$stale} stale clock-on(s) closed.");

        return self::SUCCESS;
    }
}
