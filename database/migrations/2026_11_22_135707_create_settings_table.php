<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->sid();
            $table->string('group', 40);
            $table->string('key', 80);
            $table->text('value')->nullable();          // JSON-encoded, typed on read
            $table->sidRef('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['group', 'key']);
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
