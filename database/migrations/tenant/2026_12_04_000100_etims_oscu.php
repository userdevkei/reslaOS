<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M009 eTIMS OSCU: one KRA device (bhfId + serial + cmcKey) per branch and environment, item registry, invoice sequence. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('etims_devices', function (Blueprint $table) {
            $table->sid();
            $table->string('environment', 10)->default('sandbox');       // sandbox | live — KRA issues separate cmcKeys
            $table->sidRef('branch_id')->nullable();                     // null = default device (head office / any branch without its own)
            $table->string('bhf_id', 3)->default('00');                  // KRA branch id: 00 = head office
            $table->string('device_serial', 60);                         // dvcSrlNo from the eTIMS OSCU application approval
            $table->text('cmc_key')->nullable();                         // encrypted; issued once on initialisation
            $table->string('sdc_id', 40)->nullable();                    // control unit id (printed on receipts)
            $table->string('mrc_no', 40)->nullable();
            $table->unsignedBigInteger('last_invc_no')->default(0);      // OSCU invcNo must be a gap-free integer sequence per device
            $table->string('status', 15)->default('new');                // new | ready | error
            $table->string('last_error', 500)->nullable();
            $table->timestamp('initialised_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->sidRef('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['environment', 'bhf_id']);
            $table->index(['environment', 'branch_id']);
        });

        Schema::create('etims_items', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('etims_device_id')->index();
            $table->string('ref', 80);                                   // product id, or "svc:<sha1 of description>" for lines without a product
            $table->string('item_cd', 20);                               // KE + type + pkg unit + qty unit + 7-digit sequence
            $table->string('item_cls_cd', 12);
            $table->string('name', 200);
            $table->timestamp('registered_at')->nullable();
            $table->timestamps();
            $table->unique(['etims_device_id', 'ref']);
            $table->unique(['etims_device_id', 'item_cd']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->sidRef('etims_device_id')->nullable()->after('etims_error');
            $table->unsignedBigInteger('etims_invc_no')->nullable()->after('etims_device_id');   // assigned once, reused on retry
        });

        // The old placeholder "mock" driver becomes "manual" (same behaviour: nothing is sent to KRA).
        if (Schema::hasTable('integrations')) {
            DB::table('integrations')->where('key', 'etims')->where('driver', 'mock')->update(['driver' => 'manual', 'status' => 'unknown']);
        }
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(['etims_device_id', 'etims_invc_no']));
        Schema::dropIfExists('etims_items');
        Schema::dropIfExists('etims_devices');
    }
};
