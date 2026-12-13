<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Addresses Brevo reports as undeliverable or opted out (hard bounce, invalid, blocked, spam complaint). Unsubscribes stop marketing only: consent_suppressions.. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_suppressions', function (Blueprint $table) {
            $table->sid();
            $table->string('email', 150)->unique();               // normalised (lower-case, trimmed)
            $table->string('reason', 20);                         // hard_bounce | invalid_email | blocked | spam
            $table->string('detail', 255)->nullable();            // provider reason text
            $table->string('provider', 20)->default('brevo');
            $table->string('last_message_id', 191)->nullable();
            $table->unsignedInteger('events')->default(1);
            $table->timestamp('first_event_at')->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->timestamp('released_at')->nullable();         // staff confirmed the address is fixed / re-subscribed
            $table->sidRef('released_by')->nullable();
            $table->string('release_note', 255)->nullable();
            $table->timestamps();
            $table->index(['released_at', 'reason']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_suppressions');
    }
};
