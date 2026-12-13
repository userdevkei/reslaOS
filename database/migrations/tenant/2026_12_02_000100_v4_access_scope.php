<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Patch 24 — V4 foundation, access: branch data scope (BR22), break-glass access (X-05).
 * Existing users are given every active branch so nobody loses access on upgrade; narrow them under Users.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('user_branches', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('user_id')->index();
            $table->sidRef('branch_id')->index();
            $table->sidRef('granted_by')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'branch_id']);
            $table->foreign('branch_id')->references('id')->on('branches')->cascadeOnDelete();
        });

        Schema::create('break_glass_sessions', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('user_id')->index();
            $table->string('reason', 500);
            $table->string('reference', 120)->nullable();        // incident / ticket number
            $table->timestamp('started_at');
            $table->timestamp('expires_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('actions')->default(0);      // audited actions taken under the session
            $table->sidRef('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_outcome', 20)->nullable();    // justified | not_justified
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'ended_at', 'expires_at']);
        });

        $branches = DB::table('branches')->where('is_active', true)->pluck('id');
        $now = now();
        foreach (DB::table('users')->whereNull('deleted_at')->pluck('id') as $uid) {
            foreach ($branches as $bid) {
                DB::table('user_branches')->insertOrIgnore(['id' => \App\Models\UserBranch::generateStringId(), 'user_id' => $uid, 'branch_id' => $bid,
                    'created_at' => $now, 'updated_at' => $now]);
            }
        }

        // V4 role name (RC-02): keep the existing role and its holders.
        if (! DB::table('roles')->where('name', 'Auditor (read-only)')->exists()) {
            DB::table('roles')->where('name', 'Auditor')->update(['name' => 'Auditor (read-only)']);
        }
    }

    public function down(): void
    {
        DB::table('roles')->where('name', 'Auditor (read-only)')->update(['name' => 'Auditor']);
        Schema::dropIfExists('break_glass_sessions');
        Schema::dropIfExists('user_branches');
    }
};
