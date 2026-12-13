<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Patch 20: job card flow check-in → troubleshoot → estimate. Jobs sitting in the retired "checked_in" state move to troubleshooting. */
return new class extends Migration {
    public function up(): void
    {
        DB::table('service_jobs')->where('status', 'checked_in')->update(['status' => 'troubleshooting']);
        DB::table('workflow_instances')->where('workflow', 'service_job')->where('state', 'checked_in')->update(['state' => 'troubleshooting']);
        DB::table('workflow_instances')->where('workflow', 'service_job')->where('previous_state', 'checked_in')->update(['previous_state' => 'troubleshooting']);
    }

    public function down(): void
    {
        DB::table('service_jobs')->whereIn('status', ['troubleshooting', 'estimating'])->update(['status' => 'checked_in']);
        DB::table('workflow_instances')->where('workflow', 'service_job')->whereIn('state', ['troubleshooting', 'estimating'])->update(['state' => 'checked_in']);
    }
};
