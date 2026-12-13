<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central database (php artisan tenancy:install / migrate --database=central --path=database/migrations/central).
 * Tenants and their domains, plus the queue tables: one worker serves every tenant, each job carries its tenant id.
 */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->create('tenants', function (Blueprint $table) {
            $table->string('id', 12)->primary();
            $table->string('name', 150);
            $table->string('slug', 40)->unique();
            $table->string('database', 64)->unique();
            $table->boolean('is_landlord')->default(false);
            $table->string('status', 12)->default('provisioning');   // provisioning | active | suspended | failed
            $table->json('modules')->nullable();                        // enabled module keys (core is implicit)
            $table->string('files_root', 255)->nullable();              // null = default (/files for the landlord)
            $table->string('suspended_reason', 255)->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->text('last_error')->nullable();
            $table->string('created_by', 190)->nullable();             // name <email> of the landlord admin
            $table->timestamps();
        });

        Schema::connection('central')->create('tenant_domains', function (Blueprint $table) {
            $table->string('id', 12)->primary();
            $table->string('tenant_id', 12)->index();
            $table->string('domain', 190)->unique();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });

        Schema::connection('central')->create('tenant_events', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id', 12)->index();
            $table->string('event', 40);                                // created | modules_changed | suspended | activated | domain_added …
            $table->json('data')->nullable();
            $table->string('by', 190)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        // Shared queue (QUEUE_CONNECTION=database): jobs from every tenant, tagged with tenant_id in the payload.
        Schema::connection('central')->create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        Schema::connection('central')->create('job_batches', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->integer('total_jobs');
            $table->integer('pending_jobs');
            $table->integer('failed_jobs');
            $table->longText('failed_job_ids');
            $table->mediumText('options')->nullable();
            $table->integer('cancelled_at')->nullable();
            $table->integer('created_at');
            $table->integer('finished_at')->nullable();
        });
        Schema::connection('central')->create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['failed_jobs', 'job_batches', 'jobs', 'tenant_events', 'tenant_domains', 'tenants'] as $t) {
            Schema::connection('central')->dropIfExists($t);
        }
    }
};
