<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M011 Customers 360, M013 Pricing control, M007 Quotations (versioned, line-level partial acceptance), M008 Sales orders.
 *
 *  customers / customer_vehicles / customer_notes / customer_credit_requests
 *  price_lists / price_list_items / customer_prices / price_floors
 *  quotations / quotation_lines / quotation_acceptances
 *  sales_orders / sales_order_lines / sales_deliveries / sales_delivery_lines
 */
return new class extends Migration {
    public function up(): void
    {
        /* ============================ Pricing (M013) ============================ */

        Schema::create('price_lists', function (Blueprint $table) {
            $table->sid();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('type', 20)->default('retail');            // retail | trade | fleet | dealer | special
            $table->sidRef('branch_id')->nullable();                   // null = all branches; set = that branch's prices
            $table->string('currency', 3)->default('KES');
            $table->boolean('prices_include_vat')->default(false);
            $table->boolean('is_default')->default(false);             // the fallback list
            $table->boolean('is_active')->default(true)->index();
            $table->string('notes', 255)->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->foreign('branch_id')->references('id')->on('branches')->restrictOnDelete();
        });

        Schema::create('price_list_items', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('price_list_id');
            $table->sidRef('product_id');
            $table->decimal('price', 18, 4);
            $table->decimal('min_quantity', 18, 4)->default(1);       // quantity breaks
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->sidRef('updated_by')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'price_list_id']);
            $table->unique(['price_list_id', 'product_id', 'min_quantity', 'valid_from'], 'pli_unique');
            $table->foreign('price_list_id')->references('id')->on('price_lists')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
        });

        // Minimum selling prices. Scope: product, else category, else global (both null); branch optional.
        Schema::create('price_floors', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('product_id')->nullable();
            $table->sidRef('category_id')->nullable();
            $table->sidRef('branch_id')->nullable();
            $table->decimal('floor_price', 18, 4)->nullable();          // fixed minimum (excl. VAT)
            $table->decimal('min_margin_percent', 6, 2)->nullable();    // or: cost × (1 + margin%)
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->string('notes', 255)->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'category_id']);
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('category_id')->references('id')->on('categories')->cascadeOnDelete();
            $table->foreign('branch_id')->references('id')->on('branches')->cascadeOnDelete();
        });

        /* ============================ Customers (M011) ============================ */

        Schema::create('customers', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('party_id');
            $table->string('code', 20)->unique();
            $table->string('type', 20)->default('retail');             // retail | fleet | corporate | government | dealer | workshop
            $table->string('status', 15)->default('active')->index();  // active | on_hold | blocked
            $table->string('status_reason', 255)->nullable();
            $table->sidRef('branch_id')->nullable();                   // home branch
            $table->sidRef('account_manager_id')->nullable();          // owner
            $table->sidRef('price_list_id')->nullable();               // pricing tier
            $table->string('payment_mode', 10)->default('cash');      // cash | credit
            $table->unsignedSmallInteger('credit_days')->default(0);
            $table->decimal('credit_limit', 18, 2)->default(0);
            $table->string('source', 30)->nullable();                  // walk_in | referral | web | whatsapp | phone | fleet_tender | migration
            $table->boolean('consent_sms')->default(false);
            $table->boolean('consent_email')->default(false);
            $table->boolean('consent_whatsapp')->default(false);
            $table->timestamp('consent_updated_at')->nullable();
            $table->string('consent_source', 60)->nullable();
            $table->string('name', 190);                               // mirrored from party
            $table->string('phone', 25)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('kra_pin', 20)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->index('name');
            $table->foreign('party_id')->references('id')->on('parties')->restrictOnDelete();
            $table->foreign('branch_id')->references('id')->on('branches')->restrictOnDelete();
            $table->foreign('account_manager_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('price_list_id')->references('id')->on('price_lists')->nullOnDelete();
        });

        Schema::create('customer_prices', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('customer_id');
            $table->sidRef('product_id');
            $table->decimal('price', 18, 4);                           // excl. VAT
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->string('reference', 80)->nullable();               // contract / tender no.
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'product_id']);
            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
        });

        Schema::create('customer_vehicles', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('customer_id');
            $table->sidRef('vehicle_model_id')->nullable();
            $table->string('registration', 15)->nullable();            // KDA 123A
            $table->string('registration_norm', 15)->nullable()->index();
            $table->string('vin', 30)->nullable()->index();            // chassis
            $table->string('engine_no', 30)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('colour', 30)->nullable();
            $table->unsignedInteger('odometer_km')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
            $table->foreign('vehicle_model_id')->references('id')->on('vehicle_models')->nullOnDelete();
        });

        Schema::create('customer_notes', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('customer_id');
            $table->string('kind', 15)->default('note');               // note | call | visit | whatsapp | email | complaint
            $table->text('body');
            $table->string('next_action', 190)->nullable();
            $table->timestamp('next_action_at')->nullable();
            $table->sidRef('task_id')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'created_at']);
            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
        });

        // Credit limit/terms changes go through approval (workflow 'credit_request'); approved values apply to the customer.
        Schema::create('customer_credit_requests', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->sidRef('customer_id');
            $table->decimal('current_limit', 18, 2)->default(0);
            $table->unsignedSmallInteger('current_days')->default(0);
            $table->decimal('requested_limit', 18, 2);
            $table->unsignedSmallInteger('requested_days');
            $table->string('reason', 500);
            $table->string('status', 15)->default('pending')->index(); // pending | approved | rejected | cancelled
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
        });

        /* ============================ Quotations (M007) ============================ */

        Schema::create('quotations', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30);                               // QTN-2026-00001 (same across versions)
            $table->unsignedSmallInteger('version')->default(1);
            $table->sidRef('previous_id')->nullable();                 // version this one revises
            $table->sidRef('customer_id');
            $table->sidRef('vehicle_id')->nullable();                  // customer_vehicles (fitment context)
            $table->sidRef('branch_id');
            $table->sidRef('warehouse_id');                            // availability shown from here
            $table->sidRef('price_list_id')->nullable();               // list used for reference prices
            $table->string('status', 20)->default('draft')->index();
            $table->date('quote_date');
            $table->date('valid_until');
            $table->string('customer_reference', 60)->nullable();      // their enquiry / RFQ no.
            $table->string('contact_name', 120)->nullable();
            $table->string('currency', 3)->default('KES');
            $table->decimal('subtotal', 18, 2)->default(0);            // net of discounts, excl. VAT
            $table->decimal('discount_total', 18, 2)->default(0);      // vs reference prices
            $table->decimal('tax_total', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->boolean('below_floor')->default(false);
            $table->text('terms')->nullable();
            $table->text('notes')->nullable();                          // printed
            $table->text('internal_notes')->nullable();                // not printed
            $table->json('snapshot')->nullable();                      // frozen header + lines when sent
            $table->char('snapshot_sha256', 64)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->sidRef('sent_by')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->unique(['number', 'version']);
            $table->index(['customer_id', 'status']);
            $table->index('valid_until');
            $table->foreign('customer_id')->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('vehicle_id')->references('id')->on('customer_vehicles')->nullOnDelete();
            $table->foreign('branch_id')->references('id')->on('branches')->restrictOnDelete();
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
            $table->foreign('price_list_id')->references('id')->on('price_lists')->nullOnDelete();
        });

        Schema::create('quotation_acceptances', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('quotation_id');
            $table->string('accepted_by_name', 120);                   // customer's person
            $table->string('channel', 20);                             // in_person | email | whatsapp | phone | signed_copy | portal
            $table->string('reference', 120)->nullable();              // their LPO no. / message id
            $table->sidRef('evidence_file_id')->nullable();
            $table->timestamp('accepted_at');
            $table->string('notes', 500)->nullable();
            $table->sidRef('sales_order_id')->nullable();
            $table->sidRef('recorded_by')->nullable();
            $table->timestamps();

            $table->foreign('quotation_id')->references('id')->on('quotations')->cascadeOnDelete();
            $table->foreign('evidence_file_id')->references('id')->on('evidence_files')->restrictOnDelete();
        });

        Schema::create('quotation_lines', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('quotation_id');
            $table->unsignedSmallInteger('line_no');
            $table->sidRef('product_id');
            $table->string('description', 255)->nullable();
            $table->decimal('quantity', 18, 4);
            $table->decimal('reference_price', 18, 4)->default(0);     // resolved price (customer / list), excl. VAT
            $table->string('price_source', 40)->nullable();            // customer_price | list:CODE | manual
            $table->decimal('unit_price', 18, 4);                       // quoted price before line discount
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('net_price', 18, 4);                        // unit × (1 − disc)
            $table->decimal('floor_price', 18, 4)->nullable();
            $table->boolean('below_floor')->default(false);
            $table->sidRef('tax_class_id');
            $table->decimal('tax_rate', 5, 2);
            $table->decimal('line_total', 18, 2);                       // net × qty, excl. VAT
            $table->decimal('available_at_quote', 18, 4)->nullable();  // stock seen when priced
            $table->string('lead_time', 60)->nullable();               // "Ex-stock", "5–7 days (import)"
            $table->sidRef('alternative_of_id')->nullable();           // offered as an alternative to another line
            $table->string('status', 15)->default('pending')->index(); // pending | accepted | deferred | rejected | expired
            $table->sidRef('acceptance_id')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->timestamps();

            $table->unique(['quotation_id', 'line_no']);
            $table->foreign('quotation_id')->references('id')->on('quotations')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('tax_class_id')->references('id')->on('tax_classes')->restrictOnDelete();
            $table->foreign('acceptance_id')->references('id')->on('quotation_acceptances')->nullOnDelete();
        });

        /* ============================ Orders (M008) ============================ */

        Schema::create('sales_orders', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();                     // SO-2026-00001
            $table->sidRef('customer_id');
            $table->sidRef('quotation_id');
            $table->sidRef('acceptance_id')->nullable();
            $table->sidRef('branch_id');
            $table->sidRef('warehouse_id');                             // fulfil from
            $table->string('status', 20)->default('draft')->index();   // draft | pending_approval | confirmed | completed | closed | cancelled
            $table->string('fulfilment', 25)->default('unallocated');   // unallocated | partially_allocated | allocated | partially_delivered | delivered
            $table->date('order_date');
            $table->date('required_date')->nullable();
            $table->string('customer_reference', 60)->nullable();       // their LPO no.
            $table->string('payment_mode', 10)->default('cash');
            $table->unsignedSmallInteger('credit_days')->default(0);
            $table->string('currency', 3)->default('KES');
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('discount_total', 18, 2)->default(0);
            $table->decimal('tax_total', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->decimal('credit_excess', 18, 2)->default(0);        // at confirmation
            $table->string('delivery_address', 255)->nullable();
            $table->text('notes')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->sidRef('created_by')->nullable();
            $table->sidRef('confirmed_by')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'status']);
            $table->foreign('customer_id')->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('quotation_id')->references('id')->on('quotations')->restrictOnDelete();
            $table->foreign('acceptance_id')->references('id')->on('quotation_acceptances')->nullOnDelete();
            $table->foreign('branch_id')->references('id')->on('branches')->restrictOnDelete();
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
        });

        Schema::create('sales_order_lines', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('sales_order_id');
            $table->unsignedSmallInteger('line_no');
            $table->sidRef('quotation_line_id')->unique();              // one quote line → at most one order line
            $table->sidRef('product_id');
            $table->string('description', 255)->nullable();
            $table->decimal('quantity', 18, 4);
            $table->decimal('unit_price', 18, 4);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('net_price', 18, 4);
            $table->sidRef('tax_class_id');
            $table->decimal('tax_rate', 5, 2);
            $table->decimal('line_total', 18, 2);
            $table->decimal('quantity_reserved', 18, 4)->default(0);   // currently held (open reservations)
            $table->decimal('quantity_delivered', 18, 4)->default(0);
            $table->decimal('quantity_cancelled', 18, 4)->default(0);  // closed short
            $table->timestamps();

            $table->unique(['sales_order_id', 'line_no']);
            $table->foreign('sales_order_id')->references('id')->on('sales_orders')->cascadeOnDelete();
            $table->foreign('quotation_line_id')->references('id')->on('quotation_lines')->restrictOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('tax_class_id')->references('id')->on('tax_classes')->restrictOnDelete();
        });

        Schema::create('sales_deliveries', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();                     // DN-2026-00001
            $table->sidRef('sales_order_id');
            $table->date('delivery_date');
            $table->string('received_by', 120)->nullable();
            $table->string('vehicle_reg', 15)->nullable();
            $table->string('notes', 500)->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->foreign('sales_order_id')->references('id')->on('sales_orders')->restrictOnDelete();
        });

        Schema::create('sales_delivery_lines', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('sales_delivery_id');
            $table->sidRef('sales_order_line_id');
            $table->sidRef('product_id');
            $table->decimal('quantity', 18, 4);
            $table->timestamps();

            $table->foreign('sales_delivery_id')->references('id')->on('sales_deliveries')->cascadeOnDelete();
            $table->foreign('sales_order_line_id')->references('id')->on('sales_order_lines')->restrictOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
        });

        Schema::table('quotation_acceptances', function (Blueprint $table) {
            $table->foreign('sales_order_id')->references('id')->on('sales_orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('quotation_acceptances', fn (Blueprint $t) => $t->dropForeign(['sales_order_id']));
        foreach (['sales_delivery_lines', 'sales_deliveries', 'sales_order_lines', 'sales_orders', 'quotation_lines', 'quotation_acceptances',
                  'quotations', 'customer_credit_requests', 'customer_notes', 'customer_vehicles', 'customer_prices', 'customers',
                  'price_floors', 'price_list_items', 'price_lists'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
