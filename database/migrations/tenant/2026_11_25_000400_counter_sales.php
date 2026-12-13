<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Counter (walk-in) sales: a sales order without a quotation.
 *  - sales_orders.quotation_id and sales_order_lines.quotation_line_id become nullable (foreign keys kept).
 *  - source = quotation | counter; payment method / reference captured at the counter.
 *  - order lines keep the list price they were sold against, so discounts are measurable without a quote line.
 */
return new class extends Migration {
    public function up(): void
    {
        $mysql = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
        if ($mysql) {
            DB::statement('ALTER TABLE sales_orders MODIFY quotation_id VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NULL');
            DB::statement('ALTER TABLE sales_order_lines MODIFY quotation_line_id VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NULL');
        } else {
            Schema::table('sales_orders', fn (Blueprint $t) => $t->string('quotation_id', 12)->nullable()->change());
            Schema::table('sales_order_lines', fn (Blueprint $t) => $t->string('quotation_line_id', 12)->nullable()->change());
        }

        Schema::table('sales_orders', function (Blueprint $table) {
            $table->string('source', 10)->default('quotation')->after('acceptance_id')->index();   // quotation | counter
            $table->string('payment_method', 10)->nullable()->after('payment_mode');               // cash | mpesa | card | cheque | credit
            $table->string('payment_reference', 60)->nullable()->after('payment_method');
            $table->decimal('amount_tendered', 18, 2)->nullable()->after('payment_reference');
        });
        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->decimal('reference_price', 18, 4)->nullable()->after('quantity');               // list price at sale (counter lines)
            $table->string('price_source', 20)->nullable()->after('reference_price');
            $table->boolean('below_floor')->default(false)->after('net_price');
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_lines', fn (Blueprint $t) => $t->dropColumn(['reference_price', 'price_source', 'below_floor']));
        Schema::table('sales_orders', fn (Blueprint $t) => $t->dropColumn(['source', 'payment_method', 'payment_reference', 'amount_tendered']));
    }
};
