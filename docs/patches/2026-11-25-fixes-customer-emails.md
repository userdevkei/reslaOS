# Patch 6 — fixes and customer emails (2026-11-25)

Install: `php artisan migrate && php artisan config:clear && php artisan queue:restart` (a queue worker must run for emails).

| # | Issue | Root cause | Fix |
|---|---|---|---|
| 1 | /payroll/settings 500 "Too few arguments to PayItem::code()" | A static method named like the `code` column: Eloquent's attribute lookup probes `method_exists($model, 'code')` as a relation and calls it with no arguments | Renamed to `PayItem::byCode()` |
| 2 | Sales orders "All" shows nothing (same on Quotations, Leads) | `ConvertEmptyStringsToNull` turns `value=""` into null; the filter then ran `where status = null` | "All" uses the value `all` |
| 4 | Vehicle sales "All" jumps back to Open | Same cause; no option matched null so the select reset to the first option | Same fix |
| 5 | My tasks should default to all of mine | Default was `open` | Default Show = All, Whose = Mine and my queues |
| 6 | backup:run "BACKUP_KEY missing or invalid" | `BACKUP_KEY=1234` is not a 32-byte key | Run `php artisan backup:key`, paste the printed line, `php artisan config:clear` |
| 7 | Edit pop-overs off screen | Pop-overs anchored to the right edge of their button open leftwards past the sidebar | Wide edit forms open as a centred dialog (click the shade to close); narrow pop-overs flip rightwards when out of room |

## Customer emails (config/sales.php → customer_emails, each switchable in .env)
| Event | Trigger | Attachment |
|---|---|---|
| Quotation | "Send to customer" on an approved quotation (draft/unapproved quotes are never emailed) | Quotation PDF |
| Order confirmed | Order confirmed, or credit approved | Order confirmation PDF |
| Delivered / collected | Each delivery note (new field: delivered or collected) | Delivery note PDF |
| Order complete | Included in the last delivery-note email ("Order … complete"); separate email only if delivery emails are off | Order PDF |

Sent from the configured mail address to the customer's email; replies go to the salesperson who created the document;
optional BCC (`EMAIL_CUSTOMER_BCC`). Each email is logged in the customer's conversation thread. No address →
the salesperson is notified. Each document is emailed once (`emailed_at` columns).
