<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inventory steps 3–4: M003 Product master and M038 Superseding chain.
 *
 *  product_attributes            attribute library (typed specs: text/number/select/…)
 *  category_product_attribute    which attributes a category's products are expected to carry
 *  products                      the single catalogue
 *  product_numbers               OEM alternates, supplier/aftermarket cross-references, barcodes, old numbers
 *  product_attribute_values      each product's own specs: library attributes or free-form features
 *  product_fitments              vehicle model / years / engine, with verification
 *  product_images                many per product (files/products/{id}/…, public)
 *  product_attachments           datasheets, certificates, evidence (files/product-docs/{id}/…, private)
 *  product_supersessions         effective-dated replacement links with maker-checker verification
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_attributes', function (Blueprint $table) {
            $table->sid();
            $table->string('code', 30)->unique();                 // THREAD, OD_MM, VISCOSITY
            $table->string('name', 120);
            $table->string('data_type', 20);                      // text | number | boolean | select | multiselect | date
            $table->string('unit', 20)->nullable();               // mm, V, Ah, L
            $table->json('options')->nullable();                  // select / multiselect choices
            $table->string('hint', 190)->nullable();
            $table->boolean('is_required')->default(false);       // required (for its categories) before a product goes active
            $table->boolean('is_filterable')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('category_product_attribute', function (Blueprint $table) {
            $table->sidRef('category_id');
            $table->sidRef('attribute_id');

            $table->primary(['category_id', 'attribute_id']);
            $table->foreign('category_id')->references('id')->on('categories')->cascadeOnDelete();
            $table->foreign('attribute_id')->references('id')->on('product_attributes')->cascadeOnDelete();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->sid();
            $table->string('sku', 40)->unique();
            $table->string('name', 190);
            $table->text('description')->nullable();
            $table->string('product_type', 20)->default('stock');     // stock | non_stock | service
            $table->sidRef('category_id');
            $table->sidRef('brand_id')->nullable();
            $table->string('genuineness', 20)->default('genuine');    // genuine | oem_equivalent | aftermarket
            $table->string('oem_number', 60)->nullable();             // primary OEM part number as printed
            $table->string('oem_number_norm', 60)->nullable()->index();
            $table->sidRef('base_unit_id');
            $table->sidRef('tax_class_id');
            $table->string('tracking', 10)->default('none');          // none | batch | serial
            $table->decimal('reorder_level', 18, 4)->nullable();
            $table->decimal('reorder_qty', 18, 4)->nullable();
            $table->string('status', 20)->default('draft')->index();  // draft | active | inactive | discontinued | superseded
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->string('source', 30)->default('manual');          // provenance: manual | oem_catalogue | supplier | import | migration
            $table->string('source_reference', 190)->nullable();
            $table->sidRef('created_by')->nullable();
            $table->sidRef('updated_by')->nullable();
            $table->timestamps();

            $table->index(['category_id', 'status']);
            $table->index('name');
            $table->foreign('category_id')->references('id')->on('categories')->restrictOnDelete();
            $table->foreign('brand_id')->references('id')->on('brands')->restrictOnDelete();
            $table->foreign('base_unit_id')->references('id')->on('units')->restrictOnDelete();
            $table->foreign('tax_class_id')->references('id')->on('tax_classes')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('product_numbers', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('product_id');
            $table->string('type', 20);                           // oem_alt | supplier | aftermarket | barcode | old
            $table->string('number', 60);
            $table->string('number_norm', 60)->index();
            $table->sidRef('brand_id')->nullable();               // whose number (supplier/aftermarket brand)
            $table->string('notes', 190)->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'type', 'number_norm']);
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('brand_id')->references('id')->on('brands')->nullOnDelete();
        });

        Schema::create('product_attribute_values', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('product_id');
            $table->sidRef('attribute_id')->nullable();           // null = free-form feature on this product only
            $table->string('label', 120)->nullable();             // free-form feature name
            $table->string('unit', 20)->nullable();               // free-form feature unit
            $table->string('value_text', 500)->nullable();        // text / select / display copy for every type
            $table->decimal('value_number', 20, 6)->nullable();   // number (filter/sort)
            $table->boolean('value_bool')->nullable();
            $table->date('value_date')->nullable();
            $table->json('value_json')->nullable();               // multiselect
            $table->string('source', 120)->nullable();            // where the spec comes from (no unsupported specs)
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'attribute_id']);       // MySQL allows many NULLs: free features are not constrained
            $table->index(['attribute_id', 'value_number']);
            $table->index(['attribute_id', 'value_text']);
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('attribute_id')->references('id')->on('product_attributes')->restrictOnDelete();
        });

        Schema::create('product_fitments', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('product_id');
            $table->sidRef('vehicle_model_id');
            $table->unsignedSmallInteger('year_from')->nullable();
            $table->unsignedSmallInteger('year_to')->nullable();
            $table->string('engine_code', 40)->nullable();
            $table->string('position', 40)->nullable();           // front / rear / LH / RH …
            $table->string('notes', 255)->nullable();
            $table->string('evidence', 190)->nullable();          // catalogue page, EPC reference, bulletin no.
            $table->boolean('is_verified')->default(false)->index();
            $table->sidRef('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'vehicle_model_id', 'year_from', 'year_to', 'engine_code', 'position'], 'product_fitments_unique');
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('vehicle_model_id')->references('id')->on('vehicle_models')->restrictOnDelete();
            $table->foreign('verified_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('product_id');
            $table->string('path', 255);
            $table->string('original_name', 190)->nullable();
            $table->string('mime', 60)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->string('caption', 190)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->sidRef('uploaded_by')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'sort_order']);
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('uploaded_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('product_attachments', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('product_id');
            $table->string('type', 20);                           // datasheet | certificate | catalogue | evidence | other
            $table->string('title', 190);
            $table->string('path', 255);
            $table->string('original_name', 190)->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->sidRef('uploaded_by')->nullable();
            $table->timestamps();

            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('uploaded_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('product_supersessions', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('old_product_id');
            $table->sidRef('new_product_id');
            $table->string('type', 20)->default('replaced');      // replaced (one-way) | interchangeable (two-way)
            $table->decimal('quantity_ratio', 12, 4)->default(1); // 1 old = n new (e.g. 2 when one part becomes a pair)
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('reason', 255)->nullable();
            $table->string('evidence', 190)->nullable();          // OEM bulletin / catalogue reference
            $table->string('status', 20)->default('pending')->index(); // pending | verified | rejected | ended
            $table->sidRef('created_by')->nullable();
            $table->sidRef('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('verification_note', 255)->nullable();
            $table->boolean('applied')->default(false);           // old product already flagged "superseded"
            $table->timestamps();

            $table->unique(['old_product_id', 'new_product_id']);
            $table->index(['new_product_id']);
            $table->foreign('old_product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('new_product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('verified_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_supersessions');
        Schema::dropIfExists('product_attachments');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('product_fitments');
        Schema::dropIfExists('product_attribute_values');
        Schema::dropIfExists('product_numbers');
        Schema::dropIfExists('products');
        Schema::dropIfExists('category_product_attribute');
        Schema::dropIfExists('product_attributes');
    }
};
