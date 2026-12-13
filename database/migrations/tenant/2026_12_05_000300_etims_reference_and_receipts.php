<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KRA OSCU spec v2.0: code lists (selectCodeList), item classifications (selectItemClsList), per-product item
 * attributes for saveItem, the full sales response (curRcptNo/totRcptNo/intrlData/rcptSign/sdcDateTime) and an
 * original/COPY print counter (TIS spec 6.17).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('etims_codes', function (Blueprint $table) {
            $table->sid();
            $table->string('cd_cls', 3);
            $table->string('cd_cls_nm', 60)->nullable();
            $table->string('cd', 10);
            $table->string('cd_nm', 120);
            $table->string('cd_desc', 500)->nullable();
            $table->string('user_dfn_cd1', 20)->nullable();   // e.g. tax rate for class 04
            $table->unsignedInteger('srt_ord')->default(0);
            $table->boolean('use_yn')->default(true);
            $table->timestamps();
            $table->unique(['cd_cls', 'cd']);
        });

        Schema::create('etims_item_classes', function (Blueprint $table) {
            $table->sid();
            $table->string('item_cls_cd', 12)->unique();
            $table->string('name', 200)->index();
            $table->unsignedTinyInteger('level')->nullable();
            $table->string('tax_ty_cd', 5)->nullable();
            $table->boolean('use_yn')->default(true);
            $table->timestamps();
        });

        Schema::create('etims_syncs', function (Blueprint $table) {
            $table->sid();
            $table->string('environment', 10);
            $table->string('kind', 30);                     // codes | item_classes | notices | …
            $table->string('last_req_dt', 14)->default('20180101000000');
            $table->unsignedInteger('rows')->default(0);
            $table->timestamp('synced_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
            $table->unique(['environment', 'kind']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('etims_item_cls_cd', 12)->nullable()->after('tax_class_id');
            $table->string('etims_item_ty_cd', 2)->nullable()->after('etims_item_cls_cd');   // 1 raw, 2 finished, 3 service
            $table->string('etims_origin', 5)->nullable()->after('etims_item_ty_cd');        // nation code (KE, JP…)
            $table->string('etims_pkg_unit', 5)->nullable()->after('etims_origin');          // code class 17
            $table->string('etims_qty_unit', 5)->nullable()->after('etims_pkg_unit');        // code class 10
        });

        Schema::table('etims_items', function (Blueprint $table) {
            $table->sidRef('product_id')->nullable()->after('ref')->index();
            $table->string('item_ty_cd', 2)->nullable()->after('item_cls_cd');
            $table->string('pkg_unit', 5)->nullable()->after('item_ty_cd');
            $table->string('qty_unit', 5)->nullable()->after('pkg_unit');
            $table->string('tax_ty_cd', 5)->nullable()->after('qty_unit');
            $table->string('last_error', 500)->nullable()->after('registered_at');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedInteger('etims_rcpt_no')->nullable()->after('etims_invc_no');         // curRcptNo (per receipt type)
            $table->unsignedInteger('etims_total_rcpt_no')->nullable()->after('etims_rcpt_no');   // totRcptNo (all receipts)
            $table->string('etims_internal_data', 60)->nullable()->after('etims_total_rcpt_no');
            $table->timestamp('etims_sdc_at')->nullable()->after('etims_internal_data');          // sdcDateTime
            $table->string('etims_mrc_no', 30)->nullable()->after('etims_sdc_at');
            $table->unsignedSmallInteger('print_count')->default(0)->after('emailed_at');         // 2nd print onwards = COPY
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(['etims_rcpt_no', 'etims_total_rcpt_no', 'etims_internal_data', 'etims_sdc_at', 'etims_mrc_no', 'print_count']));
        Schema::table('etims_items', fn (Blueprint $t) => $t->dropColumn(['product_id', 'item_ty_cd', 'pkg_unit', 'qty_unit', 'tax_ty_cd', 'last_error']));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['etims_item_cls_cd', 'etims_item_ty_cd', 'etims_origin', 'etims_pkg_unit', 'etims_qty_unit']));
        Schema::dropIfExists('etims_syncs');
        Schema::dropIfExists('etims_item_classes');
        Schema::dropIfExists('etims_codes');
    }
};
