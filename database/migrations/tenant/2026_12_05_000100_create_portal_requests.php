<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** E1.5 / FR-06: quote requests (enquiries) raised by customers in the portal; sales turns them into quotations. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('portal_requests', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->sidRef('customer_id')->index();
            $table->sidRef('user_id')->nullable();                     // portal user who asked
            $table->sidRef('branch_id')->nullable()->index();          // customer's home branch → sales queue
            $table->sidRef('customer_vehicle_id')->nullable();
            $table->string('vehicle_text', 120)->nullable();           // registration / chassis when not on file
            $table->string('needed_by', 40)->nullable();               // free text: "this week", date…
            $table->text('notes')->nullable();
            $table->string('status', 15)->default('submitted')->index(); // submitted | in_review | quoted | closed | cancelled
            $table->sidRef('quotation_id')->nullable();
            $table->sidRef('handled_by')->nullable();
            $table->string('close_reason', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('portal_request_lines', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('portal_request_id')->index();
            $table->unsignedSmallInteger('line_no');
            $table->string('part_number', 60)->nullable();
            $table->string('description', 255);
            $table->decimal('quantity', 12, 2)->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_request_lines');
        Schema::dropIfExists('portal_requests');
    }
};
