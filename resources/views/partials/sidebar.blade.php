@php
    $sidebarOnDark = readable_text($brand['accent_color']) === '#ffffff';
    $nav = [
        ['section' => null, 'items' => [
            ['label' => 'Dashboard', 'route' => 'dashboard', 'match' => 'dashboard', 'icon' => 'home'],
            ['label' => 'My tasks',  'route' => 'tasks.index', 'match' => 'tasks.*', 'icon' => 'check', 'keywords' => 'approvals inbox todo sla', 'badge' => 'tasks'],
        ]],
        ['section' => 'Sales', 'items' => [
            ['label' => 'Quotations', 'route' => 'quotations.index', 'match' => 'quotations.*', 'icon' => 'file-text', 'can' => 'quotations.view', 'keywords' => 'quote estimate proforma acceptance'],
            ['label' => 'Counter sale', 'route' => 'orders.counter.create', 'match' => 'orders.counter.*', 'icon' => 'credit-card', 'can' => 'orders.counter', 'keywords' => 'pos walk-in cash sale shop till receipt'],
            ['label' => 'Portal requests', 'route' => 'portal-requests.index', 'match' => 'portal-requests.*', 'icon' => 'inbox', 'can' => 'quotations.view', 'keywords' => 'customer portal quote request enquiry online', 'badge' => 'portal_requests'],
            ['label' => 'Sales orders', 'route' => 'orders.index', 'match' => ['orders.index', 'orders.show'], 'icon' => 'box', 'can' => 'orders.view', 'keywords' => 'so delivery note backorder dispatch'],
            ['label' => 'Leads', 'route' => 'leads.index', 'match' => 'leads.*', 'icon' => 'target', 'can' => 'leads.view', 'keywords' => 'crm pipeline prospects enquiries follow-up'],
            ['label' => 'Conversations', 'route' => 'conversations.index', 'match' => 'conversations.*', 'icon' => 'message', 'can' => 'conversations.view', 'keywords' => 'whatsapp sms email calls inbox thread', 'badge' => 'conversations'],
            ['label' => 'Customers', 'route' => 'customers.index', 'match' => ['customers.*', 'credit-requests.*'], 'icon' => 'users', 'can' => 'customers.view', 'keywords' => 'clients accounts fleet vehicles credit 360'],
            ['label' => 'Pricing', 'route' => 'pricing.index', 'match' => 'pricing.*', 'icon' => 'tag', 'can' => 'pricing.view', 'keywords' => 'price list tier floor margin discount'],
            ['label' => 'Lost sales', 'route' => 'lost-sales.index', 'match' => 'lost-sales.*', 'icon' => 'alert', 'can' => 'lost_sales.view', 'keywords' => 'unmet demand out of stock not found price'],
            ['label' => 'Vehicle sales', 'route' => 'vehicles.index', 'match' => 'vehicles.*', 'icon' => 'car', 'can' => 'vehicles.view', 'keywords' => 'agents commission d-max npr deals'],
            ['label' => 'New quotation', 'route' => 'quotations.create', 'match' => 'never', 'icon' => 'plus', 'can' => 'quotations.create', 'search_only' => true, 'keywords' => 'quote'],
            ['label' => 'Price floors', 'route' => 'pricing.floors', 'match' => 'never', 'icon' => 'tag', 'can' => 'pricing.view', 'search_only' => true, 'keywords' => 'minimum margin'],
        ]],
        ['section' => 'Inventory', 'items' => [
            ['label' => 'Products',       'route' => 'products.index',       'match' => ['products.index', 'products.create', 'products.show', 'products.import'], 'icon' => 'tag', 'can' => 'products.view'],
            ['label' => 'Product lookup', 'route' => 'products.lookup',      'match' => 'products.lookup',      'icon' => 'search',   'can' => 'products.view', 'keywords' => 'part number oem find'],
            ['label' => 'Stock on hand',  'route' => 'stock.index',          'match' => ['stock.index', 'stock.ledger'], 'icon' => 'box', 'can' => 'stock.view'],
            ['label' => 'Stock operations', 'route' => 'stock.operations',   'match' => ['stock.operations', 'stock.documents.*'], 'icon' => 'repeat',
                'can' => ['stock.view', 'stock.receive', 'stock.transfer', 'stock.adjust', 'stock.count', 'stock.issue', 'stock.opening'], 'keywords' => 'transfer adjustment count stocktake issue opening'],
            // Search-only shortcuts (shown only while searching the menu)
            ['label' => 'Transfers',      'route' => ['stock.documents.index', 'transfer'],   'match' => 'never', 'icon' => 'truck',   'can' => ['stock.view', 'stock.transfer'], 'search_only' => true, 'keywords' => 'move branch dispatch'],
            ['label' => 'Adjustments',    'route' => ['stock.documents.index', 'adjustment'], 'match' => 'never', 'icon' => 'sliders', 'can' => ['stock.view', 'stock.adjust'], 'search_only' => true, 'keywords' => 'damage write-off quarantine'],
            ['label' => 'Stock counts',   'route' => ['stock.documents.index', 'count'],      'match' => 'never', 'icon' => 'layers',  'can' => ['stock.view', 'stock.count'], 'search_only' => true, 'keywords' => 'stocktake cycle count variance'],
            ['label' => 'Stock issues',   'route' => ['stock.documents.index', 'issue'],      'match' => 'never', 'icon' => 'send',    'can' => ['stock.view', 'stock.issue'], 'search_only' => true, 'keywords' => 'workshop job card internal'],
            ['label' => 'Opening stock',  'route' => ['stock.documents.index', 'opening'],    'match' => 'never', 'icon' => 'archive', 'can' => ['stock.view', 'stock.opening'], 'search_only' => true, 'keywords' => 'go-live migration balances'],
            ['label' => 'Stock ledger',   'route' => 'stock.ledger',                          'match' => 'never', 'icon' => 'activity', 'can' => 'stock.view', 'search_only' => true, 'keywords' => 'movements history'],
            ['label' => 'Import products','route' => 'products.import',                       'match' => 'never', 'icon' => 'upload',  'can' => 'products.import', 'search_only' => true, 'keywords' => 'excel bulk'],
            ['label' => 'Spec attributes','route' => ['setup.index', 'product-attributes'],   'match' => 'never', 'icon' => 'sliders', 'can' => 'catalogue_setup.view', 'search_only' => true, 'keywords' => 'specification features'],
            ['label' => 'Categories',     'route' => ['setup.index', 'categories'],           'match' => 'never', 'icon' => 'layers',  'can' => 'catalogue_setup.view', 'search_only' => true],
            ['label' => 'Warehouses',     'route' => ['setup.index', 'warehouses'],           'match' => 'never', 'icon' => 'archive', 'can' => 'locations.view', 'search_only' => true, 'keywords' => 'bins branches locations'],
            ['label' => 'My profile',     'route' => 'profile.show',                          'match' => 'never', 'icon' => 'users',   'search_only' => true, 'keywords' => 'password account sessions'],
            ['label' => 'Reservations',   'route' => 'stock.reservations',   'match' => 'stock.reservations',   'icon' => 'lock',     'can' => 'stock.view'],
            ['label' => 'Stock on hold',  'route' => 'stock-holds.index',    'match' => 'stock-holds.*',        'icon' => 'alert', 'can' => 'stock.view'],
            ['label' => 'Stock reports',  'route' => 'stock.reports',        'match' => 'stock.reports*',       'icon' => 'activity', 'can' => 'stock.view'],
            ['label' => 'Supersessions',  'route' => 'supersessions.index',  'match' => 'supersessions.*',      'icon' => 'layers',   'can' => 'supersessions.view', 'keywords' => 'replaced replacement chain superseded'],
            ['label' => 'Setup',          'route' => 'setup.hub',            'match' => 'setup.*',              'icon' => 'sliders',  'can' => ['locations.view', 'catalogue_setup.view']],
        ]],
        ['section' => 'Purchasing', 'items' => [
            ['label' => 'Purchase orders', 'route' => 'purchase-orders.index', 'match' => 'purchase-orders.*', 'icon' => 'file-text', 'can' => 'purchase_orders.view', 'keywords' => 'lpo buy order procurement'],
            ['label' => 'Goods received',  'route' => ['stock.documents.index', 'receipt'], 'match' => 'never', 'icon' => 'download', 'can' => ['stock.view', 'stock.receive'], 'keywords' => 'grn receipt delivery'],
            ['label' => 'Isuzu EA orders', 'route' => 'oem.index', 'match' => 'oem.*', 'icon' => 'truck', 'can' => 'oem_orders.view', 'keywords' => 'distributor backorder eta oem iea'],
            ['label' => 'Partners',        'route' => 'partners.index', 'match' => 'partners.*', 'icon' => 'handshake', 'can' => 'partners.view', 'keywords' => 'dealers rfq sourcing network'],
            ['label' => 'Suppliers',       'route' => 'suppliers.index', 'match' => 'suppliers.*', 'icon' => 'truck', 'can' => 'suppliers.view', 'keywords' => 'vendor onboarding kra pin tax compliance'],
            ['label' => 'Parties',         'route' => 'parties.index', 'match' => 'parties.*', 'icon' => 'users', 'can' => 'parties.view', 'keywords' => 'contacts directory customers duplicates merge'],
        ]],
        ['section' => 'Marketing', 'items' => [
            ['label' => 'Weekly plans', 'route' => 'marketing.index', 'match' => 'marketing.*', 'icon' => 'megaphone', 'can' => 'marketing.view', 'keywords' => 'campaign sms whatsapp blast promotion'],
            ['label' => 'Consent & privacy', 'route' => 'consent.index', 'match' => 'consent.*', 'icon' => 'shield', 'can' => 'consent.view', 'keywords' => 'opt-out data protection dpa gdpr dsr suppression'],
        ]],
        ['section' => 'People', 'items' => [
            ['label' => 'My HR',        'route' => 'my-hr', 'match' => 'my-hr*', 'icon' => 'home', 'if' => fn () => auth()->user()?->employee !== null, 'keywords' => 'my payslip leave p9 profile self service'],
            ['label' => 'Employees',    'route' => 'hr.employees.index', 'match' => ['hr.employees.*', 'hr.events.*'], 'icon' => 'users', 'can' => 'hr.view', 'keywords' => 'staff hr directory personnel'],
            ['label' => 'Leave',        'route' => 'hr.leave.index', 'match' => 'hr.leave.*', 'icon' => 'calendar', 'can' => 'hr.leave.approve_team', 'keywords' => 'annual sick maternity off holiday'],
            ['label' => 'Attendance',   'route' => 'hr.attendance.index', 'match' => 'hr.attendance.*', 'icon' => 'clock', 'can' => 'hr.attendance', 'keywords' => 'register clock overtime absent'],
            ['label' => 'Payroll',      'route' => 'payroll.index', 'match' => ['payroll.index', 'payroll.show', 'payroll.payslip*'], 'icon' => 'credit-card', 'can' => 'payroll.view', 'keywords' => 'salary paye nssf shif housing levy p10 p9 payslip'],
            ['label' => 'Payroll setup','route' => 'payroll.settings', 'match' => 'payroll.settings', 'icon' => 'sliders', 'can' => 'payroll.settings', 'keywords' => 'pay items statutory tables bands'],
            ['label' => 'Departments',  'route' => 'hr.departments', 'match' => 'hr.departments', 'icon' => 'building', 'can' => 'hr.settings'],
        ]],
        ['section' => 'Workshop', 'items' => [
            ['label' => 'Bay board',  'route' => 'workshop.jobs.index', 'match' => 'workshop.jobs.*', 'icon' => 'wrench', 'can' => 'workshop.view', 'keywords' => 'job card service repair booking technician'],
            ['label' => 'Gate',       'route' => 'gate.index', 'match' => 'gate.*', 'icon' => 'shield', 'can' => 'gate.view', 'keywords' => 'gate pass security custody in out vehicles on site'],
            ['label' => 'Bays',       'route' => 'workshop.bays', 'match' => 'workshop.bays*', 'icon' => 'sliders', 'can' => 'workshop.settings'],
        ]],
        ['section' => 'Finance', 'items' => [
            ['label' => 'Invoices',      'route' => 'invoices.index', 'match' => 'invoices.*', 'icon' => 'file-text', 'can' => 'invoices.view', 'keywords' => 'tax invoice etims kra credit note'],
            ['label' => 'Receipts',      'route' => 'payments.index', 'match' => 'payments.*', 'icon' => 'credit-card', 'can' => 'payments.view', 'keywords' => 'payment receipt mpesa cash cheque allocation'],
            ['label' => 'Cash today',    'route' => 'insights.cash', 'match' => 'insights.cash', 'icon' => 'banknote', 'can' => 'insights.cash', 'keywords' => 'dashboard receipts takings daily cash position'],
            ['label' => 'Sales analytics','route' => 'insights.sales', 'match' => 'insights.sales', 'icon' => 'trending-up', 'can' => 'insights.sales', 'keywords' => 'revenue margin forecast trend top products customers'],
            ['label' => 'Collections',   'route' => 'collections.aging', 'match' => 'collections.*', 'icon' => 'clock', 'can' => 'collections.view', 'keywords' => 'aging debtors statement overdue promise'],
            ['label' => 'Bank reconciliation', 'route' => 'bank.index', 'match' => 'bank.*', 'icon' => 'landmark', 'can' => 'bank.view', 'keywords' => 'bank statement mpesa reconcile match deposit'],
        ]],
        ['section' => 'Payments', 'items' => [
            ['label' => 'M-Pesa',       'route' => 'payments.mpesa.index',            'match' => 'payments.mpesa.*',                          'icon' => 'credit-card', 'can' => 'payments.mpesa.view'],
        ]],
        ['section' => 'Administration', 'items' => [
            ['label' => 'Users',        'route' => 'users.index',                     'match' => 'users.*',                                   'icon' => 'users',    'can' => 'users.view'],
            ['label' => 'Emergency access', 'route' => 'access.break-glass.index', 'match' => 'access.break-glass.*', 'icon' => 'shield', 'can' => ['access.break_glass', 'access.review'], 'keywords' => 'break glass elevated access review'],
            ['label' => 'Access review', 'route' => 'access.reviews.index', 'match' => 'access.reviews.*', 'icon' => 'shield', 'can' => 'access.review', 'keywords' => 'segregation duties sod conflicts access recertification'],
            ['label' => 'Roles',        'route' => 'roles.index',                     'match' => 'roles.*',                                   'icon' => 'key',      'can' => 'roles.view'],
            ['label' => 'Branding',     'route' => ['settings.edit', 'branding'],     'match' => 'settings.edit', 'param' => 'branding',     'icon' => 'palette',  'can' => 'settings.manage'],
            ['label' => 'Organisation', 'route' => ['settings.edit', 'organization'], 'match' => 'settings.edit', 'param' => 'organization', 'icon' => 'building', 'can' => 'settings.manage'],
            ['label' => 'Preferences',  'route' => ['settings.edit', 'preferences'],  'match' => 'settings.edit', 'param' => 'preferences',  'icon' => 'sliders',  'can' => 'settings.manage'],
            ['label' => 'Tenants',      'route' => 'tenants.index',                   'match' => 'tenants.*',                                 'icon' => 'building', 'can' => 'tenants.manage', 'keywords' => 'companies multi-tenant modules domains suspend'],
            ['label' => 'Integrations', 'route' => 'integrations.index',              'match' => 'integrations.*',                            'icon' => 'plug',     'can' => 'integrations.view'],
            ['label' => 'API clients',  'route' => 'api-clients.index',               'match' => 'api-clients.*',                             'icon' => 'code',     'can' => 'api_clients.manage'],
            ['label' => 'Backups',      'route' => 'backups.index', 'match' => 'backups.*', 'icon' => 'archive', 'can' => 'backups.view', 'keywords' => 'restore recovery disaster rpo rto'],
            ['label' => 'Event queue',  'route' => 'events.index', 'match' => 'events.*', 'icon' => 'repeat', 'can' => 'events.view', 'keywords' => 'outbox dead letter retry'],
            ['label' => 'Audit logs',   'route' => 'audit.index',                     'match' => 'audit.*',                                   'icon' => 'activity', 'can' => 'audit.view'],
        ]],
    ];
@endphp
<aside class="sidebar" id="sidebar" aria-label="Main navigation">
    <div class="sidebar-head">
        <a href="{{ route('dashboard') }}" class="brand">@include('partials.logo', ['on' => $sidebarOnDark ? 'dark' : 'light'])</a>
        <button type="button" class="btn btn-ghost btn-icon close-btn" data-sidebar-close aria-label="Close menu"><x-icon name="x"/></button>
    </div>

    <div class="sidebar-search">
        <x-icon name="search"/>
        <input type="search" placeholder="Search menu" aria-label="Search the menu" autocomplete="off" spellcheck="false" data-nav-search>
        <kbd title="Press / to search the menu">/</kbd>
    </div>

    <nav class="sidebar-nav" data-nav>
        @foreach ($nav as $group)
            @php
                $items = array_filter($group['items'], fn ($i) => (! isset($i['can']) || auth()->user()->canAny((array) $i['can'])) && (! isset($i['if']) || ($i['if'])()));
            @endphp
            @continue(empty($items))
            <div class="nav-group" data-nav-group>
                @if ($group['section'])<div class="nav-section">{{ $group['section'] }}</div>@endif
                @foreach ($items as $item)
                    @php
                        $active = request()->routeIs(...(array) $item['match']) && (! isset($item['param']) || request()->route('tab') === $item['param']);
                        $url    = is_array($item['route']) ? route($item['route'][0], $item['route'][1]) : route($item['route']);
                    @endphp
                    <a href="{{ $url }}" class="nav-link {{ $active ? 'active' : '' }} {{ ! empty($item['search_only']) ? 'search-only' : '' }}" @if ($active) aria-current="page" @endif
                       data-nav-item data-keywords="{{ strtolower(($group['section'] ?? '') . ' ' . ($item['keywords'] ?? '')) }}" @if (! empty($item['search_only'])) hidden @endif>
                        <x-icon :name="$item['icon']"/><span>{{ $item['label'] }}</span>
                        @if (($item['badge'] ?? null) === 'tasks' && ($openTasks = app(\App\Support\NavCounts::class)->tasks()))<em class="nav-badge">{{ $openTasks > 99 ? '99+' : $openTasks }}</em>@endif
                        @if (($item['badge'] ?? null) === 'portal_requests' && ($openReq = \App\Models\PortalRequest::whereIn('status', ['submitted', 'in_review'])->count()))<em class="nav-badge">{{ $openReq > 99 ? '99+' : $openReq }}</em>@endif
                        @if (($item['badge'] ?? null) === 'conversations' && ($unreadConv = app(\App\Support\NavCounts::class)->conversations()))<em class="nav-badge">{{ $unreadConv > 99 ? '99+' : $unreadConv }}</em>@endif
                    </a>
                @endforeach
            </div>
        @endforeach
        <p class="nav-empty" data-nav-empty hidden>No menu item matches.</p>
    </nav>

    <div class="sidebar-foot">{{ $brand['system_name'] }}</div>
</aside>
