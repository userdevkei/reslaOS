<?php

namespace App\Console\Commands;

use App\Services\Hr\EmployeeService;
use App\Services\Hr\LeaveService;
use Illuminate\Console\Command;

class HrHousekeeping extends Command
{
    protected $signature = 'hr:housekeeping {job : events | reminders | accrue | carry | holidays} {--period= : YYYY-MM for accrue} {--year= : for carry / holidays}';
    protected $description = 'M019: apply due lifecycle events, reminders, leave accrual, carry-forward, public holidays';

    public function handle(EmployeeService $employees, LeaveService $leave): int
    {
        $n = match ($this->argument('job')) {
            'events'    => $employees->applyDue(),
            'reminders' => $employees->reminders(),
            'accrue'    => $leave->accrue($this->option('period') ?: now()->format('Y-m')),
            'carry'     => $leave->carryForward((int) ($this->option('year') ?: now()->year - 1)),
            'holidays'  => $leave->seedHolidays((int) ($this->option('year') ?: now()->year)) + ($this->option('year') ? 0 : $leave->seedHolidays(now()->year + 1)),
            default     => null,
        };
        if ($n === null) {
            $this->error('Unknown job.');

            return self::FAILURE;
        }
        $this->info("{$this->argument('job')}: {$n}");

        return self::SUCCESS;
    }
}
