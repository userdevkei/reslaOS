<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inventory steps 1–2: locations (branches → warehouses → bins) and catalogue reference data.
 * Lives in database/migrations/tenant: every tenant gets these tables in its own database.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->sid();
            $table->string('code', 20)->unique();                 // PCS, SET, L, BOX
            $table->string('name', 80);
            $table->unsignedTinyInteger('decimals')->default(0);  // allowed decimal places: PCS 0, L 2
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('tax_classes', function (Blueprint $table) {
            $table->sid();
            $table->string('code', 20)->unique();                 // VAT16, ZERO, EXEMPT
            $table->string('name', 80);
            $table->decimal('rate', 5, 2)->default(0);
            $table->string('treatment', 20);                      // standard | zero_rated | exempt | non_vat
            $table->string('etims_code', 5)->nullable();          // KRA eTIMS tax type (confirm with accountant)
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->sid();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('type', 20);                           // head_office | branch | depot | service_centre
            $table->string('phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('city', 80)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->sidRef('manager_id')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->foreign('manager_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('branch_id');
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('type', 20);                           // main | workshop | showroom | quarantine | transit | consignment
            $table->boolean('uses_bins')->default(false);
            $table->string('notes', 255)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->foreign('branch_id')->references('id')->on('branches')->restrictOnDelete();
        });

        Schema::create('bins', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('warehouse_id');
            $table->string('code', 30);                           // e.g. A-01-03 (aisle-rack-shelf)
            $table->string('zone', 40)->nullable();
            $table->string('description', 150)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->unique(['warehouse_id', 'code']);
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
        });

        Schema::create('unit_conversions', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('from_unit_id');
            $table->sidRef('to_unit_id');
            $table->decimal('factor', 18, 6);                     // 1 from_unit = factor × to_unit
            $table->timestamps();

            $table->unique(['from_unit_id', 'to_unit_id']);
            $table->foreign('from_unit_id')->references('id')->on('units')->restrictOnDelete();
            $table->foreign('to_unit_id')->references('id')->on('units')->restrictOnDelete();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('parent_id')->nullable();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('path', 600)->nullable();             // "Engine › Filters › Oil filters" (derived)
            $table->unsignedTinyInteger('depth')->default(0);
            $table->sidRef('default_unit_id')->nullable();        // product defaults when created in this category
            $table->sidRef('default_tax_class_id')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index('path');
            $table->foreign('parent_id')->references('id')->on('categories')->restrictOnDelete();
            $table->foreign('default_unit_id')->references('id')->on('units')->nullOnDelete();
            $table->foreign('default_tax_class_id')->references('id')->on('tax_classes')->nullOnDelete();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->sid();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('type', 20);                           // oem | aftermarket | both
            $table->string('country', 80)->nullable();
            $table->string('website', 190)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('vehicle_makes', function (Blueprint $table) {
            $table->sid();
            $table->string('code', 20)->unique();
            $table->string('name', 80);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('vehicle_models', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('make_id');
            $table->string('name', 80);                           // D-Max, NQR, FVZ
            $table->string('segment', 20);                        // pickup | suv | light_truck | medium_truck | heavy_truck | bus | other
            $table->unsignedSmallInteger('year_from')->nullable();
            $table->unsignedSmallInteger('year_to')->nullable();
            $table->string('engine_codes', 190)->nullable();      // 4JJ1, 4HK1 …
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->unique(['make_id', 'name']);
            $table->foreign('make_id')->references('id')->on('vehicle_makes')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['vehicle_models', 'vehicle_makes', 'brands', 'categories', 'unit_conversions', 'bins', 'warehouses', 'branches', 'tax_classes', 'units'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
