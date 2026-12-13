<?php

namespace App\Console\Commands;

use App\Services\Access\AccessReviewService;
use App\Services\Access\BreakGlassService;
use App\Services\Stock\StockHoldService;
use Illuminate\Console\Command;

/**
 * V4 control checks:
 *  break-glass    — emergency-access sessions not reviewed by the end of the next working day escalate (X-05)
 *  holds          — stock holds past their review date → urgent task to the owner (FR-12)
 *  access-review  — users due for their periodic access review → task for reviewers (NF-04)
 */
class ControlsHousekeeping extends Command
{
    protected $signature = 'controls:housekeeping {check : break-glass|holds|access-review}';

    protected $description = 'Break-glass review deadlines, overdue stock holds, periodic access review reminders';

    public function handle(BreakGlassService $bg, StockHoldService $holds, AccessReviewService $reviews): int
    {
        $n = match ($this->argument('check')) {
            'break-glass'   => $bg->escalateOverdue(),
            'holds'         => $holds->escalateOverdue(),
            'access-review' => $reviews->remindDue(),
            default         => -1,
        };
        if ($n < 0) {
            $this->error('Unknown check.');

            return self::INVALID;
        }
        $this->info("{$n} item(s) actioned.");

        return self::SUCCESS;
    }
}
