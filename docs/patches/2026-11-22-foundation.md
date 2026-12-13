# RESLA OS – Foundation patch (auth, dashboard, settings, /files)

Extract this ZIP into the Laravel project root and overwrite when asked.
Not included (keep yours): app/Services/Common.php, composer.json, .env.

## Changes in this version
1. users: first_name, middle_name (nullable), last_name replace name.
   $user->name (full name) and $user->initials are read-only accessors.
2. Uploads live in <project-root>/files (disk "files") and are served by GET /files/{path}.
   - Only folders listed in config/files.php 'public' are served (default: branding).
   - Route is session-less (routes/files.php, loaded in bootstrap/app.php) so image
     requests never overwrite the session "previous URL" used by back().
   - Traversal, hidden files and symlink escapes return 404. Long-lived cache + ETag/304.
   - Private files: serve from the owning module's controller after its permission check:
     return app(\App\Services\Files\FileServer::class)->response($request, $path, public: false);
3. Helper file_url('branding/x.png') builds /files/... URLs.

## composer.json (once)
"autoload": { ..., "files": ["app/helpers.php"] }

## .env additions
ADMIN_FIRST_NAME=System
ADMIN_MIDDLE_NAME=
ADMIN_LAST_NAME=Administrator
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD="Change-Me-2026!"

## Run
composer dump-autoload
php artisan optimize:clear
php artisan migrate:fresh --seed     # users table changed: fresh migrate (dev only)

storage:link is no longer needed. Make sure the web server user can write to /files.
Logos uploaded under the previous version (storage/app/public/branding) must be re-uploaded.
