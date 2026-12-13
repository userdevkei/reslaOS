<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M021 vehicle deals raise a real tax invoice at the "Invoiced" milestone. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_deals', function (Blueprint $table) {
            $table->sidRef('invoice_id')->nullable()->index()->after('final_price');
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->sidRef('vehicle_deal_id')->nullable()->index()->after('sales_delivery_id');
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_deals', fn (Blueprint $t) => $t->dropColumn('invoice_id'));
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('vehicle_deal_id'));
    }
};
