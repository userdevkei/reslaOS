<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who the tenant's main administrator is (user id inside the tenant DB), for welcome / password-reset emails and edits. */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->table('tenants', function (Blueprint $table) {
            $table->string('admin_user_id', 12)->nullable()->after('modules');
            $table->string('admin_email', 190)->nullable()->after('admin_user_id');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('tenants', fn (Blueprint $t) => $t->dropColumn(['admin_user_id', 'admin_email']));
    }
};
