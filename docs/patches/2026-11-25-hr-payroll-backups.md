# Patch 5 — M019 HR, M021 Payroll, M050 Backups (2026-11-25)

Scope decision: M019 was built as a complete HR module and absorbs M021 Payroll, per the client spec's split
(M019 employee master + lifecycle, M021 payroll). Performance reviews, contribution and rewards stay in
M079–M081 (Phase 5). Leave and attendance live in M019 (the spec's HR Officer role runs them; no other module owns them).

## Install
```bash
php artisan migrate                       # tenant migration 2026_11_25_000100 (seeds statutory tables, pay items, leave types, skills)
php artisan access:sync                   # permission groups hr, leave, payroll, backups; roles HR officer, Payroll officer, Line manager
php artisan hr:housekeeping holidays      # Kenya fixed public holidays for this year and next (add Eid when gazetted)
php artisan backup:key                    # prints BACKUP_KEY=base64:… → .env, and a copy OFF the server
php artisan optimize:clear && php artisan queue:restart
php artisan backup:run --manual           # first backup; then php artisan backup:restore-test
```
Server needs `mysqldump`, `mysql` and `tar` on PATH (override with BACKUP_MYSQLDUMP / BACKUP_MYSQL / BACKUP_TAR),
PHP `sodium` (bundled), and for automated restore tests a DB user allowed to CREATE/DROP the scratch database
`<db>_restore_test` (or set BACKUP_RESTORE_DB). Optional: BACKUP_PATH (default storage/app/backups — use a separate disk).

New .env keys: `BACKUP_KEY`, optionally `BACKUP_PATH`, `BACKUP_RESTORE_DB`, `BACKUP_MYSQLDUMP`, `BACKUP_MYSQL`, `BACKUP_TAR`.

## Scheduler (routes/console.php)
| Command | When | Purpose |
|---|---|---|
| hr:housekeeping events | daily 00:30 | apply approved HR events on their effective date (exit disables login) |
| hr:housekeeping accrue | 1st of month 00:40 | annual leave accrual (21/12 per month); annual grants (sick, compassionate) |
| hr:housekeeping carry | 1 Jan 00:50 | carry unused leave forward up to each type's limit |
| hr:housekeeping holidays | 1 Dec 01:00 | next year's fixed holidays (Sunday → Monday substitute) |
| hr:housekeeping reminders | daily 06:20 | probation ending, contract ending, documents expiring → HR tasks |
| backup:run | daily (setting, default 01:30) | encrypted database + /files backup, then retention prune |
| backup:monitor | hourly :17 | RPO breach, restore test overdue, low disk, stuck runs → incidents |
| backup:monitor --verify | daily 04:10 | re-hash every kept backup |
| backup:restore-test | Sunday 03:00 | restore newest backup into a scratch DB, check, drop |

## M019 HR
- Employee master: personal, employment, statutory numbers, pay; ID and bank account numbers encrypted at rest; salary,
  ID, DOB, bank, M-Pesa redacted in the audit log; visible only with `hr.sensitive`.
- One login per employee (`employees.user_id` unique). Exit → login disabled, sessions ended, recurring pay stops, offboarding task.
- Lifecycle events (workflow `employee_event`): confirmation, probation extension, transfer, promotion, salary change,
  contract renewal, suspension, reinstatement, notice, exit. Approval limit on `hr.approve` = new basic salary.
  Position/salary/branch/supervisor cannot be edited directly — only through an approved event.
- Bank/M-Pesa changes: change request decided by a second person (maker-checker) — payroll-diversion control.
- Documents (FND-05 evidence, SHA-256), confidential types restricted; expiry reminders. Skills/licences with expiry; skills matrix.
- Leave: append-only ledger; working days exclude weekends + public holidays; maternity/paternity/pre-adoptive in calendar days.
  Employment Act 2007 minimums seeded. Requests go to the employee's supervisor (task assigned to that person) or HR.
  Approved leave marks the attendance register; unpaid / half-pay leave flows into payroll.
- Attendance: daily register, Excel template/import (all-or-nothing), overtime normal (1.5×) and rest/holiday (2×).
- Self-service "My HR": record, leave balances and requests, payslips (PDF), P9 per year.

## M021 Payroll
- Statutory tables are effective-dated rows (Payroll setup). Seeded as at Nov 2026:
  PAYE monthly bands 24,000@10%, 8,333@25%, 467,667@30%, 300,000@32.5%, rest@35%; personal relief 2,400;
  insurance relief 15% ≤ 5,000; pension cap 30,000 (incl. NSSF); mortgage 30,000; PRMF 15,000; disability 150,000;
  SHIF 2.75% (min 300) and AHL 1.5% deductible before tax (Tax Laws (Amendment) Act 2024);
  NSSF Year 4 from Feb 2026: LEL 9,000 / UEL 108,000, 6% + 6% (Year 3 row kept for Jan 2026); NITA 50.
  Treasury's proposed PAYE band change (0% to 30,000) was not enacted as of this patch — add a new PAYE row when it is.
- Verified: KES 100,000 → PAYE 19,308.35, net 70,441.65; KES 30,000 → PAYE 731.25 (matches published examples).
- Run workflow: draft → pending (approval on total net; levels in config/hr.php; preparer cannot approve) → approved
  (payslips SHA-256 sealed, attendance locked) → paid (different person from approver; loans run down, M024 commissions
  settled, payslips emailed as PDFs protected with the employee's KRA PIN). Reject returns to draft; reopen unlocks.
- Submission is refused when inputs/pay items/leave/attendance changed after the last calculation, and while any
  payslip takes home less than one third of pay (Employment Act s.19(3)).
- Pro-rating by calendar days for joiners/leavers; supplementary runs tax the extra on the combined month.
- Outputs: payslips (single/all PDF), register, third-party deductions, bank transfer and M-Pesa B2C files,
  P10 / NSSF / SHIF / AHL worksheets (paste into the portal's current template), journal summary, P9A.

## M050 Backups (local disk)
- mysqldump --single-transaction (routines, triggers, events) → gzip → libsodium secretstream (XChaCha20-Poly1305,
  1 MiB authenticated chunks); /files as tar.gz, same encryption. SHA-256 per artifact; files chmod 0400.
- Retention: grandfather-father-son (keep N daily, newest per week, newest per month).
- Automated restore test: integrity → decrypt → load into scratch DB → tables, row counts, triggers, key tables → drop;
  duration compared with RTO. Manual restore tests recordable with evidence.
- Incidents open once per condition and auto-resolve; alerts to backups.manage / backups.test.
- Runbook page + PDF with system-specific steps and site notes. Backups are never downloadable via the web.
- Off-site copy is NOT included (local disk only, per decision). Add S3/SFTP sync before go-live.

## Permissions to assign
hr.view, hr.manage, hr.sensitive, hr.approve (limit), hr.link_users, hr.settings, hr.leave.approve_team, hr.leave.approve,
hr.leave.manage, hr.attendance, payroll.view, payroll.prepare, payroll.approve (limit), payroll.pay, payroll.payslips,
payroll.settings, backups.view, backups.run, backups.test, backups.manage.
Keep payroll.prepare, payroll.approve and payroll.pay with three different people.
