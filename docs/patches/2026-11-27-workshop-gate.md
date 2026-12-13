# Patch 14 — M018 Workshop bay management · M017 Gate tracking / chain of custody

Extract over Patch 13. Install:
`php artisan migrate && php artisan access:sync && php artisan optimize:clear && php artisan queue:restart`
Then: Workshop → Bays (add bays per branch); give staff the new roles (Service advisor, Technician, Workshop controller, Gate officer).
Optional `.env`: `WORKSHOP_LABOUR_RATE=3500` (KES/hour excl. VAT). Checklists, next-service interval and pass validity: `config/workshop.php`.

## Job card lifecycle (workflow `service_job`)
Booked → **Check in** (odometer, fuel, arrival checklist, damage notes, photos, driver signature — also writes the gate IN
movement) → estimate lines → **Estimate ready — ask customer** (task to the advisor) → **record the customer's answer**
(lines ticked = authorised, unticked = declined and kept as recommendations; method, name, reference, evidence file or on-screen
signature) → parts held in stores automatically (shortages → task to `workshop.parts`) → assign bay + lead technician →
**Start** → clocking on/off, findings, **variations** (added lines during work need their own customer approval) → stores
**issues** parts (stock move type `workshop`) → **To quality check** (blocked while a variation is unapproved, a part is not issued
or anyone is clocked on) → **QC** by someone other than the lead technician (any Fail item fails it) → pass invoices the
authorised work (labour = authorised hours, parts = quantity issued) and tasks the advisor to call the customer → **Release**
(cash customers must have paid unless `workshop.release_unpaid`; odometer out; collector signs; next service date/km saved to the
vehicle) → gate pass issued → gate officer records the exit against the pass → job shows "left site".
Cancel is allowed until work starts (not after parts are issued); a cancelled job that is on site gets an exit pass.

## Gate (Workshop → Gate)
On site now · Record IN · Record OUT · Log (by date, with photos and signatures) · Passes.
Passes are PDFs with a QR that opens the exit form for that pass. A pass is single-use, expires (24 h default) and must match
the registration. Exit of a vehicle that has an open workshop job without a pass is refused; `gate.override` can let it out
with a reason, which raises a high-priority task. Delivery notes on sales orders have a **Gate pass** button.

## Other changes
- Invoices carry `service_job_id`; credit notes on job invoices work per job line.
- Cash today lists vehicles ready but not collected and estimates waiting for the customer.
- Sales analytics cost of sales includes parts issued to jobs.
- `workshop:housekeeping` daily 06:40: service-due tasks (7 days ahead) and clock-ons older than 12 h closed and flagged.

## Not in this patch
Online customer booking and customer self-authorisation links; warranty claims to the OEM (warranty jobs invoice the customer or
carry no lines); returning issued-but-unused parts (use a stock adjustment, then reduce the line).
