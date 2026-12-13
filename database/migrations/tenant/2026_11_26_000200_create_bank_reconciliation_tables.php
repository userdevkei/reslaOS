<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Patch 13 — M014 bank & M-Pesa statement reconciliation. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->sid();
            $table->string('name', 120);                                 // "KCB Mombasa current", "M-Pesa paybill 123456"
            $table->string('kind', 10)->default('bank');                 // bank | mpesa | cash
            $table->string('bank_name', 80)->nullable();
            $table->string('account_no', 40)->nullable();
            $table->string('currency', 3)->default('KES');
            $table->sidRef('branch_id')->nullable();
            $table->json('methods');                                     // receipt methods that land here: ["mpesa"], ["cheque","bank","card"], ["cash"]
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('bank_imports', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('bank_account_id')->index();
            $table->string('filename', 190);
            $table->string('sha256', 64)->index();                       // the same file is not imported twice
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->decimal('closing_balance', 18, 2)->nullable();
            $table->unsignedInteger('lines')->default(0);
            $table->unsignedInteger('duplicates')->default(0);
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('bank_lines', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('bank_account_id');
            $table->sidRef('bank_import_id')->nullable()->index();
            $table->date('txn_date')->index();
            $table->string('description', 255)->nullable();
            $table->string('reference', 80)->nullable()->index();
            $table->decimal('amount', 18, 2);                            // + money in, − money out
            $table->decimal('balance', 18, 2)->nullable();
            $table->string('fingerprint', 64);                           // date|amount|reference|description — de-duplication
            $table->string('status', 10)->default('unmatched')->index(); // unmatched | matched | ignored
            $table->string('match_method', 10)->nullable();              // auto | manual | created
            $table->string('ignore_reason', 120)->nullable();
            $table->sidRef('matched_by')->nullable();
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();
            $table->unique(['bank_account_id', 'fingerprint']);
            $table->index(['bank_account_id', 'status', 'txn_date']);
        });
    }

    public function down(): void
    {
        foreach (['bank_lines', 'bank_imports', 'bank_accounts'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
