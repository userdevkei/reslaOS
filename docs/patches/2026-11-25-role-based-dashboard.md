# Patch 17 — Role-based dashboard (Owner command centre, KPI Handbook §3–4)

Extract over Patch 16. Install: `php artisan access:sync && php artisan optimize:clear`

## What each user sees
1. **My work** (everyone): open tasks, overdue, approvals waiting for them, the task list, plus the queues of their role:
   technician → my jobs · service advisor → my customers' vehicles · sales → my follow-ups and my quotes expiring in 3 days ·
   line manager / HR → leave to decide · staff linked to an employee record → My HR.
2. **Needs attention**: every visible KPI over its alert threshold, with its owner.
3. **Command centre**: the ten Handbook areas (Sales, Profit, Cash, Stock, Sourcing, Delivery, Workshop, People, Customer,
   System), each headed by the owner's question. A tile shows only if the user holds its permission, so roles get their
   slice automatically — e.g. Cashier: Cash; Technician: Workshop; HR officer: People; Administrator/owner: all ten.
   Tiles click through to the list behind the number.
4. Administrators: recent activity and the setup checklist (until complete).

## KPI governance
53 KPIs in `config/dashboard.php`, each with definition, formula, source tables, owner, target, alert threshold, drill-down.
Formulas live only in `App\Services\Dashboard\KpiService` (one place). Values are cached 5 minutes per branch; the header shows
"As at hh:mm" and a refresh link. A KPI that fails to compute shows "—" and is logged; it never breaks the page.
Dashboard → **KPI definitions** lists them all; holders of `dashboard.kpis` (owner) set targets and alert thresholds there.
Tile colour: red over the alert, amber within 10 % of it, green inside it, grey when no alert is set.

## Branch scope
Users whose roles are all assigned to specific branches only see (and can only pick) those branches. Users with any
company-wide role can pick "All branches". Customer and System figures are company-wide.

## Fix included
The Patch 14 workshop inspection checklist used the CSS class `.checklist`, which the dashboard setup checklist also uses;
renamed to `.inspect-list`.

## Limits
Read models are live queries (fine at current volumes). The cache key carries no tenant prefix yet — add it with multi-tenancy.
