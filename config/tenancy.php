<?php

/*
 | Multi-tenancy: one MySQL database per company, identified by the request's domain (custom domains only).
 | The central database holds only tenants, their domains and the shared queue tables. Polparts is the landlord:
 | it is a normal tenant whose site also has Administration → Tenants (permission tenants.manage). No other
 | tenant can reach tenant management — the screen, routes and permission do not exist on their sites.
 */
return [

    // Off until `php artisan tenancy:install` has created the central database and adopted the landlord.
    // While off, RESLA runs as a single company exactly as before.
    'enabled' => (bool) env('TENANCY_ENABLED', false),

    // Central database (tenants, domains, queue). Same server/credentials as DB_*; only the database name differs.
    'central_database' => env('CENTRAL_DB_DATABASE', 'resla_central'),

    // New tenant databases: prefix + slug, e.g. resla_t_mombasa_motors. The landlord keeps its existing database.
    'database_prefix' => env('TENANT_DB_PREFIX', 'resla_t_'),

    // Sender of a tenant's email when it has no SMTP of its own and borrows the landlord's:
    //  tenant   = From is the tenant's organisation email (works with Mailpit, cPanel/Exim, Postfix, SendGrid/Mailgun with the domain verified)
    //  platform = From is the landlord's address under the tenant's name, Reply-To the tenant (for Microsoft 365 / Gmail,
    //             which reject other domains in From). A tenant with its own Email connector always sends as itself.
    'mail_from' => env('TENANCY_MAIL_FROM', 'tenant'),

    // Scheme used for links built outside a web request (queued emails, scheduled jobs).
    'scheme' => env('TENANCY_SCHEME', 'https'),

    // Files of new tenants live outside the landlord's /files and storage/app/backups (so landlord backups never include them).
    'files_root'   => base_path('tenant-files'),
    'backups_root' => storage_path('app/tenant-backups'),

    /*
     | Modules a tenant can be given. Each lists the permission groups (config/permissions.php) it unlocks.
     | "core" is always on. A switched-off module: its permissions vanish from roles, every gate on them denies
     | (menu items disappear, pages 403), and its scheduled jobs are skipped for that tenant.
     */
    'modules' => [
        'core'       => ['label' => 'Core (always on)', 'always' => true,
                         'groups' => ['users', 'roles', 'settings', 'locations', 'access', 'audit', 'workflow', 'dashboard', 'parties', 'integrations', 'backups', 'catalogue_setup', 'products', 'tenancy']],
        'inventory'  => ['label' => 'Inventory & stock',             'groups' => ['stock', 'supersessions']],
        'purchasing' => ['label' => 'Purchasing & suppliers',        'groups' => ['purchasing']],
        'sales'      => ['label' => 'Sales (customers, pricing, quotations, orders, counter)', 'groups' => ['customers', 'pricing', 'quotations', 'orders']],
        'crm'        => ['label' => 'CRM (leads, lost sales, conversations, marketing, partners, OEM orders)', 'groups' => ['crm', 'conversations', 'consent', 'marketing', 'partners', 'oem']],
        'comms'      => ['label' => 'Staff channels (company email, phones, WhatsApp capture, click-to-call)', 'groups' => ['comms']],
        'vehicles'   => ['label' => 'Vehicle sales & agents',        'groups' => ['vehicles']],
        'finance'    => ['label' => 'Finance (invoices & eTIMS, payments, collections, bank rec, insights)', 'groups' => ['invoices', 'receipts', 'bank', 'payments', 'insights']],
        'workshop'   => ['label' => 'Workshop & gate',               'groups' => ['workshop', 'gate']],
        'hr'         => ['label' => 'HR (employees, leave, attendance)', 'groups' => ['hr', 'leave']],
        'payroll'    => ['label' => 'Payroll',                       'groups' => ['payroll']],
        'portal'     => ['label' => 'Customer portal',               'groups' => ['portal']],
    ],

    // Permission groups that exist only on the landlord's site.
    'landlord_groups' => ['tenancy'],

    /*
     | Scheduled commands → module. The scheduler runs each command once per active tenant (tenants:run) and skips
     | tenants without the module. Commands not listed run for every tenant.
     */
    'command_modules' => [
        'products:apply-supersessions' => 'inventory', 'stock:expire-reservations' => 'inventory', 'stock:verify' => 'inventory',
        'suppliers:check-documents' => 'purchasing',
        'quotations:expire' => 'sales', 'orders:allocate-backorders' => 'sales',
        'crm:housekeeping' => 'crm',
        'hr:housekeeping' => 'hr',
        'finance:housekeeping' => 'finance',
        'workshop:housekeeping' => 'workshop',
        'comms:sync-mailboxes' => 'comms',
    ],
];
