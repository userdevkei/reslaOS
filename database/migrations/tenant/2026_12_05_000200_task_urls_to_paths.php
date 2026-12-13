<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Saved task / notification links were absolute (http://resla.test/…, from APP_URL in the queue worker). Keep the path only. */
return new class extends Migration {
    public function up(): void
    {
        foreach (['tasks', 'user_notifications'] as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'url')) {
                continue;
            }
            DB::table($table)->where('url', 'like', 'http%')->orderBy('id')->chunkById(500, function ($rows) use ($table) {
                foreach ($rows as $r) {
                    $path = app_path_url($r->url);
                    if ($path !== $r->url) {
                        DB::table($table)->where('id', $r->id)->update(['url' => $path]);
                    }
                }
            });
        }
    }

    public function down(): void {}
};
