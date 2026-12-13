# Patch: Users (soft delete), Roles & permissions, DataTables everywhere, full-width layout

Extract into the project root and overwrite, then:

    composer dump-autoload
    php artisan migrate          # users.deleted_at + access_version, permissions, roles, role_permissions, user_roles
    php artisan access:sync      # loads config/permissions.php + system roles (run on EVERY deploy)
    php artisan optimize:clear

Your existing super admin keeps full access (is_platform_admin bypasses checks).
Everyone else now needs a role: Administration → Roles, then assign on Administration → Users.

## 1. Users (Administration → Users)
- List: DataTables (server-side), search, sort, filter by Status (Active / Inactive / Deleted / All) and Role.
- Add: name parts, email, phone, roles, active, super admin (super admins only),
  password OR "Email the user a link to set their own password".
- Edit: same + "Send password reset link"; side panel with account info and recent audit history.
- Delete = soft delete (deleted_at). Signed out immediately, cannot sign in, history kept. Restore from Status: Deleted.
- Email stays unique across deleted users ("restore instead" message) so history is never ambiguous.
- Guards: no self-delete, no self-deactivate, no removing your own super admin, non-super users
  can't change their own roles, can't touch super admin accounts, can't delete the last super admin.
- Deactivating a user or setting their password ends all their sessions.

## 2. Roles & permissions (Administration → Roles)
- Permissions live in code: config/permissions.php (add entries, then php artisan access:sync).
- Roles are data: create, edit, clone, delete (blocked while assigned — incl. deleted users).
- System roles (Administrator, Auditor) are locked; clone to customise.
- Anti-escalation: you can only grant permissions you hold and only assign roles whose
  permissions you hold; you can't edit a role you hold yourself (super admins excepted).
- Checks: @can('users.update'), ->middleware('can:users.update'), Gate::allows(...).
  Amount limits ready: ['label' => 'Approve POs', 'limit' => true] then can('po.approve', 250000).
- Cached per user; any role/permission change bumps users.access_version → effective on next request.
- All changes audited: role created/updated/deleted, "Permissions changed" (before/after list),
  "Roles changed" on users.

## 3. DataTables on every table
- Markup: <table class="table table-striped table-sm fs-sm" data-datatable>
- Server-side: add data-ajax="url" + <th data-data="key">, endpoint uses App\Support\DataTable::respond().
- Options: data-order='[[0,"desc"]]', data-paging="false", data-filter-form="#form-id",
  th data-orderable="false" / data-searchable="false" / data-class="text-end".
- Short client-side tables (≤ rows per page) hide the pager automatically.
- Forms containing a DataTable (role matrix) clear the search before submit so hidden rows' inputs are still sent.
- jQuery 3.7.1 + DataTables 2.3.8 served locally from public/vendor (no CDN).
- The DataTables "per page" select stays native (not Choices) on purpose.

## 4. Layout
- Content area is now full width (removed the 1440px cap that left empty gutters).

## 5. Deletes / restores ask for confirmation
- Any <form data-confirm="Message" data-confirm-button="Delete" data-confirm-tone="danger|primary"> opens a modal.
