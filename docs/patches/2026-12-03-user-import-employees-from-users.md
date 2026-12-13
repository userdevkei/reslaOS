# Patch 25 — Users import/export, employees from users

Install: extract after Patch 24, `php artisan optimize:clear`. No migration.

## Users ⇄ Excel/CSV (Users page → Excel / Import)
- Columns: first_name, middle_name, last_name, email, phone, roles, branches, active, password.
- Email is the key: an existing email updates that user, a new email creates one. Roles by name, branches by code
  (or name), comma-separated; a blank roles/branches cell leaves an existing user's unchanged.
- Only roles the importer may assign are accepted (same rule as the user form). Super admins, your own account and
  deleted users cannot be changed by import. Passwords are for new users only (10+ chars, mixed case, number, symbol).
- "Check only" validates the whole file without saving; any bad row rejects the file with row numbers.
- "Email set-password links" mails new users who have no password in the file.
- Templates: blank (Users → Import → Blank template) or the current users (Excel button; asks for an export
  purpose — X-20). The Help sheet lists the roles you may assign and the branch codes.

## Employees from users (Employees → From users)
Lists active, non-super-admin users with no employee record. Tick users, set defaults (hire date, employment type,
branch for users with none or several, department, job title or "use first role", no-probation for existing staff).
Each becomes an employee linked to the login: name, phone and work email from the user, branch from the user's
single branch. They start off payroll with zero salary; complete statutory and pay details per record.
Needs hr.manage + hr.link_users.
