<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Credit notes can send goods back to stock: planned quantity per line (posted on approval) and what was returned. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->decimal('return_quantity', 18, 4)->default(0)->after('tax_amount');     // planned when the credit note is drafted
            $table->decimal('returned_quantity', 18, 4)->default(0)->after('return_quantity'); // actually posted back to stock
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('return_state', 12)->nullable()->after('reason');                 // available | quarantine | damaged
        });
    }

    public function down(): void
    {
        Schema::table('invoice_lines', fn (Blueprint $t) => $t->dropColumn(['return_quantity', 'returned_quantity']));
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('return_state'));
    }
};
