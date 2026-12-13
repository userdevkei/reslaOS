# Patch 20 — Workshop job card: six-step flow

Install: extract, `php artisan migrate && php artisan optimize:clear`. Includes Patches 18b/19.

| Step | State | Who | Moves on with |
|---|---|---|---|
| 1 Check in | Booked → (check-in form) | Service advisor | Odometer, fuel, arrival checklist, photos, signature, technician to troubleshoot (gets a task) |
| 2 Troubleshoot | Troubleshooting | Technician | Findings saved (required); may add labour/parts lines; “Troubleshooting done — prepare estimate” (advisor gets a task) |
| 3 Estimate | Preparing estimate | Advisor | Lines priced; “Estimate ready — ask customer” |
| 4 Authorise | Awaiting customer → Authorised | Advisor | Customer's answer recorded (method, name, evidence/signature); parts held in stores |
| 5 Log job | Work in progress (On hold) | Technician / stores | “Log job — start work” (bay + technician); parts issued; work log: hours + what was done (or clock on/off) |
| 6 Finish | Quality check → Ready → Released | Technician → QC → advisor → gate | “Finish job” (needs ≥1 work-log entry, all parts issued, no unapproved variation); QC by another person invoices; release issues the gate pass; gate records exit |

A step bar on the job card shows where the job is; the Next-step card says what is blocking.
Jobs in the retired “Checked in” state are moved to Troubleshooting by the migration.
