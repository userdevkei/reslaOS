<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Catalogue\PartLookupController;
use App\Http\Controllers\Catalogue\ProductAttachmentController;
use App\Http\Controllers\Catalogue\ProductController;
use App\Http\Controllers\Catalogue\ProductFitmentController;
use App\Http\Controllers\Catalogue\ProductImageController;
use App\Http\Controllers\Catalogue\ProductNumberController;
use App\Http\Controllers\Catalogue\ProductSpecController;
use App\Http\Controllers\Catalogue\ProductTransferController;
use App\Http\Controllers\Catalogue\SupersessionController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Integrations\ApiClientController;
use App\Http\Controllers\Integrations\IntegrationController;
use App\Http\Controllers\Integrations\IntegrationLogController;
use App\Http\Controllers\Payments\MpesaController;
use App\Http\Controllers\Profile\ProfileController;
use App\Http\Controllers\Workflow\EventController;
use App\Http\Controllers\Workflow\NotificationController;
use App\Http\Controllers\Workflow\TaskController;
use App\Http\Controllers\Workflow\WorkflowController;
use App\Http\Controllers\Purchasing\PurchaseOrderController;
use App\Http\Controllers\Stock\StockController;
use App\Http\Controllers\Stock\StockDocumentController;
use App\Http\Controllers\Stock\StockReportController;
use App\Http\Controllers\Parties\PartyController;
use App\Http\Controllers\Pricing\PriceListController;
use App\Http\Controllers\Sales\CustomerController;
use App\Http\Controllers\Sales\QuotationController;
use App\Http\Controllers\Sales\SalesOrderController;
use App\Http\Controllers\Purchasing\SupplierController;
use App\Http\Controllers\Roles\RoleController;
use App\Http\Controllers\Settings\SettingsController;
use App\Http\Controllers\Setup\SetupController;
use App\Http\Controllers\Users\UserController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:20,1');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.email');

    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.store');
});

// Customer portal (E1.5 / FR-06): customer logins only; isolation by customer, never by branch.
Route::middleware(['auth', 'active', 'portal'])->prefix('portal')->name('portal.')->controller(\App\Http\Controllers\Portal\PortalController::class)->group(function () {
    Route::get('/', 'dashboard')->name('dashboard');
    Route::get('/quotations', 'quotes')->name('quotes.index');
    Route::get('/quotations/{id}', 'quote')->name('quotes.show');
    Route::get('/quotations/{id}/pdf', 'quotePdf')->name('quotes.pdf');
    Route::post('/quotations/{id}/accept', 'acceptQuote')->middleware('throttle:10,1')->name('quotes.accept');
    Route::get('/orders', 'orders')->name('orders.index');
    Route::get('/orders/{id}', 'order')->name('orders.show');
    Route::get('/orders/{id}/pdf', 'orderPdf')->name('orders.pdf');
    Route::get('/invoices', 'invoices')->name('invoices.index');
    Route::get('/invoices/{id}/pdf', 'invoicePdf')->name('invoices.pdf');
    Route::get('/statement', 'statement')->name('statement');
    Route::get('/service', 'jobs')->name('jobs.index');
    Route::get('/service/{id}', 'job')->name('jobs.show');
    Route::post('/service/{id}/authorise', 'authoriseJob')->middleware('throttle:10,1')->name('jobs.authorise');
    Route::get('/requests', 'requests')->name('requests.index');
    Route::get('/requests/new', 'createRequest')->name('requests.create');
    Route::post('/requests', 'storeRequest')->middleware('throttle:10,1')->name('requests.store');
    Route::get('/requests/{id}', 'showRequest')->name('requests.show');
    Route::post('/requests/{id}/cancel', 'cancelRequest')->name('requests.cancel');
    Route::get('/account', 'account')->name('account');
});

Route::middleware(['auth', 'active', 'staff'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/dashboard/kpis', [\App\Http\Controllers\KpiController::class, 'index'])->name('kpis.index');
    Route::put('/dashboard/kpis', [\App\Http\Controllers\KpiController::class, 'update'])->middleware('can:dashboard.kpis')->name('kpis.update');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Users
    Route::prefix('users')->name('users.')->controller(UserController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:users.view')->name('index');
        Route::get('/data', 'data')->middleware('can:users.view')->name('data');
        Route::get('/create', 'create')->middleware('can:users.create')->name('create');
        Route::post('/', 'store')->middleware('can:users.create')->name('store');
        Route::get('/sheet/template', 'template')->middleware('can:users.create')->name('template');
        Route::get('/sheet/export', 'export')->middleware(['can:users.view', 'export.purpose'])->name('export');
        Route::post('/import', 'import')->middleware(['can:users.create', 'can:users.update', 'throttle:10,1'])->name('import');
        Route::get('/{user}/edit', 'edit')->middleware('can:users.update')->name('edit');
        Route::put('/{user}', 'update')->middleware('can:users.update')->name('update');
        Route::delete('/{user}', 'destroy')->middleware('can:users.delete')->name('destroy');
        Route::post('/{user}/restore', 'restore')->withTrashed()->middleware('can:users.restore')->name('restore');
        Route::post('/{user}/send-reset-link', 'sendResetLink')->middleware(['can:users.update', 'throttle:6,1'])->name('reset-link');
    });

    // Roles & permissions
    Route::prefix('roles')->name('roles.')->controller(RoleController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:roles.view')->name('index');
        Route::get('/create', 'create')->middleware('can:roles.create')->name('create');
        Route::post('/', 'store')->middleware('can:roles.create')->name('store');
        Route::get('/{role}/edit', 'edit')->middleware('can:roles.view')->name('edit');
        Route::put('/{role}', 'update')->middleware('can:roles.update')->name('update');
        Route::delete('/{role}', 'destroy')->middleware('can:roles.delete')->name('destroy');
    });

    // FND-03: tasks, notifications, workflow transitions, event queue
    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::get('/tasks/data', [TaskController::class, 'data'])->name('tasks.data');
    Route::post('/tasks', [TaskController::class, 'store'])->middleware('can:tasks.manage')->name('tasks.store');
    Route::post('/tasks/{task}/{action}', [TaskController::class, 'action'])->whereIn('action', ['claim', 'complete', 'cancel', 'reassign'])->name('tasks.action');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{notification}', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/workflow/{workflow}/{id}/{transition}', [WorkflowController::class, 'transition'])->name('workflow.transition');
    Route::prefix('admin/events')->name('events.')->controller(EventController::class)->group(function () {
        Route::middleware('can:events.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/data', 'data')->name('data');
            Route::get('/{event}', 'show')->name('show');
        });
        Route::post('/retry-dead', 'retryDead')->middleware('can:events.manage')->name('retry-dead');
        Route::post('/{event}/retry', 'retry')->middleware('can:events.manage')->name('retry');
    });

    // My profile (every signed-in user; no permission needed)
    Route::prefix('profile')->name('profile.')->controller(ProfileController::class)->group(function () {
        Route::put('/', 'update')->name('update');
        Route::put('/password', 'password')->middleware('throttle:6,1')->name('password');
        Route::delete('/sessions', 'logoutOthers')->middleware('throttle:6,1')->name('sessions.destroy');
        Route::get('/{tab?}', 'show')->whereIn('tab', array_keys(ProfileController::TABS))->name('show');
    });

    // Product master (M003)
    Route::prefix('products')->name('products.')->group(function () {
        Route::middleware('can:products.view')->group(function () {
            Route::get('/', [ProductController::class, 'index'])->name('index');
            Route::get('/data', [ProductController::class, 'data'])->name('data');
            Route::get('/search', [ProductController::class, 'search'])->name('search');
            Route::get('/lookup', PartLookupController::class)->name('lookup');
        });

        Route::get('/export', [ProductTransferController::class, 'export'])->middleware('can:products.export')->name('export');
        Route::middleware('can:products.import')->group(function () {
            Route::get('/import', [ProductTransferController::class, 'create'])->name('import');
            Route::post('/import', [ProductTransferController::class, 'store'])->middleware('throttle:10,1')->name('import.store');
            Route::get('/import/template', [ProductTransferController::class, 'template'])->name('import.template');
        });

        Route::middleware('can:products.create')->group(function () {
            Route::get('/create', [ProductController::class, 'create'])->name('create');
            Route::post('/', [ProductController::class, 'store'])->name('store');
        });

        Route::middleware('can:products.update')->group(function () {
            Route::put('/{product}', [ProductController::class, 'update'])->name('update');
            Route::put('/{product}/status', [ProductController::class, 'status'])->name('status');
            Route::put('/{product}/specs', [ProductSpecController::class, 'update'])->name('specs.update');
            Route::post('/{product}/numbers', [ProductNumberController::class, 'store'])->name('numbers.store');
            Route::delete('/{product}/numbers/{number}', [ProductNumberController::class, 'destroy'])->name('numbers.destroy');
            Route::post('/{product}/fitment', [ProductFitmentController::class, 'store'])->name('fitment.store');
            Route::delete('/{product}/fitment/{fitment}', [ProductFitmentController::class, 'destroy'])->name('fitment.destroy');
            Route::post('/{product}/images', [ProductImageController::class, 'store'])->name('images.store');
            Route::put('/{product}/images/{image}', [ProductImageController::class, 'update'])->name('images.update');
            Route::delete('/{product}/images/{image}', [ProductImageController::class, 'destroy'])->name('images.destroy');
            Route::post('/{product}/documents', [ProductAttachmentController::class, 'store'])->name('documents.store');
            Route::delete('/{product}/documents/{attachment}', [ProductAttachmentController::class, 'destroy'])->name('documents.destroy');
        });
        Route::put('/{product}/fitment/{fitment}/verify', [ProductFitmentController::class, 'verify'])->middleware('can:products.fitment_verify')->name('fitment.verify');
        Route::delete('/{product}', [ProductController::class, 'destroy'])->middleware('can:products.delete')->name('destroy');

        Route::middleware('can:products.view')->group(function () {
            Route::get('/{product}/documents/{attachment}', [ProductAttachmentController::class, 'show'])->name('documents.show');
            Route::get('/{product}/{tab?}', [ProductController::class, 'show'])->whereIn('tab', array_keys(ProductController::TABS))->name('show');
        });
    });

    // ===================== Patch 4: CRM, consent, sourcing, marketing =====================
    Route::prefix('leads')->name('leads.')->controller(\App\Http\Controllers\Crm\LeadController::class)->group(function () {
        Route::middleware('can:leads.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/data', 'data')->name('data');
        });
        Route::middleware('can:leads.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('/{lead}', 'update')->name('update');
            Route::post('/{lead}/log', 'log')->name('log');
            Route::post('/{lead}/lose', 'lose')->name('lose');
            Route::post('/{lead}/defer', 'defer')->name('defer');
            Route::post('/{lead}/win', 'win')->name('win');
            Route::post('/{lead}/convert', 'convert')->name('convert');
        });
        Route::get('/{lead}', 'show')->middleware('can:leads.view')->name('show');
    });

    Route::prefix('lost-sales')->name('lost-sales.')->controller(\App\Http\Controllers\Crm\LostSaleController::class)->group(function () {
        Route::middleware('can:lost_sales.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/data', 'data')->name('data');
            Route::get('/report', 'report')->name('report');
        });
        Route::middleware('can:lost_sales.capture')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::post('/{lostSale}/status', 'status')->name('status');
        });
    });

    Route::prefix('conversations')->name('conversations.')->controller(\App\Http\Controllers\Crm\ConversationController::class)->group(function () {
        Route::middleware('can:conversations.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{conversation}', 'show')->name('show');
            Route::get('/{conversation}/messages', 'messages')->name('messages');
        });
        Route::middleware('can:conversations.reply')->group(function () {
            Route::post('/{conversation}/send', 'send')->middleware('throttle:60,1')->name('send');
            Route::post('/{conversation}/log', 'log')->name('log');
            Route::post('/{conversation}/call', 'call')->middleware(['can:comms.call', 'throttle:10,1'])->name('call');
        });
        Route::middleware('can:conversations.assign')->group(function () {
            Route::post('/{conversation}/assign', 'assign')->name('assign');
            Route::post('/{conversation}/link', 'link')->name('link');
        });
    });

    Route::prefix('consent')->name('consent.')->controller(\App\Http\Controllers\Crm\ConsentController::class)->group(function () {
        Route::middleware('can:consent.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/parties/{party}', 'party')->name('party');
            Route::get('/records/{consent}/evidence', 'evidence')->name('evidence');
        });
        Route::middleware('can:consent.manage')->group(function () {
            Route::post('/parties/{party}', 'record')->name('record');
            Route::post('/suppressions', 'suppress')->name('suppress');
            Route::delete('/suppressions/{suppression}', 'unsuppress')->name('unsuppress');
        });
        Route::middleware('can:consent.dsr')->group(function () {
            Route::get('/parties/{party}/export', 'export')->middleware('export.purpose')->name('export');
            Route::post('/requests', 'requestStore')->name('requests.store');
            Route::get('/requests/{dsr}', 'requestShow')->name('requests.show');
            Route::put('/requests/{dsr}', 'requestUpdate')->name('requests.update');
        });
    });

    Route::prefix('isuzu-orders')->name('oem.')->controller(\App\Http\Controllers\Crm\OemOrderController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:oem_orders.view')->name('index');
        Route::middleware('can:oem_orders.manage')->group(function () {
            Route::get('/build', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('/import', 'import')->middleware('throttle:20,1')->name('import');
            Route::post('/{oem}/submit', 'submit')->name('submit');
            Route::put('/{oem}', 'update')->name('update');
            Route::post('/{oem}/close', 'close')->name('close');
        });
        Route::get('/{oem}', 'show')->middleware('can:oem_orders.view')->name('show');
    });

    Route::prefix('partners')->name('partners.')->controller(\App\Http\Controllers\Crm\PartnerController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:partners.view')->name('index');
        Route::middleware('can:partners.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('/{partner}', 'update')->name('update');
            Route::post('/{partner}/status', 'status')->name('status');
            Route::get('/rfqs/create', 'rfqCreate')->name('rfqs.create');
            Route::post('/rfqs', 'rfqStore')->name('rfqs.store');
            Route::post('/rfqs/{rfq}/invite', 'rfqInvite')->middleware('throttle:20,1')->name('rfqs.invite');
            Route::post('/rfqs/{rfq}/offers', 'rfqOffer')->name('rfqs.offer');
            Route::post('/rfqs/{rfq}/cancel', 'rfqCancel')->name('rfqs.cancel');
        });
        Route::post('/rfqs/{rfq}/award', 'rfqAward')->middleware('can:partners.award')->name('rfqs.award');
        Route::middleware('can:partners.view')->group(function () {
            Route::get('/rfqs/{rfq}', 'rfqShow')->name('rfqs.show');
            Route::get('/{partner}', 'show')->name('show');
        });
    });

    Route::prefix('vehicles')->name('vehicles.')->controller(\App\Http\Controllers\Crm\VehicleController::class)->group(function () {
        Route::middleware('can:vehicles.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/agents', 'agents')->name('agents');
            Route::get('/commissions', 'commissions')->name('commissions');
        });
        Route::middleware('can:vehicles.manage')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::put('/{deal}', 'update')->name('update');
            Route::post('/{deal}/advance', 'advance')->name('advance');
            Route::post('/{deal}/invoice', 'invoice')->middleware('can:invoices.issue')->name('invoice');
        });
        Route::middleware('can:vehicles.agents')->group(function () {
            Route::post('/agents', 'agentSave')->name('agents.store');
            Route::put('/agents/{agent}', 'agentUpdate')->name('agents.update');
        });
        Route::middleware('can:vehicles.commission_approve')->group(function () {
            Route::post('/commissions/{commission}/approve', 'commissionApprove')->name('commissions.approve');
            Route::post('/commissions/{commission}/pay', 'commissionPay')->name('commissions.pay');
        });
        Route::get('/{deal}', 'show')->middleware('can:vehicles.view')->name('show');
    });

    Route::prefix('marketing')->name('marketing.')->controller(\App\Http\Controllers\Crm\MarketingController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:marketing.view')->name('index');
        Route::middleware('can:marketing.manage')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::put('/{plan}', 'update')->name('update');
            Route::post('/{plan}/activities', 'activityStore')->name('activities.store');
            Route::put('/{plan}/activities/{activity}', 'activityUpdate')->name('activities.update');
            Route::post('/{plan}/activities/{activity}/result', 'result')->name('activities.result');
            Route::get('/{plan}/activities/{activity}/preview', 'preview')->name('activities.preview');
        });
        Route::post('/{plan}/activities/{activity}/send', 'send')->middleware(['can:marketing.send', 'throttle:10,1'])->name('activities.send');
        Route::get('/{plan}', 'show')->middleware('can:marketing.view')->name('show');
    });

    // M011 Customers 360
    Route::prefix('customers')->name('customers.')->controller(CustomerController::class)->group(function () {
        Route::middleware('can:customers.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/data', 'data')->name('data');
            Route::get('/sheet/template', 'template')->name('template');
            Route::get('/sheet/export', 'export')->middleware('export.purpose')->name('export');
        });
        Route::post('/import', 'import')->middleware(['can:customers.manage', 'throttle:10,1'])->name('import');
        Route::get('/search', 'search')->middleware('throttle:120,1')->name('search');   // quotation form (quotations.create)
        Route::middleware('can:customers.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('/{customer}', 'update')->name('update');
            Route::post('/{customer}/contacts', 'contactStore')->name('contacts.store');
            Route::delete('/{customer}/contacts/{contact}', 'contactDestroy')->name('contacts.destroy');
            Route::post('/{customer}/relationships', 'relationshipStore')->name('relationships.store');
            Route::delete('/{customer}/relationships/{relationship}', 'relationshipDestroy')->name('relationships.destroy');
            Route::post('/{customer}/vehicles', 'vehicleStore')->name('vehicles.store');
            Route::put('/{customer}/vehicles/{vehicle}', 'vehicleUpdate')->name('vehicles.update');
            Route::post('/{customer}/notes', 'noteStore')->name('notes.store');
        });
        Route::post('/{customer}/status', 'status')->middleware('can:customers.hold')->name('status');
        Route::post('/{customer}/credit', 'creditStore')->middleware('can:customers.credit_request')->name('credit.store');
        Route::middleware('can:pricing.manage')->group(function () {
            Route::post('/{customer}/prices', 'priceStore')->name('prices.store');
            Route::delete('/{customer}/prices/{price}', 'priceDestroy')->name('prices.destroy');
        });
        Route::middleware('can:customers.view')->group(function () {
            Route::get('/{customer}/vehicles.json', 'vehicles')->name('vehicles');
            Route::get('/{customer}/{tab?}', 'show')->whereIn('tab', array_keys(CustomerController::TABS))->name('show');
        });
    });
    Route::get('credit-requests/{creditRequest}', [CustomerController::class, 'creditRequest'])->middleware('can:customers.view')->name('credit-requests.show');

    // M013 Pricing
    Route::prefix('pricing')->name('pricing.')->controller(PriceListController::class)->group(function () {
        Route::middleware('can:pricing.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/floors', 'floors')->name('floors');
            Route::get('/lists/{list}', 'show')->name('show');
            Route::get('/lists/{list}/items', 'items')->name('items');
            Route::get('/lists/{list}/template', 'template')->name('template');
        });
        Route::middleware('can:pricing.manage')->group(function () {
            Route::post('/lists', 'store')->name('store');
            Route::put('/lists/{list}', 'update')->name('update');
            Route::post('/lists/{list}/items', 'itemStore')->name('items.store');
            Route::delete('/lists/{list}/items/{item}', 'itemDestroy')->name('items.destroy');
            Route::post('/lists/{list}/adjust', 'adjust')->name('adjust');
            Route::post('/lists/{list}/import', 'import')->middleware('throttle:20,1')->name('import');
            Route::post('/floors', 'floorStore')->name('floors.store');
            Route::delete('/floors/{floor}', 'floorDestroy')->name('floors.destroy');
        });
    });

    // M007 Quotations
    Route::prefix('quotations')->name('quotations.')->controller(QuotationController::class)->group(function () {
        Route::middleware('can:quotations.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/data', 'data')->name('data');
            Route::get('/open-lines', 'openLines')->name('open-lines');
        });
        Route::middleware('can:quotations.create')->group(function () {
            Route::get('/lookup', 'lookup')->middleware('throttle:240,1')->name('lookup');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('/{quotation}', 'update')->name('update');
            Route::post('/{quotation}/revise', 'revise')->name('revise');
        });
        Route::post('/{quotation}/accept', 'accept')->middleware(['can:quotations.accept', 'throttle:30,1'])->name('accept');
        Route::middleware('can:quotations.view')->group(function () {
            Route::get('/{quotation}/pdf', 'print')->name('print');
            Route::get('/{quotation}/acceptances/{acceptance}/evidence', 'evidence')->name('evidence');
            Route::get('/{quotation}', 'show')->name('show');
        });
    });

    // E1.5 Portal quote requests (back office)
    Route::prefix('portal-requests')->name('portal-requests.')->controller(\App\Http\Controllers\Sales\PortalRequestController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:quotations.view')->name('index');
        Route::get('/{portalRequest}', 'show')->middleware('can:quotations.view')->name('show');
        Route::post('/{portalRequest}/quote', 'quote')->middleware('can:quotations.create')->name('quote');
        Route::post('/{portalRequest}/close', 'close')->middleware('can:quotations.create')->name('close');
    });

    // M008 Sales orders
    // Counter (walk-in) sale — registered before /orders/{order} so "counter" is not read as an order id.
    Route::prefix('orders/counter')->name('orders.counter.')->controller(\App\Http\Controllers\Sales\CounterSaleController::class)
        ->middleware(['can:orders.counter', 'can:orders.create'])->group(function () {
            Route::get('/', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:60,1')->name('store');
            Route::get('/lookup', 'lookup')->middleware('throttle:600,1')->name('lookup');
        });
    Route::prefix('orders')->name('orders.')->controller(SalesOrderController::class)->group(function () {
        Route::middleware('can:orders.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/data', 'data')->name('data');
            Route::get('/{order}/pdf', 'print')->name('print');
            Route::get('/{order}/deliveries/{delivery}/pdf', 'delivery')->name('delivery');
            Route::get('/{order}', 'show')->name('show');
        });
        Route::middleware('can:orders.create')->group(function () {
            Route::put('/{order}', 'update')->name('update');
            Route::post('/{order}/allocate', 'allocate')->name('allocate');
            Route::post('/{order}/lines/{line}/release', 'release')->name('release');
        });
        Route::post('/{order}/deliver', 'deliver')->middleware(['can:orders.deliver', 'throttle:30,1'])->name('deliver');
    });

    // M006 suppliers (identity on the shared party; status via the supplier_onboarding workflow)
    Route::prefix('suppliers')->name('suppliers.')->controller(SupplierController::class)->group(function () {
        Route::middleware('can:suppliers.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/data', 'data')->name('data');
        });
        Route::middleware('can:suppliers.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('/{supplier}', 'update')->name('update');
            Route::post('/{supplier}/contacts', 'contactStore')->name('contacts.store');
            Route::put('/{supplier}/contacts/{contact}', 'contactUpdate')->name('contacts.update');
            Route::delete('/{supplier}/contacts/{contact}', 'contactDestroy')->name('contacts.destroy');
            Route::post('/{supplier}/documents', 'documentStore')->middleware('throttle:30,1')->name('documents.store');
        });
        Route::post('/{supplier}/documents/{document}/{decision}', 'documentVerify')->whereIn('decision', ['verify', 'reject'])->middleware('can:suppliers.approve')->name('documents.verify');
        Route::post('/{supplier}/reviews', 'reviewStore')->middleware('can:suppliers.review')->name('reviews.store');
        Route::middleware('can:suppliers.view')->group(function () {
            Route::get('/{supplier}/documents/{document}', 'documentShow')->name('documents.show');
            Route::get('/{supplier}/{tab?}', 'show')->whereIn('tab', array_keys(SupplierController::TABS))->name('show');
        });
    });

    // FND-02 party directory
    Route::prefix('parties')->name('parties.')->controller(PartyController::class)->group(function () {
        Route::middleware('can:parties.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/data', 'data')->name('data');
        });
        Route::get('/check', 'check')->middleware('throttle:120,1')->name('check');   // used by party & supplier forms
        Route::middleware('can:parties.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('/{party}', 'update')->name('update');
            Route::post('/{party}/contacts', 'contactStore')->name('contacts.store');
            Route::delete('/{party}/contacts/{contact}', 'contactDestroy')->name('contacts.destroy');
        });
        Route::post('/{party}/merge', 'merge')->middleware('can:parties.merge')->name('merge');
        Route::get('/{party}', 'show')->middleware('can:parties.view')->name('show');
    });

    // Purchasing: LPOs (stock moves only when a GRN is posted)
    Route::prefix('purchase-orders')->name('purchase-orders.')->controller(PurchaseOrderController::class)->group(function () {
        Route::middleware('can:purchase_orders.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/data', 'data')->name('data');
        });
        Route::middleware('can:purchase_orders.create')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('/{po}', 'update')->name('update');
        });
        Route::post('/{po}/{action}', 'action')->whereIn('action', ['submit', 'approve', 'reject', 'cancel', 'close', 'receive'])->name('action');
        Route::middleware('can:purchase_orders.view')->group(function () {
            Route::get('/{po}/print', 'print')->name('print');
            Route::get('/{po}', 'show')->name('show');
        });
    });

    // Stock (M004/M005): on hand, ledger, reservations, operations, reports
    // FR-12 stock holds / quarantine
    Route::prefix('stock/holds')->name('stock-holds.')->controller(\App\Http\Controllers\Stock\StockHoldController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:stock.view')->name('index');
        Route::post('/', 'store')->middleware('can:stock.hold')->name('store');
        Route::post('/{hold}/request', 'requestRelease')->middleware('can:stock.hold')->name('request');
        Route::post('/{hold}/approve', 'approve')->middleware('can:stock.hold_release')->name('approve');
    });

    Route::prefix('stock')->name('stock.')->group(function () {
        Route::middleware('can:stock.view')->controller(StockController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/data', 'data')->name('data');
            Route::get('/ledger', 'ledger')->name('ledger');
            Route::get('/ledger/data', 'ledgerData')->name('ledger.data');
            Route::get('/reservations', 'reservations')->name('reservations');
            Route::get('/reservations/data', 'reservationsData')->name('reservations.data');
        });
        Route::post('/reservations', [StockController::class, 'reserve'])->middleware('can:stock.reserve')->name('reservations.store');
        Route::post('/reservations/{reservation}/{action}', [StockController::class, 'reservationAction'])->whereIn('action', ['release', 'issue'])->name('reservations.action');

        Route::middleware('can:stock.view')->controller(StockReportController::class)->group(function () {
            Route::get('/reports', 'hub')->name('reports');
            Route::get('/reports/{report}', 'show')->name('reports.show');
        });
        Route::get('/export/{report}', [StockReportController::class, 'export'])->middleware('can:stock.export')->name('export');

        $types = array_keys(config('stock_documents.types', []));
        Route::controller(StockDocumentController::class)->group(function () use ($types) {
            Route::get('/operations', 'hub')->name('operations');
            Route::get('/operations/{type}', 'index')->whereIn('type', $types)->name('documents.index');
            Route::get('/operations/{type}/data', 'data')->whereIn('type', $types)->name('documents.data');
            Route::get('/operations/{type}/create', 'create')->whereIn('type', $types)->name('documents.create');
            Route::post('/operations/{type}', 'store')->whereIn('type', $types)->name('documents.store');
            Route::get('/documents/{document}', 'show')->name('documents.show');
            Route::get('/documents/{document}/print', 'print')->name('documents.print');
            Route::put('/documents/{document}/lines', 'updateLines')->name('documents.lines');
            Route::get('/documents/{document}/template', [\App\Http\Controllers\Stock\StockSheetController::class, 'template'])->name('documents.template');
            Route::post('/documents/{document}/upload', [\App\Http\Controllers\Stock\StockSheetController::class, 'upload'])->middleware('throttle:20,1')->name('documents.upload');
            Route::post('/documents/{document}/{action}', 'action')
                ->whereIn('action', ['start', 'submit', 'approve', 'reject', 'post', 'dispatch', 'receive', 'cancel'])->name('documents.action');
        });
    });

    // Superseding chain (M038)
    Route::prefix('supersessions')->name('supersessions.')->controller(SupersessionController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:supersessions.view')->name('index');
        Route::get('/data', 'data')->middleware('can:supersessions.view')->name('data');
        Route::post('/', 'store')->middleware('can:supersessions.manage')->name('store');
        Route::put('/{link}/verify', 'verify')->middleware('can:supersessions.verify')->name('verify');
        Route::put('/{link}/reject', 'reject')->middleware('can:supersessions.verify')->name('reject');
        Route::put('/{link}/end', 'end')->middleware('can:supersessions.manage')->name('end');
    });

    // Setup tables (generic engine; permissions checked per resource in the controller)
    Route::prefix('setup')->name('setup.')->controller(SetupController::class)->group(function () {
        $resources = array_keys(config('setup.resources', []));

        Route::get('/', 'hub')->name('hub');
        Route::get('/{resource}', 'index')->whereIn('resource', $resources)->name('index');
        Route::get('/{resource}/data', 'data')->whereIn('resource', $resources)->name('data');
        Route::get('/{resource}/create', 'create')->whereIn('resource', $resources)->name('create');
        Route::post('/{resource}', 'store')->whereIn('resource', $resources)->name('store');
        Route::get('/{resource}/{id}/edit', 'edit')->whereIn('resource', $resources)->name('edit');
        Route::put('/{resource}/{id}', 'update')->whereIn('resource', $resources)->name('update');
        Route::delete('/{resource}/{id}', 'destroy')->whereIn('resource', $resources)->name('destroy');
    });

    // Settings
    // Multi-tenancy (landlord site only): Administration → Tenants.
    Route::middleware('can:tenants.manage')->prefix('tenants')->name('tenants.')->controller(\App\Http\Controllers\Tenancy\TenantController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:5,1')->name('store');
        Route::get('/{tenant}', 'edit')->name('edit');
        Route::put('/{tenant}', 'update')->name('update');
        Route::put('/{tenant}/admin', 'updateAdmin')->name('admin.update');
        Route::post('/{tenant}/admin/reset', 'sendReset')->middleware('throttle:6,1')->name('admin.reset');
        Route::post('/{tenant}/admin/welcome', 'sendWelcome')->middleware('throttle:6,1')->name('admin.welcome');
        Route::post('/{tenant}/domains', 'addDomain')->name('domains.store');
        Route::delete('/{tenant}/domains/{domain}', 'removeDomain')->name('domains.destroy');
        Route::post('/{tenant}/suspend', 'suspend')->name('suspend');
        Route::post('/{tenant}/activate', 'activate')->name('activate');
        Route::post('/{tenant}/retry', 'retry')->middleware('throttle:5,1')->name('retry');
    });

    Route::middleware('can:settings.manage')->prefix('settings')->name('settings.')->group(function () {
        Route::redirect('/', '/settings/branding')->name('index');
        Route::get('/{tab}', [SettingsController::class, 'edit'])->whereIn('tab', SettingsController::TABS)->name('edit');
        Route::put('/{tab}', [SettingsController::class, 'update'])->whereIn('tab', SettingsController::TABS)->name('update');
    });

    // Integrations (FND-04)
    Route::prefix('integrations')->name('integrations.')->group(function () {
        $connectors = array_keys(config('integrations.connectors', []));

        Route::get('/', [IntegrationController::class, 'index'])->middleware('can:integrations.view')->name('index');

        Route::middleware('can:integrations.logs')->controller(IntegrationLogController::class)->group(function () {
            Route::get('/logs', 'index')->name('logs');
            Route::get('/logs/data', 'data')->name('logs.data');
            Route::get('/logs/{log}', 'show')->name('logs.show');
            Route::get('/webhooks', 'webhooks')->name('webhooks');
            Route::get('/webhooks/data', 'webhookData')->name('webhooks.data');
            Route::get('/webhooks/{event}', 'showWebhook')->name('webhooks.show');
        });
        Route::post('/webhooks/{event}/reprocess', [IntegrationLogController::class, 'reprocess'])->middleware('can:integrations.manage')->name('webhooks.reprocess');

        // Brevo: addresses that bounce / are blocked / complained
        Route::controller(\App\Http\Controllers\Integrations\EmailSuppressionController::class)->prefix('email-suppressions')->name('email-suppressions.')->group(function () {
            Route::get('/', 'index')->middleware('can:integrations.logs')->name('index');
            Route::post('/{suppression}/release', 'release')->middleware('can:integrations.manage')->name('release');
        });

        Route::middleware('can:integrations.manage')->prefix('etims/devices')->name('etims.devices.')->controller(\App\Http\Controllers\Integrations\EtimsDeviceController::class)->group(function () {
            Route::post('/', 'save')->name('store');
            Route::put('/{device}', 'save')->name('update');
            Route::post('/{device}/initialise', 'initialise')->middleware('throttle:10,1')->name('initialise');
            Route::delete('/{device}', 'destroy')->name('destroy');
        });

        Route::middleware('can:integrations.manage')->prefix('etims')->name('etims.')->controller(\App\Http\Controllers\Integrations\EtimsItemController::class)->group(function () {
            Route::get('/items', 'index')->name('items.index');
            Route::get('/items/data', 'data')->name('items.data');
            Route::get('/item-classes', 'classes')->name('classes');
            Route::put('/items/{product}', 'update')->name('items.update');
            Route::post('/items/{product}/register', 'register')->middleware('throttle:30,1')->name('items.register');
            Route::post('/items/register-all', 'registerAll')->middleware('throttle:5,1')->name('items.register-all');
            Route::post('/sync/codes', 'syncCodes')->middleware('throttle:10,1')->name('sync.codes');
            Route::post('/sync/classes', 'syncClasses')->middleware('throttle:10,1')->name('sync.classes');
        });

        Route::post('/daraja/register-c2b', [IntegrationController::class, 'registerC2b'])->middleware('can:integrations.manage')->name('daraja.register-c2b');

        Route::get('/{integration}', [IntegrationController::class, 'edit'])->whereIn('integration', $connectors)->middleware('can:integrations.view')->name('edit');
        Route::put('/{integration}', [IntegrationController::class, 'update'])->whereIn('integration', $connectors)->middleware('can:integrations.manage')->name('update');
        Route::post('/{integration}/test', [IntegrationController::class, 'test'])->whereIn('integration', $connectors)->middleware(['can:integrations.manage', 'throttle:10,1'])->name('test');
        Route::post('/{integration}/rotate-token', [IntegrationController::class, 'rotateToken'])->whereIn('integration', $connectors)->middleware('can:integrations.manage')->name('rotate-token');
    });

    // API clients
    Route::prefix('api-clients')->name('api-clients.')->middleware('can:api_clients.manage')->controller(ApiClientController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{client}/edit', 'edit')->name('edit');
        Route::put('/{client}', 'update')->name('update');
        Route::post('/{client}/rotate', 'rotate')->name('rotate');
        Route::post('/{client}/revoke', 'revoke')->name('revoke');
    });

    // Payments: M-Pesa
    Route::prefix('payments/mpesa')->name('payments.mpesa.')->controller(MpesaController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:payments.mpesa.view')->name('index');
        Route::get('/data', 'data')->middleware('can:payments.mpesa.view')->name('data');
        Route::get('/create', 'create')->middleware('can:payments.mpesa.request')->name('create');
        Route::post('/', 'store')->middleware(['can:payments.mpesa.request', 'throttle:10,1'])->name('store');
        Route::get('/{transaction}', 'show')->middleware('can:payments.mpesa.view')->name('show');
        Route::post('/{transaction}/refresh', 'refresh')->middleware('can:payments.mpesa.request')->name('refresh');
        Route::post('/{transaction}/simulate', 'simulate')->middleware('can:payments.mpesa.request')->name('simulate');
    });

    // M019 HR — self-service (any login linked to an employee)
    Route::get('/my-hr', [\App\Http\Controllers\Hr\MyHrController::class, 'index'])->name('my-hr');
    Route::get('/my-hr/payslips/{payslip}', [\App\Http\Controllers\Hr\MyHrController::class, 'payslip'])->name('my-hr.payslip');
    Route::get('/my-hr/p9/{year}', [\App\Http\Controllers\Hr\MyHrController::class, 'p9'])->whereNumber('year')->name('my-hr.p9');

    Route::prefix('hr')->name('hr.')->group(function () {
        // Leave (self-service create works without HR permissions; decisions go through the workflow panel)
        Route::controller(\App\Http\Controllers\Hr\LeaveController::class)->prefix('leave')->name('leave.')->group(function () {
            Route::get('/new', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
            Route::get('/preview', 'preview')->name('preview');
            Route::get('/', 'index')->middleware('can:hr.leave.approve_team')->name('index');
            Route::get('/calendar', 'calendar')->middleware('can:hr.view')->name('calendar');
            Route::middleware('can:hr.leave.manage')->group(function () {
                Route::get('/balances', 'balances')->name('balances');
                Route::post('/balances/{employee}/adjust', 'adjust')->name('adjust');
                Route::get('/types', 'types')->name('types');
                Route::post('/types', 'typeSave')->name('types.store');
                Route::put('/types/{type}', 'typeUpdate')->name('types.update');
                Route::post('/holidays', 'holidayStore')->name('holidays.store');
                Route::post('/holidays/seed', 'holidaySeed')->name('holidays.seed');
                Route::delete('/holidays/{holiday}', 'holidayDestroy')->name('holidays.destroy');
            });
            Route::get('/{leave}/file', 'file')->name('file');
            Route::get('/{leave}', 'show')->name('show');
        });

        Route::controller(\App\Http\Controllers\Hr\AttendanceController::class)->prefix('attendance')->name('attendance.')->middleware('can:hr.attendance')->group(function () {
            Route::get('/', 'register')->name('index');
            Route::post('/', 'save')->name('save');
            Route::get('/summary', 'summary')->name('summary');
            Route::get('/template', 'template')->name('template');
            Route::post('/import', 'import')->middleware('throttle:10,1')->name('import');
        });

        Route::controller(\App\Http\Controllers\Hr\HrSettingsController::class)->middleware('can:hr.settings')->group(function () {
            Route::get('/departments', 'departments')->name('departments');
            Route::post('/departments', 'departmentSave')->name('departments.store');
            Route::put('/departments/{department}', 'departmentUpdate')->name('departments.update');
            Route::post('/skills', 'skillSave')->name('skills.store');
        });

        Route::controller(\App\Http\Controllers\Hr\EmployeeController::class)->group(function () {
            Route::middleware('can:hr.view')->group(function () {
                Route::get('/employees', 'index')->name('employees.index');
                Route::get('/employees/export', 'export')->middleware('export.purpose')->name('employees.export');
                Route::get('/skills', 'skills')->name('skills');
            });
            Route::middleware('can:hr.manage')->group(function () {
                Route::get('/employees/create', 'create')->name('employees.create');
                Route::get('/employees/from-users', 'fromUsers')->middleware('can:hr.link_users')->name('employees.from-users');
                Route::post('/employees/from-users', 'storeFromUsers')->middleware('can:hr.link_users')->name('employees.from-users.store');
                Route::post('/employees', 'store')->name('employees.store');
                Route::get('/employees/{employee}/edit', 'edit')->name('employees.edit');
                Route::put('/employees/{employee}', 'update')->name('employees.update');
                Route::get('/employees/{employee}/events/new', 'eventCreate')->name('events.create');
                Route::post('/employees/{employee}/events', 'eventStore')->name('events.store');
                Route::post('/employees/{employee}/contacts', 'contactStore')->name('contacts.store');
                Route::put('/employees/{employee}/contacts/{contact}', 'contactUpdate')->name('contacts.update');
                Route::delete('/employees/{employee}/contacts/{contact}', 'contactDestroy')->name('contacts.destroy');
                Route::post('/employees/{employee}/documents', 'documentStore')->name('documents.store');
                Route::delete('/employees/{employee}/documents/{document}', 'documentDestroy')->name('documents.destroy');
                Route::post('/employees/{employee}/skills', 'skillStore')->name('employee-skills.store');
                Route::delete('/employees/{employee}/skills/{skill}', 'skillDestroy')->name('employee-skills.destroy');
                Route::get('/events', 'events')->name('events.index');
                Route::get('/events/{event}', 'eventShow')->name('events.show');
                Route::get('/events/{event}/file', 'eventFile')->name('events.file');
                Route::get('/employees/{employee}/skills/{skill}/file', 'skillFile')->name('employee-skills.file');
            });
            Route::post('/employees/{employee}/user', 'linkUser')->middleware('can:hr.link_users')->name('employees.user');
            Route::post('/employees/{employee}/login', 'createLogin')->middleware(['can:hr.link_users', 'can:users.create'])->name('employees.login');
            Route::post('/employees/{employee}/bank', 'bankRequest')->middleware('can:hr.sensitive')->name('employees.bank');
            Route::post('/employees/{employee}/bank/{change}', 'bankDecide')->middleware('can:hr.approve')->name('employees.bank.decide');
            Route::get('/employees/{employee}/documents/{document}', 'documentFile')->middleware('can:hr.manage')->name('documents.file');
            Route::middleware('can:comms.manage')->controller(\App\Http\Controllers\Comms\CommChannelController::class)->prefix('/employees/{employee}/channels')->name('employees.channels.')->group(function () {
                Route::post('/', 'store')->name('store');
                Route::put('/{channel}', 'update')->name('update');
                Route::post('/{channel}/token', 'token')->name('token');
                Route::post('/{channel}/consent', 'consent')->name('consent');
                Route::post('/{channel}/sync', 'sync')->middleware('throttle:6,1')->name('sync');
                Route::delete('/{channel}', 'destroy')->name('destroy');
            });
            Route::get('/employees/{employee}/{tab?}', 'show')->middleware('can:hr.view')->name('employees.show');
        });
    });

    // M021 Payroll
    Route::prefix('payroll')->name('payroll.')->group(function () {
        Route::controller(\App\Http\Controllers\Payroll\PayrollSettingsController::class)->middleware('can:payroll.settings')->group(function () {
            Route::get('/settings', 'index')->name('settings');
            Route::post('/settings', 'settingsSave')->name('settings.save');
            Route::post('/items', 'itemSave')->name('items.store');
            Route::put('/items/{item}', 'itemUpdate')->name('items.update');
            Route::post('/statutory', 'tableStore')->name('statutory.store');
        });
        Route::controller(\App\Http\Controllers\Payroll\PayrollSettingsController::class)->middleware('can:payroll.prepare')->group(function () {
            Route::post('/employees/{employee}/items', 'employeeItemStore')->name('employee-items.store');
            Route::put('/employees/{employee}/items/{epi}', 'employeeItemUpdate')->name('employee-items.update');
        });
        Route::controller(\App\Http\Controllers\Payroll\PayrollController::class)->group(function () {
            Route::middleware('can:payroll.view')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/runs/{run}/export/{what}', 'export')->whereIn('what', ['bank', 'mpesa', 'register', 'deductions'])->middleware('export.purpose')->name('export');
            });
            Route::middleware('can:payroll.prepare')->group(function () {
                Route::post('/', 'store')->name('store');
                Route::post('/runs/{run}/calculate', 'calculate')->middleware('throttle:20,1')->name('calculate');
                Route::post('/runs/{run}/inputs', 'inputStore')->name('inputs.store');
                Route::delete('/runs/{run}/inputs/{input}', 'inputDestroy')->name('inputs.destroy');
                Route::get('/runs/{run}/inputs/template', 'inputsTemplate')->name('inputs.template');
                Route::post('/runs/{run}/inputs/import', 'inputsImport')->middleware('throttle:10,1')->name('inputs.import');
            });
            Route::post('/runs/{run}/pay', 'pay')->middleware('can:payroll.pay')->name('pay');
            Route::middleware('can:payroll.payslips')->group(function () {
                Route::get('/runs/{run}/payslips.pdf', 'payslipsPdf')->middleware('export.purpose')->name('payslips.pdf');
                Route::get('/statutory/{what}', 'statutory')->whereIn('what', ['p10', 'nssf', 'shif', 'ahl'])->middleware('export.purpose')->name('statutory');
                Route::get('/employees/{employee}/p9', 'p9')->name('p9');
            });
            Route::get('/payslips/{payslip}', 'payslip')->name('payslip');
            Route::get('/payslips/{payslip}/pdf', 'payslipPdf')->name('payslip.pdf');
            Route::get('/runs/{run}', 'show')->middleware('can:payroll.view')->name('show');
        });
    });

    // M050 Backups
    Route::prefix('backups')->name('backups.')->controller(\App\Http\Controllers\Backup\BackupController::class)->group(function () {
        Route::middleware('can:backups.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/runbook', 'runbook')->name('runbook');
            Route::get('/tests/{test}', 'testShow')->name('tests.show');
            Route::get('/tests/{test}/file', 'testFile')->name('tests.file');
        });
        Route::post('/run', 'run')->middleware(['can:backups.run', 'throttle:5,10'])->name('run');
        Route::middleware('can:backups.test')->group(function () {
            Route::post('/{run}/test', 'test')->middleware('throttle:5,10')->name('test');
            Route::post('/{run}/verify', 'verify')->name('verify');
            Route::post('/tests', 'manualTest')->name('tests.store');
            Route::post('/incidents/{incident}/resolve', 'resolve')->name('incidents.resolve');
        });
        Route::post('/settings', 'settings')->middleware('can:backups.manage')->name('settings');
    });

    // M009 Invoices / eTIMS
    Route::prefix('invoices')->name('invoices.')->controller(\App\Http\Controllers\Finance\InvoiceController::class)->group(function () {
        Route::middleware('can:invoices.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/data', 'data')->name('data');
            Route::get('/{invoice}/pdf', 'pdf')->name('pdf');
            Route::get('/{invoice}', 'show')->name('show');
            Route::post('/{invoice}/email', 'email')->middleware('throttle:20,1')->name('email');
        });
        Route::post('/from-order/{order}', 'fromOrder')->middleware('can:invoices.issue')->name('from-order');
        Route::post('/{invoice}/cancel', 'cancel')->middleware('can:invoices.cancel')->name('cancel');
        Route::middleware('can:invoices.etims')->group(function () {
            Route::post('/{invoice}/etims', 'etimsManual')->name('etims');
            Route::post('/{invoice}/etims/retry', 'etimsRetry')->name('etims.retry');
        });
        Route::middleware('can:invoices.credit_note')->group(function () {
            Route::get('/{invoice}/credit', 'creditCreate')->name('credit.create');
            Route::post('/{invoice}/credit', 'creditStore')->name('credit.store');
        });
        Route::post('/{invoice}/apply-credit', 'applyCredit')->middleware('can:payments.receive')->name('apply-credit');
        Route::post('/{invoice}/return-goods', 'returnGoods')->middleware('can:stock.receive')->name('return-goods');
    });

    // M010 Payments
    Route::prefix('payments')->name('payments.')->controller(\App\Http\Controllers\Finance\PaymentController::class)->group(function () {
        Route::middleware('can:payments.receive')->group(function () {
            Route::get('/receive', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:60,1')->name('store');
            Route::post('/{payment}/allocate', 'allocate')->name('allocate');
        });
        Route::middleware('can:payments.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/data', 'data')->name('data');
            Route::get('/mpesa-unreceipted', 'mpesa')->name('mpesa');   // not /mpesa: that URI belongs to the M-Pesa module (payments.mpesa.index)
            Route::get('/{payment}/pdf', 'pdf')->name('pdf');
            Route::get('/{payment}', 'show')->name('show');
        });
        Route::middleware('can:payments.reverse')->group(function () {
            Route::post('/{payment}/reverse', 'reverse')->name('reverse');
            Route::delete('/allocations/{allocation}', 'unallocate')->name('unallocate');
        });
    });

    // M015 Collections
    Route::prefix('collections')->name('collections.')->controller(\App\Http\Controllers\Finance\CollectionsController::class)->group(function () {
        Route::middleware('can:collections.view')->group(function () {
            Route::get('/', 'aging')->name('aging');
            Route::get('/customers/{customer}', 'statement')->name('statement');
        });
        Route::middleware('can:collections.manage')->group(function () {
            Route::post('/customers/{customer}/email', 'email')->middleware('throttle:20,1')->name('email');
            Route::post('/customers/{customer}/notes', 'note')->name('note');
        });
    });

    // M014 Bank reconciliation
    Route::prefix('bank')->name('bank.')->controller(\App\Http\Controllers\Finance\BankRecController::class)->group(function () {
        Route::middleware('can:bank.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/template', 'template')->name('template');
            Route::get('/{account}', 'show')->name('show');
        });
        Route::middleware('can:bank.manage')->group(function () {
            Route::post('/', 'save')->name('store');
            Route::put('/{account}', 'save')->name('update');
        });
        Route::middleware('can:bank.reconcile')->group(function () {
            Route::post('/{account}/import', 'import')->middleware('throttle:20,1')->name('import');
            Route::post('/{account}/auto', 'autoMatch')->name('auto');
            Route::post('/lines/{line}/match', 'match')->name('match');
            Route::post('/lines/{line}/unmatch', 'unmatch')->name('unmatch');
            Route::post('/lines/{line}/ignore', 'ignore')->name('ignore');
            Route::post('/lines/{line}/receipt', 'receipt')->middleware('can:payments.receive')->name('receipt');
        });
    });

    // X-05 emergency (break-glass) access
    Route::prefix('access/break-glass')->name('access.break-glass.')->controller(\App\Http\Controllers\Access\BreakGlassController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'start')->middleware('throttle:5,1')->name('start');
        Route::post('/{session}/end', 'end')->name('end');
        Route::post('/{session}/review', 'review')->name('review');
    });

    // NF-04 periodic access review + segregation of duties
    Route::prefix('access/reviews')->name('access.reviews.')->middleware('can:access.review')->controller(\App\Http\Controllers\Access\AccessReviewController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/{user}', 'store')->name('store');
    });

    // M001 Cash today, M002 Sales analytics
    Route::get('/cash-today', [\App\Http\Controllers\Finance\InsightController::class, 'cash'])->middleware('can:insights.cash')->name('insights.cash');
    Route::get('/sales-analytics', [\App\Http\Controllers\Finance\InsightController::class, 'sales'])->middleware('can:insights.sales')->name('insights.sales');

    // M018 Workshop
    Route::prefix('workshop')->name('workshop.')->group(function () {
        Route::middleware('can:workshop.settings')->controller(\App\Http\Controllers\Workshop\BayController::class)->group(function () {
            Route::get('/bays', 'index')->name('bays');
            Route::post('/bays', 'save')->name('bays.store');
            Route::put('/bays/{bay}', 'save')->name('bays.update');
        });
        Route::prefix('jobs')->name('jobs.')->controller(\App\Http\Controllers\Workshop\JobController::class)->group(function () {
            Route::middleware('can:workshop.view')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/data', 'data')->name('data');
                Route::get('/{job}/pdf', 'pdf')->name('pdf');
                Route::get('/{job}/evidence/{file}', 'evidence')->name('evidence');
            });
            Route::middleware('can:workshop.manage')->group(function () {
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::post('/{job}/check-in', 'checkIn')->name('check-in');
                Route::post('/{job}/authorise', 'authorise')->name('authorise');
                Route::post('/{job}/assign', 'assign')->name('assign');
                Route::post('/{job}/invoice', 'invoice')->middleware('can:invoices.issue')->name('invoice');
            });
            Route::middleware('can:workshop.lines')->group(function () {
                Route::post('/{job}/lines', 'lineStore')->name('lines.store');
                Route::put('/{job}/lines/{line}', 'lineUpdate')->name('lines.update');
                Route::delete('/{job}/lines/{line}', 'lineDestroy')->name('lines.destroy');
            });
            Route::middleware('can:workshop.parts')->group(function () {
                Route::post('/{job}/issue', 'issue')->name('issue');
                Route::post('/{job}/reserve', 'reserve')->name('reserve');
            });
            Route::post('/{job}/clock', 'clock')->middleware('can:workshop.technician')->name('clock');
            Route::post('/{job}/work', 'work')->middleware('can:workshop.technician')->name('work');
            Route::post('/{job}/inspect', 'inspect')->middleware('can:workshop.technician')->name('inspect');
            Route::post('/{job}/release', 'release')->middleware('can:workshop.release')->name('release');
            Route::get('/{job}', 'show')->middleware('can:workshop.view')->name('show');
        });
    });

    // M017 Gate / chain of custody
    Route::prefix('gate')->name('gate.')->controller(\App\Http\Controllers\Workshop\GateController::class)->group(function () {
        Route::middleware('can:gate.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/scan/{token}', 'scan')->name('scan');
            Route::get('/passes/{pass}/pdf', 'pdf')->name('passes.pdf');
            Route::get('/movements/{movement}/evidence/{file}', 'evidence')->name('evidence');
        });
        Route::post('/movements', 'record')->middleware(['can:gate.record', 'throttle:120,1'])->name('record');
        Route::middleware('can:gate.passes')->group(function () {
            Route::post('/passes', 'issue')->name('passes.store');
            Route::post('/passes/{pass}/void', 'void')->name('passes.void');
        });
        Route::post('/deliveries/{delivery}/pass', 'delivery')->middleware('can:orders.deliver')->name('passes.delivery');
    });

    // Audit logs
    Route::middleware('can:audit.view')->prefix('audit-logs')->name('audit.')->group(function () {
        Route::get('/', [AuditLogController::class, 'index'])->name('index');
        Route::get('/data', [AuditLogController::class, 'data'])->name('data');
        Route::get('/export', [AuditLogController::class, 'export'])->middleware('can:audit.export')->middleware('export.purpose')->name('export');
        Route::get('/{auditLog}', [AuditLogController::class, 'show'])->name('show');
    });
});
