# Patch 24 — V4 Foundation (1 of 3): access, branch scope, emergency access, export controls

Install (after Patch 23):
```
php artisan migrate
php artisan access:sync
php artisan optimize:clear
```

## Fixed
- **Receipts & collections permissions never existed.** `config/permissions.php` had two groups keyed `payments`; PHP kept
  the last one, so `payments.view/receive/reverse` and `collections.view/manage` were never registered. Only super
  admins could open Receipts and Collections. The group is now `receipts`; `access:sync` registers the permissions.

## V4 role catalogue (RC-02)
`access:sync` creates the 18 V4 starter roles with permissions mapped from the V4 role matrix: Owner, Tenant administrator,
Branch manager, Sales manager, Sales representative, Parts and warehouse, Procurement officer, Finance officer,
Finance approver, Service advisor, Technician, Driver or rider, HR officer, Marketing officer, Partner or supplier,
Customer, Auditor (read-only), Platform operator. "Auditor" is renamed "Auditor (read-only)" (holders kept).
Polparts additions stay: Cashier, Payroll officer, Line manager, Workshop controller, Gate officer, Administrator.
Partner/supplier and Customer have no back-office permissions until the portals (E1.5) exist.
Finance officer drafts; Finance approver approves (maker-checker split, AT37).

## Branch data scope (BR22, ADR-01 — enforced in code because MySQL has no row-level security)
- Users → edit → **Branches**. Users see records of those branches plus company-wide (no-branch) records.
- Permission **data.all_branches** ("See records of every branch") lifts the limit. Given to Owner, Tenant admin,
  Procurement, Finance officer/approver, HR, Payroll, Marketing, Auditor, Platform operator, Administrator.
  Branch-bound: Branch manager, Sales manager/rep, Parts and warehouse, Service advisor, Technician, Driver, Cashier,
  Line manager, Workshop controller, Gate officer.
- Scoped records: quotations, sales orders, leads, lost sales, partner RFQs, vehicle deals, employees, leave, invoices,
  receipts, job cards, gate passes, gate movements, marketing plans. A record of another branch answers **404**, the same
  as a missing record (lists, DataTables, exports, links, API all filter the same way).
- Upgrade safety: every existing user is given every active branch, and custom roles get data.all_branches once.
  Narrow users afterwards. Logins created from an employee get that employee's branch.
- Unscoped by design: customers and vehicles (one golden record), products and stock, warehouses, the dashboard's
  company-wide figures, queue jobs and console commands, and the gate's "vehicle has an open job" check.

## Emergency access — break-glass (X-05)
Administration → Emergency access. Holders of `access.break_glass` (Tenant administrator) start a 15–240 minute session
with a reason and incident reference. During it they hold every permission and branch; a red banner shows on every page;
every audit entry carries the session id; holders of `access.review` (Owner) get a task to review it within one working
day (justified / not justified, note required if not). Sessions can be ended early, not extended.

## Personal-data export controls (X-20)
Staff directory, payroll bank/M-Pesa/register/deductions files, statutory returns (P10, NSSF, SHIF, AHL), bulk payslips,
party data export and audit-log export now ask **why** first (statutory, payment, audit, data-subject request,
management, other + description). The export is audited with purpose and parameters, and the file carries
"Exported by <name> · <time> · Purpose: …" (Excel header line, PDF footer and CONFIDENTIAL mark, CSV first line).
