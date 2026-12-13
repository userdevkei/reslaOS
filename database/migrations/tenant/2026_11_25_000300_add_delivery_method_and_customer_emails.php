<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Patch 6: delivery notes record whether goods were delivered or collected (drives the customer email wording). */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('sales_deliveries', function (Blueprint $table) {
            $table->string('method', 10)->default('delivery')->after('delivery_date');   // delivery | collection
            $table->timestamp('emailed_at')->nullable()->after('notes');
        });
        Schema::table('quotations', function (Blueprint $table) {
            $table->timestamp('emailed_at')->nullable();
        });
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->timestamp('confirmation_emailed_at')->nullable();
            $table->timestamp('completion_emailed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales_deliveries', fn (Blueprint $t) => $t->dropColumn(['method', 'emailed_at']));
        Schema::table('quotations', fn (Blueprint $t) => $t->dropColumn('emailed_at'));
        Schema::table('sales_orders', fn (Blueprint $t) => $t->dropColumn(['confirmation_emailed_at', 'completion_emailed_at']));
    }
};
