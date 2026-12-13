# Patch 12 — M009 Invoices / eTIMS · M010 Payments · M015 Aging & collections

Install: `php artisan migrate && php artisan access:sync && php artisan optimize:clear && php artisan queue:restart`
.env: `ETIMS_DRIVER=manual` (default) — or `simulator` on a test machine only. Optional `INVOICE_ON_DELIVERY=true`, `EMAIL_CUSTOMER_INVOICE`, `EMAIL_CUSTOMER_RECEIPT`.
Check each tax class's eTIMS code (Setup → Tax classes): A exempt · B 16% · C zero-rated · D non-VAT · E 8%.

## Flow
order → delivery note → **tax invoice** (automatic, what left the store, at order prices; due = delivery date + credit days)
→ queued to **KRA eTIMS** (manual driver: task "sign on eTIMS and enter the CU number"; the emailed invoice waits up to ~10 min for a signature)
→ **receipts** allocate to invoices (oldest first, chosen, or kept on account) → **aging / statements**.
Counter sales: payment is receipted at the till and settles the invoice issued when the goods are handed over.
M-Pesa paybill: account number = invoice number or customer code → receipted automatically every 5 minutes; others listed under Receipts → M-Pesa to match.

## Controls
- Transmitted invoices are never edited or cancelled → credit note (approval, limit `invoices.credit_approve`), which settles the original first.
- Cancel only: unsigned, unpaid, within 24 h.
- Receipts are reversed (not edited) by someone other than the cashier; reversal removes their allocations.
- A reference (M-Pesa code, cheque no., card slip, bank ref.) can be receipted once; an M-Pesa transaction once.
- Credit exposure now = undelivered orders + unpaid invoices − money on account.

## Scheduler
finance:housekeeping mpesa (5 min) · etims (hourly) · collections (07:50: overdue tasks on day 1/7/30, promises kept/broken).

## Not included (later)
OSCU/VSCU direct API driver — added once KRA issues integration credentials and the API version is confirmed. Goods returns into stock on credit notes (M051).
