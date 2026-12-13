# Patch: Inventory steps 1–2 — Locations and catalogue reference data

Extract into the project root and overwrite, then:

    composer dump-autoload
    php artisan migrate                                   # picks up database/migrations/tenant (see below)
    php artisan access:sync                               # locations.*, catalogue_setup.* permissions
    php artisan db:seed --class=ReferenceDataSeeder       # optional starter data (idempotent, editable)
    php artisan optimize:clear

Menu: Inventory → Setup (hub with counts). Super admins see it immediately; other users need a role with
locations.view/manage and/or catalogue_setup.view/manage (Administration → Roles).

## Tables
| Section | Table | Notes |
|---|---|---|
| Locations | branches | code, type (one head office), manager, contacts, GPS for maps (M033) |
| | warehouses | per branch; types main / workshop / showroom / quarantine / transit / consignment; "track by bin" |
| | bins | per warehouse, unique code within warehouse; only for warehouses tracking bins |
| Catalogue setup | units | code, name, allowed decimals (PCS 0, L 2) |
| | unit_conversions | 1 FROM = factor TO; reverse shown automatically; no duplicate in either direction |
| | categories | tree up to 5 levels, derived path ("Filters › Oil filters"), default unit + tax for new products; moves/renames refresh the subtree; cycles blocked |
| | brands | OEM / aftermarket / both (genuine vs equivalent flag on products comes from this) |
| | vehicle_makes, vehicle_models | fitment base: segment, years, engine codes |
| | tax_classes | treatment, rate, eTIMS tax type (A/B/C/D/E — confirm with accountant, PAUSE-04), one default |

All records: 12-char string IDs, Active/Inactive instead of deletion when in use (delete is blocked with a reason;
FK errors are caught and explained), full audit trail with "Recent changes" on each record.

## Generic setup engine (reuse for future setup tables)
- App\Support\Crud\CrudResource: fields, columns, filters, rules, delete blockers, hooks.
- One controller (Setup\SetupController) + one set of views for list (server-side DataTable), create/edit, delete.
- New setup table = model + CrudResource subclass + one line in config/setup.php + permission group.

## Inventory policy defaults (config/inventory.php)
weighted average costing, negative stock blocked, stock states (available, reserved, quarantine, damaged,
in transit), quantities DECIMAL(18,4). Used by steps 5–6.

## Tenancy-ready
New business migrations live in database/migrations/tenant/ and are loaded by AppServiceProvider
(loadMigrationsFrom). At the tenancy switch that line is removed and stancl runs them per tenant.

## Not seeded on purpose
Branches and warehouses (DEC-01). Isuzu models have no years/engine codes — fill from the Isuzu catalogue.
