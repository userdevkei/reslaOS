<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Patch 66 — V4 controls that close the last gaps on twelve requirements:
 *  BR06/BR07/J03  quote lines carry tax, gross and their own validity; acceptance is by line AND quantity, and idempotent
 *  FR-01          customer relationships (parent, fleet operator, guarantor…)
 *  FR-04          leads can be deferred with a reason and a date they come back
 *  FR-07          fitment evidence: where it came from, a file, and who verified it
 *  FR-12          stock holds register (quarantine with owner, reason, review date and a second-person release)
 *  RC-27          lost sales record the channel the customer agreed to be called back on
 *  X-05           break-glass reviews fall due one working day after the session ends
 *  NF-04          periodic access reviews
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('quotation_lines', function (Blueprint $table) {
            $table->decimal('tax_amount', 18, 2)->default(0)->after('line_total');
            $table->decimal('gross_total', 18, 2)->default(0)->after('tax_amount');   // line_total + tax
            $table->date('valid_until')->nullable()->after('lead_time');            // null = the quotation's validity
            $table->decimal('accepted_quantity', 18, 4)->nullable()->after('status'); // what the customer took (≤ quantity)
        });
        DB::table('quotation_lines')->update([
            'tax_amount'  => DB::raw('ROUND(line_total * tax_rate / 100, 2)'),
            'gross_total' => DB::raw('ROUND(line_total + line_total * tax_rate / 100, 2)'),
        ]);
        DB::table('quotation_lines')->where('status', 'accepted')->update(['accepted_quantity' => DB::raw('quantity')]);

        Schema::table('quotation_acceptances', function (Blueprint $table) {
            $table->string('idempotency_key', 64)->nullable()->unique()->after('quotation_id');
        });

        Schema::create('customer_relationships', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('customer_id')->index();
            $table->sidRef('related_customer_id')->nullable()->index();   // another account in the system …
            $table->sidRef('party_id')->nullable()->index();              // … or any party (fleet owner, guarantor not yet a customer)
            $table->string('type', 20);                                   // parent | subsidiary | fleet_operator | fleet_owner | guarantor | referrer | branch_of | other
            $table->string('note', 255)->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
            $table->foreign('related_customer_id')->references('id')->on('customers')->cascadeOnDelete();
            $table->foreign('party_id')->references('id')->on('parties')->restrictOnDelete();
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->date('deferred_until')->nullable()->after('lost_note');
            $table->string('defer_reason', 30)->nullable()->after('deferred_until');
            $table->string('defer_note', 255)->nullable()->after('defer_reason');
            $table->string('stage_before_defer', 15)->nullable()->after('defer_note');
        });

        Schema::table('product_fitments', function (Blueprint $table) {
            $table->string('evidence_source', 20)->nullable()->after('notes');       // oem_epc | oem_bulletin | supplier_catalogue | physical_check | workshop_fitted | customer_report
            $table->sidRef('evidence_file_id')->nullable()->after('evidence');
            $table->string('verify_note', 255)->nullable()->after('verified_at');
            $table->foreign('evidence_file_id')->references('id')->on('evidence_files')->restrictOnDelete();
        });

        Schema::create('stock_holds', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();                       // HLD-2026-00001
            $table->sidRef('product_id');
            $table->sidRef('warehouse_id');
            $table->sidRef('bin_id')->nullable();
            $table->string('lot', 60)->nullable();
            $table->decimal('quantity', 18, 4);
            $table->string('reason', 25);                                 // suspected_damage | quality_check | supplier_claim | counterfeit_suspicion | recall | count_variance | other
            $table->string('note', 500)->nullable();
            $table->string('status', 20)->default('held')->index();      // held | release_requested | released | written_off
            $table->date('review_by');
            $table->sidRef('owner_id')->nullable();                       // who must resolve it
            $table->sidRef('placed_by')->nullable();
            $table->timestamp('placed_at');
            $table->string('release_to', 15)->nullable();                 // available | damaged
            $table->string('release_note', 500)->nullable();
            $table->sidRef('release_requested_by')->nullable();
            $table->timestamp('release_requested_at')->nullable();
            $table->sidRef('released_by')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->sidRef('evidence_file_id')->nullable();
            $table->timestamps();
            $table->index(['product_id', 'status']);
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
            $table->foreign('bin_id')->references('id')->on('bins')->restrictOnDelete();
        });

        Schema::table('lost_sales', function (Blueprint $table) {
            $table->string('follow_up_channel', 10)->nullable()->after('follow_up');   // call | sms | whatsapp | email
        });

        Schema::table('break_glass_sessions', function (Blueprint $table) {
            $table->timestamp('review_due_at')->nullable()->after('ended_at');
            $table->timestamp('review_escalated_at')->nullable()->after('review_due_at');
        });
        foreach (DB::table('break_glass_sessions')->whereNull('reviewed_at')->get() as $s) {
            DB::table('break_glass_sessions')->where('id', $s->id)->update([
                'review_due_at' => \App\Support\WorkingDays::nextEndOfDay(\Illuminate\Support\Carbon::parse($s->ended_at ?? $s->expires_at)),
            ]);
        }

        Schema::create('access_reviews', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('user_id')->index();                           // whose access was reviewed
            $table->string('outcome', 20);                                // keep | reduce | disable
            $table->string('note', 500)->nullable();
            $table->json('snapshot');                                     // roles, branches and conflicts at review time
            $table->sidRef('reviewed_by');
            $table->timestamp('reviewed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_reviews');
        Schema::table('break_glass_sessions', fn (Blueprint $t) => $t->dropColumn(['review_due_at', 'review_escalated_at']));
        Schema::table('lost_sales', fn (Blueprint $t) => $t->dropColumn('follow_up_channel'));
        Schema::dropIfExists('stock_holds');
        Schema::table('product_fitments', function (Blueprint $t) {
            $t->dropForeign(['evidence_file_id']);
            $t->dropColumn(['evidence_source', 'evidence_file_id', 'verify_note']);
        });
        Schema::table('leads', fn (Blueprint $t) => $t->dropColumn(['deferred_until', 'defer_reason', 'defer_note', 'stage_before_defer']));
        Schema::dropIfExists('customer_relationships');
        Schema::table('quotation_acceptances', function (Blueprint $t) {
            $t->dropUnique(['idempotency_key']);
            $t->dropColumn('idempotency_key');
        });
        Schema::table('quotation_lines', fn (Blueprint $t) => $t->dropColumn(['tax_amount', 'gross_total', 'valid_until', 'accepted_quantity']));
    }
};
