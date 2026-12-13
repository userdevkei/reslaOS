<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Patch 14 — M018 Workshop bay management, M017 Gate tracking / chain of custody. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('workshop_bays', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('branch_id')->index();
            $table->string('code', 15);
            $table->string('name', 80);
            $table->string('kind', 20)->default('general');              // general | electrical | body | alignment | wash | pdi
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['branch_id', 'code']);
        });

        Schema::create('service_jobs', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();                      // JOB-2026-00001
            $table->sidRef('branch_id')->index();
            $table->sidRef('customer_id')->index();
            $table->sidRef('customer_vehicle_id')->index();
            $table->string('status', 25)->default('booked')->index();
            $table->string('job_type', 20)->default('service');          // service | repair | warranty | inspection | accident | pdi
            $table->string('priority', 10)->default('normal');           // normal | urgent
            $table->timestamp('booked_for')->nullable()->index();
            $table->timestamp('promised_at')->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->text('complaint');                                   // customer's words
            $table->text('diagnosis')->nullable();
            $table->text('recommendations')->nullable();                 // advised, not done → next visit
            $table->sidRef('warehouse_id')->nullable();                  // parts source
            $table->sidRef('bay_id')->nullable()->index();
            $table->sidRef('advisor_id')->nullable()->index();
            $table->sidRef('technician_id')->nullable()->index();        // lead technician
            $table->timestamp('arrived_at')->nullable();
            $table->unsignedInteger('odometer_in')->nullable();
            $table->unsignedInteger('odometer_out')->nullable();
            $table->string('fuel_in', 5)->nullable();                    // E, 1/4, 1/2, 3/4, F
            $table->timestamp('authorised_at')->nullable();
            $table->decimal('authorised_total', 18, 2)->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('qc_at')->nullable();
            $table->sidRef('qc_by')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->sidRef('released_by')->nullable();
            $table->timestamp('exited_at')->nullable();                  // gate exit recorded
            $table->sidRef('invoice_id')->nullable()->index();
            $table->decimal('labour_total', 18, 2)->default(0);          // authorised lines, excl. VAT
            $table->decimal('parts_total', 18, 2)->default(0);
            $table->decimal('other_total', 18, 2)->default(0);
            $table->decimal('tax_total', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->unsignedInteger('next_service_km')->nullable();
            $table->date('next_service_date')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
            $table->foreign('customer_id')->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('customer_vehicle_id')->references('id')->on('customer_vehicles')->restrictOnDelete();
        });

        Schema::create('service_job_lines', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('service_job_id')->index();
            $table->unsignedSmallInteger('line_no');
            $table->string('type', 10);                                  // labour | part | sublet | fee
            $table->sidRef('product_id')->nullable()->index();
            $table->string('description', 255);
            $table->decimal('quantity', 18, 4);                          // hours for labour (flat rate billed)
            $table->string('unit', 20)->nullable();
            $table->decimal('unit_price', 18, 4);
            $table->decimal('discount_percent', 6, 3)->default(0);
            $table->decimal('net_price', 18, 4);
            $table->sidRef('tax_class_id')->nullable();
            $table->decimal('tax_rate', 6, 3)->default(0);
            $table->decimal('line_total', 18, 2);                        // excl. VAT
            $table->string('status', 12)->default('proposed');           // proposed | authorised | declined
            $table->boolean('is_variation')->default(false);             // added after the estimate was authorised
            $table->sidRef('authorisation_id')->nullable();
            $table->sidRef('technician_id')->nullable();
            $table->decimal('quantity_issued', 18, 4)->default(0);       // parts out of stores to the job
            $table->string('price_source', 40)->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
            $table->foreign('service_job_id')->references('id')->on('service_jobs')->cascadeOnDelete();
        });

        Schema::create('service_job_authorisations', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('service_job_id')->index();
            $table->string('kind', 10);                                  // estimate | variation
            $table->decimal('amount', 18, 2);                            // incl. VAT, lines authorised by this record
            $table->string('method', 15);                                // in_person | phone | email | whatsapp | signature
            $table->string('authorised_by_name', 120);
            $table->string('reference', 120)->nullable();                // call time, email subject, message id
            $table->string('note', 500)->nullable();
            $table->sidRef('evidence_file_id')->nullable();              // signature / screenshot
            $table->sidRef('recorded_by');
            $table->timestamps();
        });

        Schema::create('service_job_inspections', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('service_job_id')->index();
            $table->string('stage', 12);                                 // arrival | diagnosis | qc | road_test
            $table->json('results');                                     // [{key,label,result: ok|attention|fail|na, note}]
            $table->boolean('passed')->nullable();
            $table->unsignedInteger('odometer')->nullable();
            $table->text('notes')->nullable();
            $table->sidRef('inspected_by');
            $table->timestamps();
        });

        Schema::create('service_job_time_logs', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('service_job_id')->index();
            $table->sidRef('service_job_line_id')->nullable();
            $table->sidRef('technician_id')->index();
            $table->sidRef('bay_id')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('minutes')->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
            $table->index(['technician_id', 'ended_at']);
        });

        Schema::create('gate_passes', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();                      // GP-2026-00001
            $table->sidRef('branch_id')->index();
            $table->string('kind', 10)->default('vehicle');              // vehicle | goods
            $table->string('subject_type', 100)->nullable();
            $table->sidRef('subject_id')->nullable();
            $table->string('registration', 15)->nullable();
            $table->string('registration_norm', 15)->nullable()->index();
            $table->string('description', 255);
            $table->string('issued_to', 120)->nullable();
            $table->string('token', 40)->unique();                       // QR on the printed pass
            $table->timestamp('valid_until');
            $table->string('status', 10)->default('issued');             // issued | used | void
            $table->timestamp('used_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->sidRef('issued_by');
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('gate_movements', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('branch_id')->index();
            $table->string('direction', 3);                              // in | out
            $table->string('kind', 10)->default('vehicle');              // vehicle | goods | visitor
            $table->string('purpose', 20)->nullable();                   // service | delivery | collection | supplier | staff | visitor | test_drive | other
            $table->string('registration', 15)->nullable();
            $table->string('registration_norm', 15)->nullable()->index();
            $table->string('vin', 30)->nullable();
            $table->string('description', 255)->nullable();
            $table->string('subject_type', 100)->nullable();
            $table->sidRef('subject_id')->nullable();
            $table->sidRef('gate_pass_id')->nullable()->index();
            $table->string('driver_name', 120)->nullable();
            $table->string('driver_id_no', 30)->nullable();
            $table->string('driver_phone', 30)->nullable();
            $table->string('custody_from', 120)->nullable();             // who handed over
            $table->string('custody_to', 120)->nullable();               // who took responsibility
            $table->unsignedInteger('odometer')->nullable();
            $table->string('fuel_level', 5)->nullable();
            $table->string('condition', 10)->default('ok');              // ok | damage
            $table->text('condition_notes')->nullable();
            $table->string('seal_no', 40)->nullable();
            $table->boolean('override')->default(false);                 // exit without a pass (gate.override)
            $table->string('override_reason', 255)->nullable();
            $table->sidRef('signature_file_id')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->sidRef('recorded_by');
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::table('customer_vehicles', function (Blueprint $table) {
            $table->date('last_service_at')->nullable()->after('odometer_km');
            $table->unsignedInteger('last_service_km')->nullable()->after('last_service_at');
            $table->date('next_service_date')->nullable()->index()->after('last_service_km');
            $table->unsignedInteger('next_service_km')->nullable()->after('next_service_date');
            $table->timestamp('reminded_at')->nullable()->after('next_service_km');
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->sidRef('service_job_id')->nullable()->index()->after('sales_delivery_id');
        });
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->sidRef('service_job_line_id')->nullable()->after('sales_order_line_id');
        });
    }

    public function down(): void
    {
        Schema::table('invoice_lines', fn (Blueprint $t) => $t->dropColumn('service_job_line_id'));
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('service_job_id'));
        Schema::table('customer_vehicles', fn (Blueprint $t) => $t->dropColumn(['last_service_at', 'last_service_km', 'next_service_date', 'next_service_km', 'reminded_at']));
        foreach (['gate_movements', 'gate_passes', 'service_job_time_logs', 'service_job_inspections', 'service_job_authorisations', 'service_job_lines', 'service_jobs', 'workshop_bays'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
