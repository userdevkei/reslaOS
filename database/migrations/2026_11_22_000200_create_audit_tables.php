<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        $isMysql = in_array($driver, ['mysql', 'mariadb'], true);
        $bin = fn ($column) => $isMysql ? $column->charset('ascii')->collation('ascii_bin') : $column;

        Schema::create('audit_logs', function (Blueprint $table) use ($bin) {
            $table->sid();
            $table->unsignedBigInteger('seq')->unique();              // gap-free order of the hash chain
            $table->string('event', 40)->index();                      // created, updated, auth.login, settings.updated…
            $table->string('description', 255);
            $table->string('subject_type', 120)->nullable();           // model class or logical type (e.g. "settings")
            $bin($table->string('subject_id', 40)->nullable());
            $table->string('subject_label', 190)->nullable();          // snapshot, survives renames/deletes
            $table->sidRef('causer_id')->nullable()->index();          // no FK: users with history must stay referable
            $table->string('causer_name', 190)->nullable();            // snapshot
            $table->string('causer_email', 150)->nullable();           // snapshot
            $table->longText('old_values')->nullable();                // canonical JSON (text, not JSON type: byte-exact for hashing)
            $table->longText('new_values')->nullable();
            $table->text('meta')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('method', 10)->nullable();
            $table->string('route', 120)->nullable();
            $table->string('channel', 20);                             // web | console
            $bin($table->string('request_id', 40)->nullable()->index());
            $table->timestamp('created_at', 6)->index();
            $bin($table->char('prev_hash', 64));
            $bin($table->char('hash', 64));

            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('audit_chain', function (Blueprint $table) use ($bin) {
            $table->sid();
            $table->unsignedBigInteger('last_seq')->default(0);
            $bin($table->char('last_hash', 64));
            $table->timestamp('updated_at', 6)->nullable();
        });

        DB::table('audit_chain')->insert(['id' => 'main', 'last_seq' => 0, 'last_hash' => str_repeat('0', 64)]);

        // Append-only at database level. (Tamper *evidence* comes from the hash chain: php artisan audit:verify)
        if ($isMysql) {
            DB::unprepared("CREATE TRIGGER audit_logs_no_update BEFORE UPDATE ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only'");
            DB::unprepared("CREATE TRIGGER audit_logs_no_delete BEFORE DELETE ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only'");
        } elseif ($driver === 'sqlite') {
            DB::unprepared("CREATE TRIGGER audit_logs_no_update BEFORE UPDATE ON audit_logs BEGIN SELECT RAISE(ABORT, 'audit_logs is append-only'); END");
            DB::unprepared("CREATE TRIGGER audit_logs_no_delete BEFORE DELETE ON audit_logs BEGIN SELECT RAISE(ABORT, 'audit_logs is append-only'); END");
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_delete');
        Schema::dropIfExists('audit_chain');
        Schema::dropIfExists('audit_logs');
    }
};
