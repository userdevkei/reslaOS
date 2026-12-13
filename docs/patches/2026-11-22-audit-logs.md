# Patch: Audit logs (who did what, when, and what changed)

Extract into the project root and overwrite. Then:

    composer dump-autoload
    php artisan migrate
    php artisan optimize:clear

## What is recorded
| Source | Event | Before/after |
|---|---|---|
| Any model using `Auditable` (User now) | created / updated / deleted / restored | yes, per field |
| Settings (branding, organisation, preferences) | settings.updated | yes, only keys that changed |
| Sign-in / sign-out / failed / lockout / blocked (inactive) / password reset | auth.* | meta (email, guard) |
| Audit CSV export | export | meta (filters, row count) |
| Your own code | anything: `audit('approved', "Approved PO {$po->number}", $po, $old, $new)` | optional |

Each entry stores: user (id + name/email snapshot), time (UTC, microseconds), IP, device,
URL, route, request ID (groups all entries from one click), record type/id/label.

## Protection
- Passwords, tokens and secrets are stored as "[redacted]" (still shows that they changed).
- Append-only: model refuses update/delete; DB triggers block UPDATE/DELETE on audit_logs.
- Hash chain: every entry hashes the previous one. `php artisan audit:verify` finds edited,
  removed or inserted rows. Add to routes/console.php:
      use Illuminate\Support\Facades\Schedule;
      Schedule::command('audit:verify')->dailyAt('01:30');
- Entries are written after the DB transaction commits: rolled-back work is never logged.

## Adding auditing to a model
    use App\Models\Concerns\Auditable;
    class Supplier extends Model {
        use Auditable, HasStringId;
        protected array $auditExclude = ['last_synced_at']; // ignore noise
        protected array $auditRedact  = ['bank_account'];   // log "changed" but hide value
    }
    $supplier->audits; // history for that record

Not captured: query-builder bulk writes (`Model::where()->update()`) — they fire no model events.
Use `audit()` after such operations.

## Screens
- Administration > Audit logs: filters (search, event, user, record type, date range in local time),
  pagination, CSV export (Excel-safe, formula-injection guarded).
- Entry page: field-by-field Before / After, who/when/where, hash + previous hash.
- Dashboard: "Recent activity" card (users with audit.view).

## MySQL note
Creating triggers needs the TRIGGER privilege. If binary logging is on (MySQL 8 default) and the
DB user is not SUPER, migration fails with "You do not have the SUPER privilege and binary logging
is enabled". Fix once on the server:  SET GLOBAL log_bin_trust_function_creators = 1;
(and put log_bin_trust_function_creators=1 in my.cnf).
