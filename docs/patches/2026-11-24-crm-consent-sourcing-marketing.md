# Patch 4 — CRM, consent, sourcing and marketing (2026-11-24)

Modules: M039 Consent Management · M016 All-Media Customer Thread · M012 Leads CRM · M027 Lost Sale Capture · M022 Isuzu East Africa Orders · M023 Partner Network · M024 Vehicle Sales Agent · M020 Weekly Marketing Plan.

## Install
```bash
php artisan migrate                       # tenant migration 2026_11_24_000200 (creates the consent triggers)
php artisan access:sync                   # new permission groups: crm, conversations, consent, oem, partners, vehicles, marketing
php artisan conversations:import-stored   # one-off: folds existing SMS/WhatsApp history into customer threads
php artisan optimize:clear
php artisan queue:restart                 # SendCampaignMessages runs on the queue
```
The MySQL user needs the `TRIGGER` privilege (and `log_bin_trust_function_creators=1` when binary logging is on) for the consent triggers.

## Scheduler (routes/console.php)
| Command | Frequency | Purpose |
|---|---|---|
| `crm:housekeeping leads` | every 15 min | escalates leads not contacted within `crm.leads.first_contact_hours` (default 2 h) |
| `crm:housekeeping restock` | hourly | lost sales for items now in stock → call-back task to the salesperson |
| `crm:housekeeping oem` | daily 07:40 | flags distributor lines past their ETA |

## Design decisions
- **Consent is a ledger, not a flag.** `consents` is append-only (database triggers refuse UPDATE/DELETE). The current position per channel/purpose is the latest row. Customer `consent_*` flags are a cache kept in sync by `ConsentService`. Existing flags were back-filled with source `migration`.
- **Opt-out wins over everything.** STOP / UNSUBSCRIBE / OPT OUT (`crm.consent.stop_keywords`) on SMS or WhatsApp writes a suppression and a withdrawal. Campaign sends exclude suppressed handles even where a grant exists.
- **Data-subject requests** (access, rectification, erasure, objection, portability, restriction) get a due date from `crm.consent.dsr_due_days` (access 7 days, others 14); access requests export the customer's data pack.
- **One thread per customer.** Every outbound SMS/WhatsApp from `MessageSender` and every inbound webhook is written to `conversation_messages`. WhatsApp free text is refused outside the 24-hour window — use an approved template.
- **Leads** score on source, value and recency; first contact is an SLA. Converting creates the customer (or links an existing match) and opens a quotation with `lead_id`; quotation acceptance moves the lead to Won.
- **Lost sales** are captured manually at the counter and automatically when quotation lines close unaccepted. Reasons are in `crm.lost_sales.reasons` (out of stock, price too high, part not found, lead time, competitor, credit, …).
- **Isuzu EA orders** sit on an LPO (one OEM order per LPO). Distributor acknowledgements can be keyed or imported from Excel; ETA changes notify the sales-order owner.
- **Partner RFQs** compare landed cost; awarding creates an LPO to the partner's supplier record.
- **Vehicle deals** move through fixed stages with required fields per stage; handover accrues the agent's commission, which is approved within the user's KES limit and then paid.
- **Weekly marketing plan** is a workflow (draft → pending → approved → closed). Sending SMS/WhatsApp activities requires an approved plan and `marketing.send`; each activity has an attribution code used to tie leads to spend (cost per lead, value won).

## Permissions to assign
`crm.*`, `conversations.*`, `consent.*`, `oem.*`, `partners.*`, `vehicles.*`, `marketing.*`. Limits apply to `vehicles.commission_approve` and `marketing.approve`.
