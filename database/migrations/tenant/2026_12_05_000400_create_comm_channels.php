<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M016 redefined: each employee's company phone and company mailbox are official channels. Copies of what they
 * send/receive (email via mailbox sync, SMS/calls via the capture app, WhatsApp via coexistence echoes) land in
 * the customer's thread, attributed to the employee and the channel.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('comm_channels', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('user_id')->index();                         // the employee's login (owner of the channel)
            $table->sidRef('employee_id')->nullable()->index();
            $table->string('kind', 10);                                 // mailbox | phone
            $table->string('address', 190);                             // lower-case email or E.164 phone
            $table->string('ownership', 10)->default('company');        // company | personal (device)
            $table->string('provider', 20)->nullable();                 // mailbox: graph | gmail | imap · phone: capture_app
            $table->text('secret')->nullable();                         // encrypted: IMAP password (other providers use org-level credentials)
            $table->boolean('capture_sms')->default(true);
            $table->boolean('capture_calls')->default(true);
            $table->boolean('capture_whatsapp')->default(true);
            $table->string('wa_phone_number_id', 40)->nullable();       // WhatsApp Cloud API id of this number (coexistence)
            $table->string('wa_status', 20)->nullable();                // not_connected | connected | sync_pending
            $table->char('device_token_hash', 64)->nullable()->unique(); // capture app bearer token (sha256)
            $table->timestamp('device_seen_at')->nullable();
            $table->string('device_info', 190)->nullable();
            $table->json('cursor')->nullable();                         // mailbox sync position per folder
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamp('consent_at')->nullable();                // employee acknowledgement (required for personal devices)
            $table->sidRef('consent_recorded_by')->nullable();
            $table->boolean('is_active')->default(true);
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
            $table->unique(['kind', 'address']);
        });

        Schema::table('conversation_messages', function (Blueprint $table) {
            $table->sidRef('comm_channel_id')->nullable()->after('user_id')->index();
            $table->string('external_id', 191)->nullable()->after('provider_message_id');   // mailbox message id / device record id
            $table->boolean('captured')->default(false)->after('external_id');             // copy from a staff channel (not sent by RESLA)
            $table->index(['comm_channel_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::table('conversation_messages', function (Blueprint $table) {
            $table->dropIndex(['comm_channel_id', 'external_id']);
            $table->dropColumn(['comm_channel_id', 'external_id', 'captured']);
        });
        Schema::dropIfExists('comm_channels');
    }
};
