<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Working-day arithmetic in the tenant time zone (Mon–Fri, public holidays skipped).
 * Used for review deadlines such as X-05 "reviewed within one working day".
 */
final class WorkingDays
{
    /** End (23:59:59 local) of the first working day after $from, returned in UTC. */
    public static function nextEndOfDay(Carbon $from, int $days = 1): Carbon
    {
        try {
            $tz = (string) (setting('preferences')['timezone'] ?? 'Africa/Nairobi');
        } catch (\Throwable) {
            $tz = 'Africa/Nairobi';
        }
        $day  = $from->copy()->setTimezone($tz)->startOfDay();
        $left = max(1, $days);
        while ($left > 0) {
            $day->addDay();
            if (self::isWorkingDay($day)) {
                $left--;
            }
        }

        return $day->endOfDay()->setTimezone('UTC');
    }

    public static function isWorkingDay(Carbon $day): bool
    {
        if ($day->isWeekend()) {
            return false;
        }
        static $holidays = null;
        if ($holidays === null) {
            try {
                $holidays = Schema::hasTable('public_holidays') ? DB::table('public_holidays')->pluck('date')->map(fn ($d) => substr((string) $d, 0, 10))->flip()->all() : [];
            } catch (\Throwable) {
                $holidays = [];
            }
        }

        return ! isset($holidays[$day->toDateString()]);
    }
}
