<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventory steps 5–9.
 *
 *  document_sequences        gap-free document numbers per type and year (LPO-2026-00001)
 *  suppliers                 minimal supplier master (foundation of M006)
 *  purchase_orders (+lines)  LPOs: approval within delegated limit, partial receipts
 *  stock_documents (+lines)  opening stock, goods receipts (GRN), adjustments, transfers, counts, issues
 *  stock_postings            one per posted operation; unique key = idempotency
 *  stock_moves               M005 append-only, hash-chained ledger (triggers block UPDATE/DELETE)
 *  stock_chain               chain head (single locked row serialises postings)
 *  stock_balances            M004 quantity per product × warehouse × bin × lot × state (derived, rebuildable)
 *  product_costs             weighted-average cost per product (company-wide)
 *  stock_reservations        holds on available stock for quotes/orders/job cards (via the ledger)
 */
return new class extends Migration {
    public function up(): void
    {
        $driver  = Schema::getConnection()->getDriverName();
        $isMysql = in_array($driver, ['mysql', 'mariadb'], true);
        $bin     = fn ($column) => $isMysql ? $column->charset('ascii')->collation('ascii_bin') : $column;

        Schema::create('document_sequences', function (Blueprint $table) {
            $table->string('key', 30)->primary();                 // e.g. "GRN-2026"
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->sid();
            $table->string('code', 20)->unique();
            $table->string('name', 190);
            $table->string('type', 20);                            // oem_distributor | local | import | partner
            $table->string('kra_pin', 20)->nullable();
            $table->string('contact_person', 120)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('currency', 3)->default('KES');
            $table->unsignedSmallInteger('payment_terms_days')->default(30);
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->sidRef('supplier_id');
            $table->sidRef('warehouse_id');                         // deliver to
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->string('currency', 3)->default('KES');
            $table->decimal('exchange_rate', 14, 6)->default(1);   // 1 unit of currency = rate KES
            $table->string('supplier_reference', 60)->nullable();  // their quote / proforma no.
            $table->string('status', 20)->default('draft')->index(); // draft | submitted | approved | partially_received | received | closed | cancelled
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('tax_total', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->decimal('total_base', 18, 2)->default(0);      // KES equivalent (approval limits)
            $table->text('notes')->nullable();
            $table->string('terms', 1000)->nullable();
            $table->sidRef('created_by')->nullable();
            $table->sidRef('submitted_by')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->sidRef('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('approval_note', 255)->nullable();
            $table->sidRef('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();

            $table->foreign('supplier_id')->references('id')->on('suppliers')->restrictOnDelete();
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('purchase_order_id');
            $table->unsignedSmallInteger('line_no');
            $table->sidRef('product_id');
            $table->string('description', 255)->nullable();
            $table->decimal('quantity', 18, 4);
            $table->decimal('quantity_received', 18, 4)->default(0);
            $table->decimal('unit_price', 18, 4);                   // in PO currency, excl. VAT
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->sidRef('tax_class_id');
            $table->decimal('tax_rate', 5, 2)->default(0);          // snapshot
            $table->decimal('line_total', 18, 2)->default(0);       // excl. VAT, after discount
            $table->timestamps();

            $table->unique(['purchase_order_id', 'line_no']);
            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('tax_class_id')->references('id')->on('tax_classes')->restrictOnDelete();
        });

        Schema::create('stock_documents', function (Blueprint $table) {
            $table->sid();
            $table->string('type', 20)->index();                    // opening | receipt | adjustment | transfer | count | issue
            $table->string('number', 30)->unique();
            $table->string('status', 20)->default('draft')->index();
            $table->sidRef('warehouse_id');                         // source / counted / receiving warehouse
            $table->sidRef('to_warehouse_id')->nullable();          // transfer destination
            $table->sidRef('supplier_id')->nullable();              // receipt
            $table->sidRef('purchase_order_id')->nullable();        // receipt against an LPO
            $table->decimal('exchange_rate', 14, 6)->default(1);    // receipt: currency → KES for cost
            $table->string('reference', 60)->nullable();            // delivery note / invoice / requisition no.
            $table->string('reason', 40)->nullable();               // adjustment / issue reason code
            $table->date('document_date');
            $table->boolean('blind')->default(false);               // count: hide system quantities from counters
            $table->text('notes')->nullable();
            $table->decimal('value', 18, 2)->default(0);            // posted value (approval limits / reports)
            $table->sidRef('created_by')->nullable();
            $table->sidRef('submitted_by')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->sidRef('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->sidRef('posted_by')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->sidRef('received_by')->nullable();              // transfer
            $table->timestamp('received_at')->nullable();
            $table->sidRef('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['type', 'status']);
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
            $table->foreign('to_warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
            $table->foreign('supplier_id')->references('id')->on('suppliers')->restrictOnDelete();
            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders')->restrictOnDelete();
        });

        Schema::create('stock_document_lines', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('stock_document_id');
            $table->unsignedSmallInteger('line_no');
            $table->sidRef('product_id');
            $table->sidRef('bin_id')->nullable();
            $table->sidRef('to_bin_id')->nullable();                // transfer: destination bin
            $table->string('lot', 60)->nullable();                  // batch or serial number
            $table->string('state', 20)->default('available');     // target state (receipt: available / quarantine)
            $table->string('from_state', 20)->nullable();           // adjustment "status change"
            $table->decimal('quantity', 18, 4)->default(0);         // adjustments: signed
            $table->decimal('unit_cost', 18, 4)->nullable();        // KES, excl. VAT
            $table->sidRef('purchase_order_line_id')->nullable();
            $table->decimal('system_quantity', 18, 4)->nullable();  // count snapshot
            $table->decimal('counted_quantity', 18, 4)->nullable(); // count entry
            $table->decimal('received_quantity', 18, 4)->nullable();// transfer receipt
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['stock_document_id', 'line_no']);
            $table->foreign('stock_document_id')->references('id')->on('stock_documents')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('bin_id')->references('id')->on('bins')->restrictOnDelete();
            $table->foreign('to_bin_id')->references('id')->on('bins')->restrictOnDelete();
            $table->foreign('purchase_order_line_id')->references('id')->on('purchase_order_lines')->restrictOnDelete();
        });

        Schema::create('stock_postings', function (Blueprint $table) use ($bin) {
            $table->sid();
            $bin($table->string('idempotency_key', 120)->unique());
            $table->string('type', 30);                             // move type summary (receipt, transfer_out…)
            $table->string('source_type', 40)->nullable();          // stock_document | reservation | api …
            $table->sidRef('source_id')->nullable();
            $table->string('reference', 60)->nullable();            // document number shown in the ledger
            $table->unsignedSmallInteger('line_count')->default(0);
            $table->sidRef('user_id')->nullable();
            $table->timestamp('created_at', 6);

            $table->index(['source_type', 'source_id']);
        });

        Schema::create('stock_moves', function (Blueprint $table) use ($bin) {
            $table->sid();
            $table->unsignedBigInteger('seq')->unique();            // gap-free order of the hash chain
            $table->sidRef('posting_id')->index();
            $table->string('move_type', 30)->index();
            $table->sidRef('product_id');
            $table->sidRef('warehouse_id');
            $table->sidRef('bin_id')->nullable();
            $table->string('lot', 60)->nullable();
            $table->string('state', 20);
            $table->decimal('quantity', 18, 4);                     // signed
            $table->decimal('unit_cost', 18, 4);                    // KES
            $table->decimal('value', 20, 4);                        // signed, KES
            $table->decimal('balance_after', 18, 4);                // this product×location×lot×state after the move
            $table->decimal('avg_cost_after', 18, 4);               // product weighted average after the move
            $table->string('source_type', 40)->nullable();
            $table->sidRef('source_id')->nullable();
            $table->string('reference', 60)->nullable();
            $table->string('notes', 255)->nullable();
            $table->sidRef('user_id')->nullable();
            $table->date('occurred_on');                            // business date (document date)
            $table->timestamp('created_at', 6)->index();
            $bin($table->char('prev_hash', 64));
            $bin($table->char('hash', 64));

            $table->index(['product_id', 'seq']);
            $table->index(['warehouse_id', 'seq']);
            $table->index(['product_id', 'occurred_on']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('stock_chain', function (Blueprint $table) use ($bin) {
            $table->sid();
            $table->unsignedBigInteger('last_seq')->default(0);
            $bin($table->char('last_hash', 64));
            $table->timestamp('updated_at', 6)->nullable();
        });
        DB::table('stock_chain')->insert(['id' => 'main', 'last_seq' => 0, 'last_hash' => str_repeat('0', 64)]);

        Schema::create('stock_balances', function (Blueprint $table) use ($bin) {
            $table->sid();
            $table->sidRef('product_id');
            $table->sidRef('warehouse_id');
            $table->sidRef('bin_id')->nullable();
            $bin($table->string('bin_key', 12)->default(''));      // '' when no bin (NULLs can't be unique)
            $table->string('lot', 60)->default('');                // '' when not tracked
            $table->string('state', 20);
            $table->decimal('quantity', 18, 4)->default(0);
            $table->unsignedBigInteger('last_move_seq')->default(0);
            $table->timestamp('updated_at', 6)->nullable();

            $table->unique(['product_id', 'warehouse_id', 'bin_key', 'lot', 'state'], 'stock_balances_slot');
            $table->index(['warehouse_id', 'state']);
            $table->index(['product_id', 'state']);
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
            $table->foreign('bin_id')->references('id')->on('bins')->restrictOnDelete();
        });

        Schema::create('product_costs', function (Blueprint $table) {
            $table->sidRef('product_id')->primary();
            $table->decimal('quantity', 18, 4)->default(0);         // owned quantity (all states)
            $table->decimal('avg_cost', 18, 4)->default(0);
            $table->decimal('value', 20, 4)->default(0);
            $table->decimal('last_cost', 18, 4)->nullable();        // last receipt cost
            $table->timestamp('last_received_at')->nullable();
            $table->timestamp('last_issued_at')->nullable();
            $table->timestamp('updated_at', 6)->nullable();

            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
        });

        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->sidRef('product_id');
            $table->sidRef('warehouse_id');
            $table->sidRef('bin_id')->nullable();
            $table->string('lot', 60)->nullable();
            $table->json('allocations')->nullable();                // [{bin_id, lot, quantity}] still held, by slot
            $table->decimal('quantity', 18, 4);
            $table->decimal('quantity_issued', 18, 4)->default(0);
            $table->decimal('quantity_released', 18, 4)->default(0);
            $table->string('status', 20)->default('active')->index(); // active | fulfilled | released | expired
            $table->string('source_type', 40)->nullable();         // quotation | order | job_card | manual | api
            $table->string('source_reference', 60)->nullable();
            $table->string('customer_name', 190)->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->string('notes', 255)->nullable();
            $table->sidRef('api_client_id')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->sidRef('closed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'status']);
            $table->index(['source_type', 'source_reference']);
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
        });

        // The ledger is append-only at database level; tamper EVIDENCE comes from the hash chain (php artisan stock:verify).
        if ($isMysql) {
            DB::unprepared("CREATE TRIGGER stock_moves_no_update BEFORE UPDATE ON stock_moves FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'stock_moves is append-only'");
            DB::unprepared("CREATE TRIGGER stock_moves_no_delete BEFORE DELETE ON stock_moves FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'stock_moves is append-only'");
            DB::unprepared("CREATE TRIGGER stock_postings_no_update BEFORE UPDATE ON stock_postings FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'stock_postings is append-only'");
            DB::unprepared("CREATE TRIGGER stock_postings_no_delete BEFORE DELETE ON stock_postings FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'stock_postings is append-only'");
        } elseif ($driver === 'sqlite') {
            foreach (['stock_moves', 'stock_postings'] as $t) {
                DB::unprepared("CREATE TRIGGER {$t}_no_update BEFORE UPDATE ON {$t} BEGIN SELECT RAISE(ABORT, '{$t} is append-only'); END");
                DB::unprepared("CREATE TRIGGER {$t}_no_delete BEFORE DELETE ON {$t} BEGIN SELECT RAISE(ABORT, '{$t} is append-only'); END");
            }
        }
    }

    public function down(): void
    {
        foreach (['stock_moves', 'stock_postings'] as $t) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$t}_no_update");
            DB::unprepared("DROP TRIGGER IF EXISTS {$t}_no_delete");
        }
        foreach (['stock_reservations', 'product_costs', 'stock_balances', 'stock_chain', 'stock_moves', 'stock_postings',
                  'stock_document_lines', 'stock_documents', 'purchase_order_lines', 'purchase_orders', 'suppliers', 'document_sequences'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
