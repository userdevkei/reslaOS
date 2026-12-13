<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 | Scheduler. One cron entry on the server runs it every minute:
 |   * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
 | (Laragon/Windows: run "php artisan schedule:work" in a terminal while developing.)
 |
 | Multi-tenancy: every job runs through tenants:run, i.e. once per active tenant that has the job's module
 | (config/tenancy.php → command_modules). Before tenancy is enabled tenants:run just runs the command once.
 */
Schedule::command('tenants:run', ['model:prune'])->dailyAt('01:30')->onOneServer();                      // integration logs, idempotency keys
Schedule::command('tenants:run', ['products:apply-supersessions'])->dailyAt('00:05')->onOneServer();      // M038 future-dated links
Schedule::command('tenants:run', ['stock:expire-reservations'])->everyFifteenMinutes()->onOneServer();      // give expired holds back
Schedule::command('tenants:run', ['stock:verify'])->dailyAt('02:15')->onOneServer();                       // ledger chain + balances check
Schedule::command('tenants:run', ['outbox:work'])->everyMinute()->withoutOverlapping(5)->onOneServer();      // FND-03 event delivery
Schedule::command('tenants:run', ['tasks:escalate'])->everyFifteenMinutes()->onOneServer();                // FND-03 SLA escalation
Schedule::command('tenants:run', ['suppliers:check-documents'])->dailyAt('06:10')->onOneServer();          // M006 document expiry
Schedule::command('tenants:run', ['evidence:verify --limit=500'])->dailyAt('03:20')->onOneServer();         // FND-05 fingerprint checks
Schedule::command('tenants:run', ['quotations:expire'])->dailyAt('00:20')->onOneServer();                   // M007 validity
Schedule::command('tenants:run', ['orders:allocate-backorders'])->everyFifteenMinutes()->withoutOverlapping()->onOneServer();   // M008 backorders
Schedule::command('tenants:run', ['crm:housekeeping leads'])->everyFifteenMinutes()->withoutOverlapping()->onOneServer();     // M012 first-contact SLA
Schedule::command('tenants:run', ['crm:housekeeping restock'])->hourly()->withoutOverlapping()->onOneServer();               // M027 back-in-stock call-backs
Schedule::command('tenants:run', ['crm:housekeeping oem'])->dailyAt('07:40')->onOneServer();                                // M022 overdue distributor ETAs
Schedule::command('tenants:run', ['controls:housekeeping break-glass'])->everyThirtyMinutes()->onOneServer();               // X-05 review deadline
Schedule::command('tenants:run', ['controls:housekeeping holds'])->dailyAt('07:10')->onOneServer();                         // FR-12 overdue holds
Schedule::command('tenants:run', ['controls:housekeeping access-review'])->weeklyOn(1, '07:30')->onOneServer();             // NF-04 periodic review

// M019 HR
Schedule::command('tenants:run', ['hr:housekeeping events'])->dailyAt('00:30')->onOneServer();                                // approved events on their effective date
Schedule::command('tenants:run', ['hr:housekeeping accrue'])->monthlyOn(1, '00:40')->onOneServer();                            // leave accrual / annual grants
Schedule::command('tenants:run', ['hr:housekeeping carry'])->yearlyOn(1, 1, '00:50')->onOneServer();                           // carry unused leave forward
Schedule::command('tenants:run', ['hr:housekeeping holidays'])->yearlyOn(12, 1, '01:00')->onOneServer();                       // next year's fixed public holidays
Schedule::command('tenants:run', ['hr:housekeeping reminders'])->dailyAt('06:20')->onOneServer();                              // probation, contracts, expiring documents

// M050 backups — time comes from Administration → Backups (falls back to 01:30 before migrations run).
Schedule::command('tenants:run', ['backup:run'])->dailyAt((function () { try { return (string) setting('backups.daily_at', '01:30'); } catch (\Throwable) { return '01:30'; } })())   // landlord's time; every tenant backs up then
    ->withoutOverlapping(240)->onOneServer();
Schedule::command('tenants:run', ['backup:monitor'])->hourlyAt(17)->onOneServer();
Schedule::command('tenants:run', ['backup:monitor --verify'])->dailyAt('04:10')->onOneServer();
Schedule::command('tenants:run', ['backup:restore-test'])->weeklyOn(0, '03:00')->withoutOverlapping(240)->onOneServer();      // Sunday: automated restore into a scratch DB

// M009 / M010 / M015 finance
Schedule::command('tenants:run', ['finance:housekeeping mpesa'])->everyFiveMinutes()->withoutOverlapping()->onOneServer();      // paybill → receipts
Schedule::command('tenants:run', ['finance:housekeeping etims'])->hourlyAt(23)->onOneServer();                                  // re-send unsigned invoices
Schedule::command('tenants:run', ['finance:housekeeping collections'])->dailyAt('07:50')->onOneServer();                        // overdue tasks, promises
Schedule::command('tenants:run', ['finance:housekeeping bank'])->hourlyAt(41)->onOneServer();                                   // receipts posted after a statement import
Schedule::command('tenants:run', ['workshop:housekeeping'])->dailyAt('06:40')->onOneServer();                                    // service-due reminders, stale clocks
Schedule::command('tenants:run', ['comms:sync-mailboxes'])->everyFiveMinutes()->withoutOverlapping(15)->onOneServer();   // M016 staff mailbox capture
