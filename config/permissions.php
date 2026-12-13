<?php

/*
 | Permissions are defined in code (here, later per module); roles are data.
 | After adding/removing entries run:  php artisan access:sync
 |
 | Entry formats:   'users.view' => 'View users'
 |                  'po.approve' => ['label' => 'Approve purchase orders', 'limit' => true]   // value ceiling per role
 */
return [

    'groups' => [
        'users' => [
            'label' => 'Users',
            'permissions' => [
                'users.view'    => 'View users',
                'users.create'  => 'Create users',
                'users.update'  => 'Edit users, roles and passwords',
                'users.delete'  => 'Delete users',
                'users.restore' => 'Restore deleted users',
            ],
        ],
        'roles' => [
            'label' => 'Roles & permissions',
            'permissions' => [
                'roles.view'   => 'View roles',
                'roles.create' => 'Create roles',
                'roles.update' => 'Edit roles and their permissions',
                'roles.delete' => 'Delete roles',
            ],
        ],
        'settings' => [
            'label' => 'System settings',
            'permissions' => [
                'settings.manage' => 'Manage branding, organisation and preferences',
            ],
        ],
        'locations' => [
            'label' => 'Locations',
            'permissions' => [
                'locations.view'   => 'View branches, warehouses and bins',
                'locations.manage' => 'Create and edit branches, warehouses and bins',
            ],
        ],
        'catalogue_setup' => [
            'label' => 'Catalogue setup',
            'permissions' => [
                'catalogue_setup.view'   => 'View categories, brands, units, tax classes and vehicle models',
                'catalogue_setup.manage' => 'Create and edit categories, brands, units, tax classes and vehicle models',
            ],
        ],
        'products' => [
            'label' => 'Products',
            'permissions' => [
                'products.view'           => 'View products, specifications, fitment and documents',
                'products.create'         => 'Create products',
                'products.update'         => 'Edit products, specs, numbers, fitment, images and documents; change status',
                'products.delete'         => 'Delete draft products',
                'products.fitment_verify' => 'Verify fitment added by someone else',
                'products.import'         => 'Bulk import products from Excel',
                'products.export'         => 'Export products to Excel',
            ],
        ],
        'stock' => [
            'label' => 'Stock',
            'permissions' => [
                'stock.view'                => 'View stock on hand, the stock ledger and stock reports',
                'stock.export'              => 'Export stock reports to Excel',
                'stock.receive'             => 'Receive goods (GRN) against approved LPOs',
                'stock.receive_without_po'  => 'Receive goods without an LPO',
                'stock.transfer'            => 'Create and dispatch stock transfers',
                'stock.transfer_receive'    => 'Confirm receipt of incoming transfers',
                'stock.adjust'              => 'Prepare stock adjustments',
                'stock.adjust_approve'      => ['label' => 'Approve stock adjustments (value ceiling)', 'limit' => true],
                'stock.count'               => 'Run stock counts and enter counted quantities',
                'stock.count_approve'       => 'Approve stock count variances',
                'stock.issue'               => 'Issue stock (workshop, internal use, warranty)',
                'stock.opening'             => 'Prepare opening stock (go-live)',
                'stock.opening_approve'     => 'Approve opening stock',
                'stock.reserve'             => 'Reserve stock and release own reservations',
                'stock.hold'                => 'Place stock on hold (quarantine) and request its release',
                'stock.hold_release'        => 'Approve the release or write-off of held stock (not your own request)',
                'stock.reserve_manage'      => "Release or issue anyone's reservations",
            ],
        ],
        'purchasing' => [
            'label' => 'Purchasing',
            'permissions' => [
                'purchase_orders.view'    => 'View LPOs',
                'purchase_orders.create'  => 'Create and edit LPOs',
                'purchase_orders.approve' => ['label' => 'Approve LPOs (value ceiling)', 'limit' => true],
                'purchase_orders.cancel'  => 'Cancel or close LPOs',
                'suppliers.view'          => 'View suppliers',
                'suppliers.manage'        => 'Create and edit suppliers, upload their documents',
                'suppliers.approve'       => 'Approve, suspend or block suppliers; verify their documents',
                'suppliers.bank'          => 'See and edit supplier bank details',
                'suppliers.review'        => 'Record supplier performance reviews',
            ],
        ],
        'customers' => [
            'label' => 'Customers',
            'permissions' => [
                'customers.view'                => 'View customers (360 view, vehicles, timeline)',
                'customers.manage'              => 'Create and edit customers, vehicles and notes',
                'customers.hold'                => 'Put accounts on hold, block or reactivate them',
                'customers.credit_request'      => 'Request credit limit / terms changes',
                'customers.credit_approve'      => ['label' => 'Approve credit requests (role limit = max KES)', 'limit' => true],
                'customers.credit_approve_high' => ['label' => 'Approve large credit requests (second level)', 'limit' => true],
            ],
        ],
        'pricing' => [
            'label' => 'Pricing',
            'permissions' => [
                'pricing.view'        => 'View price lists, floors and customer prices',
                'pricing.manage'      => 'Maintain price lists, items, customer prices and floors',
                'pricing.view_cost'   => 'See cost and margin on quotations and price lists',
                'pricing.below_floor' => 'Approve prices below the floor price',
            ],
        ],
        'quotations' => [
            'label' => 'Quotations',
            'permissions' => [
                'quotations.view'          => 'View quotations',
                'quotations.create'        => 'Create, edit, send, revise and cancel quotations',
                'quotations.discount'      => ['label' => 'Give discounts without approval (role limit = max KES discount per quotation)', 'limit' => true],
                'quotations.approve'       => ['label' => 'Approve quotation discounts (role limit = max KES)', 'limit' => true],
                'quotations.approve_high'  => ['label' => 'Approve large quotation discounts (second level)', 'limit' => true],
                'quotations.accept'        => 'Record customer acceptance (creates the order)',
            ],
        ],
        'orders' => [
            'label' => 'Sales orders',
            'permissions' => [
                'orders.view'           => 'View sales orders and delivery notes',
                'orders.create'         => 'Confirm and edit sales orders, allocate stock',
                'orders.counter'        => 'Counter sales: sell to walk-in customers without a quotation (also needs orders.create; orders.deliver to hand over)',
                'orders.credit_approve' => ['label' => 'Approve orders over the credit limit (role limit = max KES excess)', 'limit' => true],
                'orders.deliver'        => 'Deliver orders (issue stock, delivery notes)',
                'orders.cancel'         => 'Cancel or close orders short',
            ],
        ],
        'crm' => [
            'label' => 'Leads & lost sales',
            'permissions' => [
                'leads.view'        => 'View own and unassigned leads',
                'leads.view_all'    => 'View every lead; receive first-contact escalations',
                'leads.manage'      => 'Create, update, assign and close leads',
                'lost_sales.view'   => 'View lost sales and the lost-sales report',
                'lost_sales.capture'=> 'Record lost sales',
            ],
        ],
        'conversations' => [
            'label' => 'Customer conversations',
            'permissions' => [
                'conversations.view'     => 'Read customer conversations',
                'conversations.reply'    => 'Reply (WhatsApp, SMS, email), log calls and notes; receive new-message alerts',
                'conversations.assign'   => 'Assign conversations and link unknown senders to customers',
            ],
        ],
        'consent' => [
            'label' => 'Consent & data protection',
            'permissions' => [
                'consent.view'   => 'View consent records and suppressions',
                'consent.manage' => 'Record consent / withdrawal, manage the suppression list',
                'consent.dsr'    => 'Handle data-subject requests (access, correction, erasure…)',
            ],
        ],
        'oem' => [
            'label' => 'Isuzu EA orders',
            'permissions' => [
                'oem_orders.view'   => 'View distributor orders and back-orders',
                'oem_orders.manage' => 'Build distributor orders, record acknowledgements and back-order updates',
            ],
        ],
        'partners' => [
            'label' => 'Partner network',
            'permissions' => [
                'partners.view'   => 'View partners, RFQs and offers',
                'partners.manage' => 'Onboard partners, open RFQs, record offers',
                'partners.award'  => 'Award RFQs (creates the LPO)',
            ],
        ],
        'vehicles' => [
            'label' => 'Vehicle sales',
            'permissions' => [
                'vehicles.view'               => 'View vehicle deals and agents',
                'vehicles.manage'             => 'Create and progress vehicle deals',
                'vehicles.agents'             => 'Manage sales agents and commission terms',
                'vehicles.commission_approve' => ['label' => 'Approve and pay agent commission (role limit = max KES)', 'limit' => true],
            ],
        ],
        'marketing' => [
            'label' => 'Marketing',
            'permissions' => [
                'marketing.view'    => 'View weekly marketing plans and results',
                'marketing.manage'  => 'Plan weeks and activities, record costs and results',
                'marketing.approve' => ['label' => 'Approve weekly plans (role limit = max KES budget)', 'limit' => true],
                'marketing.send'    => 'Send SMS / WhatsApp campaigns to consented customers',
            ],
        ],
        'invoices' => [
            'label' => 'Invoices & eTIMS',
            'permissions' => [
                'invoices.view'          => 'View invoices and credit notes',
                'invoices.issue'         => 'Invoice delivered goods (orders delivered before automatic invoicing)',
                'invoices.cancel'        => 'Cancel an unsigned, unpaid invoice within the cancel window',
                'invoices.credit_note'   => 'Raise credit notes',
                'invoices.credit_approve'=> ['label' => 'Approve credit notes (role limit = max KES)', 'limit' => true],
                'invoices.etims'         => 'eTIMS: enter CU numbers, retry transmission',
            ],
        ],
        // Key was 'payments', which a later group of the same name silently replaced (PHP keeps the last key),
        // so these permissions never reached the registry. Renamed in Patch 24.
        'receipts' => [
            'label' => 'Payments & collections',
            'permissions' => [
                'payments.view'      => 'View receipts and M-Pesa matching',
                'payments.receive'   => 'Receive money and allocate it to invoices',
                'payments.reverse'   => 'Reverse receipts and unallocate (not your own)',
                'collections.view'   => 'Aging, statements',
                'collections.manage' => 'Collection notes, promises to pay, email statements',
            ],
        ],
        'bank' => [
            'label' => 'Bank reconciliation',
            'permissions' => [
                'bank.view'      => 'View bank / M-Pesa / cash accounts and statement lines',
                'bank.reconcile' => 'Import statements, match, unmatch and clear lines',
                'bank.manage'    => 'Add and edit reconciliation accounts',
            ],
        ],
        'insights' => [
            'label' => 'Dashboards & analytics',
            'permissions' => [
                'insights.cash'  => 'Cash today: receipts, receivables and what needs attention',
                'insights.sales' => 'Sales analytics, margin and forecast',
                'insights.all_sellers' => 'See every salesperson in sales analytics (otherwise only your own sales)',
            ],
        ],
        'dashboard' => [
            'label' => 'Dashboard',
            'permissions' => [
                'dashboard.kpis' => 'Set KPI targets and alert thresholds (owner)',
            ],
        ],
        'workshop' => [
            'label' => 'Workshop',
            'permissions' => [
                'workshop.view'          => 'View the bay board and job cards',
                'workshop.manage'        => 'Service advisor: book, check in, estimate, record customer authorisation, assign bays and technicians, cancel',
                'workshop.lines'         => 'Add and change estimate / variation lines (labour, parts, sublet)',
                'workshop.technician'    => 'Technician: start, hold, clock on/off, record findings, send to QC',
                'workshop.parts'         => 'Stores: hold and issue parts to job cards',
                'workshop.qc'            => 'Quality check (cannot pass a job they led)',
                'workshop.release'       => 'Release vehicles to customers (signed handover, gate pass)',
                'workshop.release_unpaid'=> 'Release a cash customer’s vehicle with the invoice unpaid',
                'workshop.settings'      => 'Bays',
            ],
        ],
        'gate' => [
            'label' => 'Gate / chain of custody',
            'permissions' => [
                'gate.view'     => 'See vehicles on site, the gate log and passes',
                'gate.record'   => 'Record vehicles and goods in / out',
                'gate.passes'   => 'Issue and void gate passes',
                'gate.override' => 'Let a vehicle out without a pass (with reason; security is alerted)',
            ],
        ],
        'hr' => [
            'label' => 'HR — employees',
            'permissions' => [
                'hr.view'      => 'View the staff directory (name, title, department, branch, work contacts)',
                'hr.manage'    => 'Create and edit employees, contacts, documents, skills; raise lifecycle events',
                'hr.sensitive' => 'See and change ID, KRA/NSSF/SHIF numbers, date of birth, salary and bank details',
                'hr.approve'   => ['label' => 'Approve lifecycle events and bank-detail changes (role limit = max new basic salary KES)', 'limit' => true],
                'hr.link_users'=> 'Link employees to user accounts',
                'hr.settings'  => 'Departments, skills catalogue, public holidays',
            ],
        ],
        'leave' => [
            'label' => 'HR — leave & attendance',
            'permissions' => [
                'hr.leave.approve_team' => 'Approve leave for staff who report to me',
                'hr.leave.approve'      => 'Approve leave for any employee (HR)',
                'hr.leave.manage'       => 'Leave types, balances, adjustments and requests on behalf of staff',
                'hr.attendance'         => 'Record and import attendance',
            ],
        ],
        'payroll' => [
            'label' => 'Payroll',
            'permissions' => [
                'payroll.view'     => 'View payroll runs and totals',
                'payroll.prepare'  => 'Create runs, enter inputs and recurring items, calculate',
                'payroll.approve'  => ['label' => 'Approve payroll runs (role limit = max total net pay KES)', 'limit' => true],
                'payroll.pay'      => 'Mark runs paid; download bank and M-Pesa payment files',
                'payroll.payslips' => 'View and email every payslip; statutory returns (P10, NSSF, SHIF, AHL), P9',
                'payroll.settings' => 'Pay items, statutory tables and payroll settings',
            ],
        ],
        'backups' => [
            'label' => 'Backups & recovery',
            'permissions' => [
                'backups.view'   => 'View backup status, restore tests and incidents',
                'backups.run'    => 'Start a backup now',
                'backups.test'   => 'Run and record restore tests; resolve incidents',
                'backups.manage' => 'Backup schedule, retention, recovery objectives and runbook',
            ],
        ],
        'parties' => [
            'label' => 'Parties (shared contacts)',
            'permissions' => [
                'parties.view'   => 'View the party directory',
                'parties.manage' => 'Create and edit parties and contacts',
                'parties.merge'  => 'Merge duplicate parties',
            ],
        ],
        'supersessions' => [
            'label' => 'Superseding chain',
            'permissions' => [
                'supersessions.view'   => 'View supersession links',
                'supersessions.manage' => 'Propose and end supersession links',
                'supersessions.verify' => 'Verify or reject supersession links proposed by someone else',
            ],
        ],
        'workflow' => [
            'label' => 'Tasks, approvals & events',
            'permissions' => [
                'tasks.view_all'    => "See everyone's tasks",
                'tasks.manage'      => 'Create, reassign and cancel tasks',
                'tasks.escalations' => 'Receive SLA escalations (overdue tasks)',
                'events.view'       => 'View the event queue',
                'events.manage'     => 'Retry failed events (dead letters)',
            ],
        ],
        'integrations' => [
            'label' => 'Integrations & API',
            'permissions' => [
                'integrations.view'   => 'View integrations and their health',
                'integrations.manage' => 'Configure integrations, credentials and webhooks',
                'integrations.logs'   => 'View integration logs and webhook events',
                'api_clients.manage'  => 'Create, rotate and revoke API keys',
            ],
        ],
        'payments' => [
            'label' => 'Payments',
            'permissions' => [
                'payments.mpesa.view'    => 'View M-Pesa transactions',
                'payments.mpesa.request' => 'Request M-Pesa payments (STK push)',
            ],
        ],
        'comms' => [
            'label' => 'Company communication channels (M016)',
            'permissions' => [
                'comms.manage' => 'Set up employees\' company mailboxes and phones, device tokens and capture consent',
                'comms.call'   => 'Click-to-call customers from a thread (rings your company phone first)',
            ],
        ],
        'portal' => [
            'label' => 'Customer portal (E1.5) — for customer logins only',
            'permissions' => [
                'portal.access'    => 'Sign in to the customer portal (own quotes, orders, invoices, statement, service)',
                'portal.accept'    => 'Accept or decline quotation lines in the portal (creates an order for confirmation)',
                'portal.authorise' => 'Authorise workshop estimates in the portal',
                'portal.request'   => 'Request quotations in the portal',
            ],
        ],
        'tenancy' => [
            'label' => 'Tenants (landlord site only)',
            'permissions' => [
                'tenants.manage' => 'Create tenants, set their modules and domains, suspend and reactivate them',
            ],
        ],
        'access' => [
            'label' => 'Data scope & emergency access',
            'permissions' => [
                'data.all_branches'  => 'See records of every branch (otherwise only the branches assigned on the user)',
                'access.break_glass' => 'Start emergency (break-glass) access: time-limited, reasoned, flagged, reviewed',
                'access.review'      => 'Review break-glass sessions and personal-data exports; run periodic access reviews',
            ],
        ],
        'audit' => [
            'label' => 'Audit logs',
            'permissions' => [
                'audit.view'   => 'View audit logs',
                'audit.export' => 'Export audit logs',
            ],
        ],
    ],

    // Seeded, locked roles (clone them to customise). '*' = every permission.
    'system_roles' => [
        // ---- V4 starter role catalogue (RC-02; Developer Pack V4 §12.1). Configurable per tenant.
        'Owner' => [
            'description' => 'V4: sees every module and approves at ledger level. Sets KPI targets; reviews emergency access and exports.',
            'permissions' => ['users.view', 'roles.view', 'locations.view', 'catalogue_setup.view', 'products.view', 'stock.view', 'purchase_orders.view', 'suppliers.view',
                'customers.view', 'pricing.view', 'pricing.view_cost', 'quotations.view', 'orders.view', 'leads.view', 'leads.view_all', 'lost_sales.view', 'conversations.view',
                'consent.view', 'oem_orders.view', 'partners.view', 'vehicles.view', 'marketing.view', 'invoices.view', 'payments.view', 'collections.view', 'payments.mpesa.view',
                'bank.view', 'insights.cash', 'insights.sales', 'insights.all_sellers', 'dashboard.kpis', 'workshop.view', 'gate.view', 'hr.view', 'payroll.view', 'backups.view',
                'parties.view', 'supersessions.view', 'tasks.view_all', 'events.view', 'integrations.view', 'audit.view', 'audit.export', 'data.all_branches', 'access.review'],
        ],
        'Tenant administrator' => [
            'description' => 'V4: manages users, roles, configuration and integrations (K1, K7); drafts HR records. No commercial approvals.',
            'permissions' => ['users.view', 'users.create', 'users.update', 'users.delete', 'users.restore', 'roles.view', 'roles.create', 'roles.update', 'roles.delete',
                'settings.manage', 'locations.view', 'locations.manage', 'catalogue_setup.view', 'catalogue_setup.manage', 'integrations.view', 'integrations.manage',
                'integrations.logs', 'api_clients.manage', 'backups.view', 'audit.view', 'hr.view', 'hr.manage', 'hr.link_users', 'workshop.settings', 'data.all_branches', 'access.break_glass'],
        ],
        'Branch manager' => [
            'description' => 'V4: runs one or more branches; approves quotes, orders, stock adjustments and credit within delegated limits. Branch-scoped.',
            'permissions' => ['insights.cash', 'insights.sales', 'customers.view', 'parties.view', 'leads.view', 'leads.manage', 'lost_sales.view', 'lost_sales.capture',
                'conversations.view', 'conversations.reply', 'conversations.assign', 'products.view', 'pricing.view', 'quotations.view', 'quotations.discount', 'quotations.approve',
                'orders.view', 'orders.credit_approve', 'orders.cancel', 'orders.deliver', 'stock.view', 'stock.adjust_approve', 'stock.count_approve', 'stock.opening_approve', 'stock.hold', 'stock.hold_release',
                'stock.reserve_manage', 'workshop.view', 'invoices.view', 'invoices.credit_approve', 'customers.credit_approve', 'collections.view', 'hr.view',
                'hr.leave.approve_team', 'gate.view', 'tasks.view_all'],
        ],
        'Sales manager' => [
            'description' => 'V4: leads, pipeline and quote approval; sees every salesperson. Branch-scoped.',
            'permissions' => ['insights.sales', 'insights.all_sellers', 'customers.view', 'customers.manage', 'parties.view', 'leads.view', 'leads.view_all', 'leads.manage',
                'lost_sales.view', 'lost_sales.capture', 'conversations.view', 'conversations.reply', 'conversations.assign', 'marketing.view', 'products.view', 'pricing.view',
                'quotations.view', 'quotations.create', 'quotations.discount', 'quotations.approve', 'quotations.accept', 'orders.view', 'vehicles.view'],
        ],
        'Sales representative' => [
            'description' => 'V4: drafts leads, quotations and orders for their customers. Branch-scoped.',
            'permissions' => ['customers.view', 'customers.manage', 'customers.credit_request', 'parties.view', 'leads.view', 'leads.manage', 'lost_sales.capture',
                'conversations.view', 'conversations.reply', 'products.view', 'stock.view', 'pricing.view', 'quotations.view', 'quotations.create', 'quotations.discount',
                'quotations.accept', 'orders.view', 'orders.create'],
        ],
        'Parts and warehouse' => [
            'description' => 'V4: receives, moves, counts, reserves and issues stock; dispatches orders and issues parts to job cards. Branch-scoped.',
            'permissions' => ['products.view', 'supersessions.view', 'stock.view', 'stock.receive', 'stock.transfer', 'stock.transfer_receive', 'stock.adjust', 'stock.count', 'stock.hold',
                'stock.issue', 'stock.reserve', 'orders.view', 'orders.deliver', 'workshop.view', 'workshop.parts', 'gate.view'],
        ],
        'Procurement officer' => [
            'description' => 'V4: drafts purchase orders, RFQs and supplier records; manages OEM orders and the partner network.',
            'permissions' => ['products.view', 'stock.view', 'purchase_orders.view', 'purchase_orders.create', 'suppliers.view', 'suppliers.manage', 'suppliers.review',
                'partners.view', 'partners.manage', 'oem_orders.view', 'oem_orders.manage', 'data.all_branches'],
        ],
        'Finance officer' => [
            'description' => 'V4: drafts invoices and credit notes, receives and allocates money, reconciles bank and M-Pesa. Cannot approve.',
            'permissions' => ['customers.view', 'customers.credit_request', 'invoices.view', 'invoices.issue', 'invoices.credit_note', 'invoices.etims', 'payments.view',
                'payments.receive', 'payments.mpesa.view', 'collections.view', 'collections.manage', 'bank.view', 'bank.reconcile', 'insights.cash', 'insights.sales',
                'orders.view', 'data.all_branches'],
        ],
        'Finance approver' => [
            'description' => 'V4: approves and posts — purchase orders, credit notes, credit limits, reversals, supplier bank changes, payroll payment. Maker-checker partner of Finance officer.',
            'permissions' => ['purchase_orders.view', 'purchase_orders.approve', 'suppliers.view', 'suppliers.approve', 'suppliers.bank', 'customers.view',
                'customers.credit_approve', 'customers.credit_approve_high', 'orders.view', 'orders.credit_approve', 'invoices.view', 'invoices.credit_approve', 'invoices.cancel',
                'payments.view', 'payments.reverse', 'bank.view', 'bank.manage', 'payroll.view', 'payroll.approve', 'payroll.pay', 'insights.cash', 'data.all_branches'],
        ],
        'Driver or rider' => [
            'description' => 'V4: delivers and records proof of delivery. Branch-scoped.',
            'permissions' => ['orders.view', 'orders.deliver', 'gate.view'],
        ],
        'Marketing officer' => [
            'description' => 'V4: drafts campaigns and audiences within consent; sees leads. Sending needs approval.',
            'permissions' => ['marketing.view', 'marketing.manage', 'consent.view', 'customers.view', 'leads.view', 'conversations.view', 'data.all_branches'],
        ],
        'Partner or supplier' => [
            'description' => 'V4 portal role (E1.5, Stage 5): RFQ responses and delivery updates. No back-office access until the portal is built.',
            'permissions' => [],
        ],
        'Customer' => [
            'description' => 'V4 portal role (E1.5): own quotes (line approval), orders, invoices, statement, service jobs (estimate authorisation) and quote requests. Portal only — never the back office.',
            'permissions' => ['portal.access', 'portal.accept', 'portal.authorise', 'portal.request'],
        ],
        'Auditor (read-only)' => [
            'description' => 'V4: read-only over finance, audit trail and intelligence. Cannot change anything.',
            'permissions' => ['users.view', 'roles.view', 'audit.view', 'audit.export', 'products.view', 'supersessions.view', 'stock.view', 'stock.export', 'purchase_orders.view',
                'suppliers.view', 'parties.view', 'customers.view', 'pricing.view', 'quotations.view', 'orders.view', 'leads.view_all', 'leads.view', 'lost_sales.view',
                'consent.view', 'oem_orders.view', 'partners.view', 'vehicles.view', 'marketing.view', 'hr.view', 'payroll.view', 'backups.view', 'invoices.view', 'payments.view',
                'collections.view', 'bank.view', 'insights.cash', 'insights.sales', 'insights.all_sellers', 'workshop.view', 'gate.view', 'data.all_branches'],
        ],
        'Platform operator' => [
            'description' => 'V4: runs the platform — releases, backups, integrations health. No business data changes.',
            'permissions' => ['integrations.view', 'integrations.logs', 'backups.view', 'backups.run', 'backups.test', 'audit.view', 'events.view', 'data.all_branches'],
        ],

        // ---- Polparts additions (configurable per tenant, RC-02)
        'Cashier' => [
            'description' => 'Polparts addition: Counter sales to walk-in customers: price lookup, take payment, hand over goods.',
            'permissions' => ['orders.view', 'orders.create', 'orders.counter', 'orders.deliver', 'products.view', 'customers.view', 'invoices.view', 'payments.view', 'payments.receive', 'insights.cash'],
        ],
        'HR officer' => [
            'description' => 'V4: employee records, leave, attendance and payroll inputs (drafts). No payroll approval.',
            'permissions' => ['hr.view', 'hr.manage', 'hr.sensitive', 'hr.settings', 'hr.leave.approve_team', 'hr.leave.approve', 'hr.leave.manage', 'hr.attendance', 'hr.link_users', 'payroll.view', 'payroll.prepare', 'payroll.payslips', 'data.all_branches'],
        ],
        'Payroll officer' => [
            'description' => 'Polparts addition: Prepares payroll and statutory returns. Approval and payment sit with Finance (maker-checker).',
            'permissions' => ['hr.view', 'hr.sensitive', 'payroll.view', 'payroll.prepare', 'payroll.payslips', 'data.all_branches'],
        ],
        'Line manager' => [
            'description' => 'Polparts addition: Approves leave for direct reports and sees the staff directory.',
            'permissions' => ['hr.view', 'hr.leave.approve_team'],
        ],
        'Service advisor' => [
            'description' => 'V4: Bookings, check-in, estimates, customer authorisation, assignment, release.',
            'permissions' => ['workshop.view', 'workshop.manage', 'workshop.lines', 'workshop.release', 'customers.view', 'customers.manage', 'products.view', 'stock.view', 'invoices.view', 'invoices.issue', 'payments.view', 'gate.view', 'gate.passes'],
        ],
        'Technician' => [
            'description' => 'V4: Assigned jobs: start, clock on/off, findings, variations, send to QC.',
            'permissions' => ['workshop.view', 'workshop.technician', 'workshop.lines', 'products.view'],
        ],
        'Workshop controller' => [
            'description' => 'Polparts addition: Runs the floor: assignment, quality check, release.',
            'permissions' => ['workshop.view', 'workshop.manage', 'workshop.lines', 'workshop.technician', 'workshop.qc', 'workshop.release', 'workshop.settings', 'products.view', 'gate.view', 'gate.passes'],
        ],
        'Gate officer' => [
            'description' => 'Polparts addition: Records every vehicle and consignment in and out against gate passes.',
            'permissions' => ['gate.view', 'gate.record'],
        ],
        'Administrator' => [
            'description' => 'Polparts addition: Full access to every module.',
            'permissions' => '*',
        ],
    ],

];
