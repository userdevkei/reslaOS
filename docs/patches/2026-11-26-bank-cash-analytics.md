# Patch 13 — M014 Bank reconciliation · M001 Cash today · M002 Sales analytics

Extract over Patch 12. Install:
`php artisan migrate && php artisan access:sync && php artisan optimize:clear && php artisan queue:restart`

## M014 Bank / M-Pesa / cash reconciliation (Finance → Bank reconciliation)
- **Accounts**: one per bank account, M-Pesa paybill/till and cash office. Each lists the receipt methods that land in it
  (e.g. KCB = cheque, bank, card; Paybill = mpesa). Receipts of those methods not yet on a statement show as *in transit*.
- **Import**: xlsx/csv bank or M-Pesa statement. Headers are recognised by alias (Date / Value date / Completion time;
  Description / Narrative / Details; Reference / Receipt no.; Amount, or Credit + Debit / Paid in + Withdrawn; Balance). Only the first word of a header is read, so “Money in / Money out” must be renamed Credit / Debit.
  The same file is refused twice (SHA-256); individual lines already on file are skipped (fingerprint). Template: *Statement template*.
- **Auto-match** (on import and hourly at :41): receipt reference found in the line's reference/description **and** amount equal;
  otherwise a single receipt of the same amount within ±3 days. Ambiguous lines are left for a person.
- **Manual**: *Match* (one or several receipts totalling the line — combined deposits), *Receipt* (money nobody receipted:
  creates the receipt for the chosen customer, auto-allocates, matches), *Clear* (charges, transfers, expenses — with reason),
  *Undo*. Reversing a receipt returns its statement line to unmatched.
- Permissions: `bank.view`, `bank.reconcile`, `bank.manage` (Receipt also needs `payments.receive`).

## M001 Cash today (Finance → Cash today)
Date and branch selectable (no future dates). Received by method vs previous day, invoiced, credit notes, orders confirmed
(counter split), receivable and overdue, M-Pesa received vs not receipted, invoices due, money on account, promises to pay due,
and a *Needs attention* list: unsigned eTIMS, credit notes pending, M-Pesa not receipted, unmatched statement lines,
orders awaiting credit approval, orders with backorders. Permission `insights.cash` (added to Cashier).

## M002 Sales analytics (Finance → Sales analytics)
- Revenue = issued invoices − credit notes, excl. VAT, by invoice date. Cost = sale moves in the stock ledger (weighted average
  at issue), so margin reflects what the goods cost, not current prices.
- Period presets / custom, branch, salesperson. Daily trend (≤ 62 days), monthly history (24 months) with a 3-month forecast:
  least-squares trend on the last 12 complete months, × seasonal index once 24 months exist (clamped 0.5–1.5). A planning aid.
- Top products with margin, top customers, by branch, by salesperson (click to filter), quote conversion (won ÷ sent),
  open pipeline, lost sales logged. Excel export of the product table.
- `insights.sales`; without `insights.all_sellers` a user sees only orders they created. Margin is not split by salesperson.
- Charts are CSS only (no chart library).

## Files
Migration `2026_11_26_000200_create_bank_reconciliation_tables`; models BankAccount, BankImport, BankLine;
services Finance/BankRecService, Finance/InsightService; controllers Finance/BankRecController, Finance/InsightController;
views bank/*, insights/*; PaymentService::reverse (unmatch); FinanceHousekeeping `bank`; routes/web.php, routes/console.php,
config/permissions.php, sidebar, icon component (landmark, trending-up, banknote), app.css (chart styles).
