<?php

use App\Models\Integration;
use Illuminate\Database\Migrations\Migration;

/** Patch 27 shipped OSCU base URLs ending in /etims-api; KRA's paths sit directly on the host. */
return new class extends Migration {
    public function up(): void
    {
        $i = Integration::where('key', 'etims')->first();
        if (! $i) {
            return;
        }
        $settings = $i->settings ?? [];
        $fix = ['sandbox_url' => 'https://etims-api-sbx.kra.go.ke', 'live_url' => 'https://etims-api.kra.go.ke'];
        $changed = false;
        foreach ($fix as $field => $url) {
            if (isset($settings['oscu'][$field]) && rtrim($settings['oscu'][$field], '/') === $url . '/etims-api') {
                $settings['oscu'][$field] = $url;
                $changed = true;
            }
        }
        if ($changed) {
            $i->settings = $settings;
            $i->save();
        }
    }

    public function down(): void {}
};
