<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Patch 12 — M009 invoices & credit notes (KRA eTIMS), M010 payments & allocations, M015 collections.
 *
 * Money rule: an invoice's balance = total − allocations (payments and credit notes). Allocations are the only way money
 * meets an invoice; payments and credit notes are never edited, only reversed / cancelled with a reason.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();                      // INV-2026-00001 / CN-2026-00001
            $table->string('type', 12)->default('invoice');              // invoice | credit_note
            $table->sidRef('customer_id')->index();
            $table->sidRef('sales_order_id')->nullable()->index();
            $table->sidRef('sales_delivery_id')->nullable()->unique();   // one invoice per delivery note
            $table->sidRef('original_invoice_id')->nullable()->index();  // credit notes
            $table->sidRef('branch_id')->nullable();
            $table->date('invoice_date');
            $table->date('due_date')->nullable()->index();
            $table->string('currency', 3)->default('KES');
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('tax_total', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->decimal('allocated', 18, 2)->default(0);              // paid / credited (invoices) · used (credit notes)
            $table->decimal('balance', 18, 2)->default(0)->index();
            $table->string('status', 15)->default('draft')->index();     // draft | pending | issued | partially_paid | paid | cancelled (CN: draft|pending|issued|cancelled)
            $table->string('customer_name', 190);
            $table->string('customer_pin', 20)->nullable();
            $table->string('customer_reference', 60)->nullable();
            $table->string('reason', 255)->nullable();                   // credit notes / cancellations
            $table->text('notes')->nullable();
            // KRA eTIMS
            $table->string('etims_status', 12)->default('none')->index(); // none | pending | transmitted | failed | manual
            $table->string('etims_invoice_no', 60)->nullable();
            $table->string('etims_cu_serial', 60)->nullable();
            $table->string('etims_signature', 120)->nullable();
            $table->string('etims_qr', 500)->nullable();
            $table->timestamp('etims_sent_at')->nullable();
            $table->unsignedSmallInteger('etims_attempts')->default(0);
            $table->string('etims_error', 500)->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->sidRef('issued_by')->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'status']);
            $table->foreign('customer_id')->references('id')->on('customers')->restrictOnDelete();
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('invoice_id')->index();
            $table->unsignedSmallInteger('line_no');
            $table->sidRef('sales_order_line_id')->nullable()->index();
            $table->sidRef('product_id')->nullable();
            $table->string('description', 255);
            $table->decimal('quantity', 18, 4);
            $table->string('unit', 20)->nullable();
            $table->decimal('unit_price', 18, 4);                        // net of discount, excl. VAT
            $table->sidRef('tax_class_id')->nullable();
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->string('etims_tax_code', 5)->nullable();
            $table->decimal('line_total', 18, 2);                        // excl. VAT
            $table->decimal('tax_amount', 18, 2);
            $table->foreign('invoice_id')->references('id')->on('invoices')->cascadeOnDelete();
        });

        Schema::create('etims_submissions', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('invoice_id')->index();
            $table->string('driver', 20);
            $table->string('status', 12);                                // ok | failed
            $table->json('request')->nullable();
            $table->json('response')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();                      // RCT-2026-00001
            $table->sidRef('customer_id')->index();
            $table->sidRef('branch_id')->nullable();
            $table->string('method', 10);                                // cash | mpesa | card | cheque | bank | other
            $table->decimal('amount', 18, 2);
            $table->decimal('allocated', 18, 2)->default(0);
            $table->decimal('unallocated', 18, 2)->default(0)->index();
            $table->date('received_on')->index();
            $table->string('reference', 60)->nullable()->index();
            $table->sidRef('mpesa_transaction_id')->nullable()->unique(); // one M-Pesa receipt → one payment
            $table->sidRef('sales_order_id')->nullable()->index();      // paid at the counter for this order: settles its invoices first
            $table->string('status', 10)->default('posted')->index();    // posted | reversed
            $table->string('notes', 500)->nullable();
            $table->sidRef('received_by')->nullable();
            $table->sidRef('reversed_by')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 255)->nullable();
            $table->sidRef('bank_line_id')->nullable()->index();          // M014 reconciliation
            $table->timestamp('emailed_at')->nullable();
            $table->timestamps();
            $table->unique(['method', 'reference'], 'payments_method_reference_unique');   // a cheque / card slip / bank ref is used once
            $table->foreign('customer_id')->references('id')->on('customers')->restrictOnDelete();
        });

        Schema::create('allocations', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('invoice_id')->index();                       // the invoice being settled
            $table->sidRef('payment_id')->nullable()->index();           // money in …
            $table->sidRef('credit_note_id')->nullable()->index();       // … or a credit note (an invoices row of type credit_note)
            $table->decimal('amount', 18, 2);
            $table->string('status', 10)->default('active');             // active | reversed
            $table->sidRef('created_by')->nullable();
            $table->sidRef('reversed_by')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
            $table->foreign('invoice_id')->references('id')->on('invoices')->restrictOnDelete();
            $table->foreign('payment_id')->references('id')->on('payments')->restrictOnDelete();
        });

        Schema::create('collection_notes', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('customer_id')->index();
            $table->string('kind', 12);                                  // call | sms | email | whatsapp | visit | promise | dispute | statement
            $table->text('note');
            $table->date('promise_date')->nullable();
            $table->decimal('promise_amount', 18, 2)->nullable();
            $table->string('promise_status', 10)->nullable();            // open | kept | broken
            $table->date('next_action_on')->nullable()->index();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
        });

        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->decimal('quantity_invoiced', 18, 4)->default(0)->after('quantity_delivered');
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_lines', fn (Blueprint $t) => $t->dropColumn('quantity_invoiced'));
        foreach (['collection_notes', 'allocations', 'payments', 'etims_submissions', 'invoice_lines', 'invoices'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
