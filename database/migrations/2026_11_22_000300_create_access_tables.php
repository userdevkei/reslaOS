<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('access_version')->default(0)->after('is_platform_admin'); // bumps invalidate cached permissions
            $table->softDeletes();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->sid();
            $table->string('key', 120)->unique();          // e.g. users.update — defined in config/permissions.php
            $table->string('group', 40)->index();
            $table->string('label', 150);
            $table->boolean('supports_limit')->default(false);
            $table->boolean('deprecated')->default(false);  // removed from code; kept for history
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->sid();
            $table->string('name', 80)->unique();
            $table->string('description', 255)->nullable();
            $table->boolean('is_system')->default(false);   // seeded template: locked, can be cloned
            $table->unsignedInteger('version')->default(1);
            $table->sidRef('created_by')->nullable();
            $table->sidRef('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('role_id');
            $table->sidRef('permission_id');
            $table->enum('scope', ['own', 'branch', 'all'])->default('all'); // used once branches exist
            $table->decimal('limit_amount', 18, 4)->nullable();             // approval/discount ceilings
            $table->char('limit_currency', 3)->nullable();
            $table->timestamps();

            $table->unique(['role_id', 'permission_id']);
            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
            $table->foreign('permission_id')->references('id')->on('permissions')->cascadeOnDelete();
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('user_id');
            $table->sidRef('role_id');
            $table->sidRef('branch_id')->nullable();         // null = all branches (branch model comes later)
            $table->timestamp('expires_at')->nullable();      // time-bound access (auditors, support)
            $table->sidRef('granted_by')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'role_id', 'branch_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('role_id')->references('id')->on('roles')->restrictOnDelete(); // can't drop a role in use
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');

        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn('access_version');
        });
    }
};
