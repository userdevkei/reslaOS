<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('integrations', function (Blueprint $table) {
            $table->sid();
            $table->string('key', 40)->unique();                 // email, sms, whatsapp, daraja, maps, etims
            $table->string('driver', 40);
            $table->string('environment', 20)->default('sandbox');
            $table->boolean('enabled')->default(false);
            $table->longText('settings')->nullable();             // encrypted with APP_KEY, keyed by driver
            $table->string('webhook_token', 64);                  // secret path segment for inbound callbacks
            $table->string('status', 20)->default('unknown');     // unknown | ok | error
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->sidRef('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('integration_logs', function (Blueprint $table) {
            $table->sid();
            $table->string('integration', 40)->index();
            $table->string('operation', 80);
            $table->string('direction', 10);                      // outbound | inbound
            $table->string('status', 20)->index();                // success | failed
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('method', 10)->nullable();
            $table->string('url', 500)->nullable();
            $table->longText('request')->nullable();              // redacted
            $table->longText('response')->nullable();             // redacted, truncated
            $table->string('error', 1000)->nullable();
            $table->string('correlation_id', 40)->nullable()->index();
            $table->string('environment', 20)->nullable();
            $table->sidRef('api_client_id')->nullable()->index();
            $table->timestamp('created_at')->index();
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->sid();
            $table->string('integration', 40);
            $table->string('event', 40)->nullable();
            $table->string('external_id', 191);                   // provider id or body hash: replay/duplicate protection
            $table->longText('payload');                          // parsed JSON
            $table->longText('raw_body')->nullable();
            $table->text('headers')->nullable();
            $table->boolean('signature_valid')->nullable();
            $table->string('status', 20)->default('received')->index(); // received | processed | failed | stored
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('error', 1000)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('received_at')->index();
            $table->timestamp('processed_at')->nullable();

            $table->unique(['integration', 'external_id']);
        });

        Schema::create('api_clients', function (Blueprint $table) {
            $table->sid();
            $table->string('name', 120);
            $table->string('key_prefix', 16)->unique();
            $table->char('key_hash', 64);                         // sha256 of the full key; key itself is never stored
            $table->text('scopes');
            $table->text('allowed_ips')->nullable();
            $table->unsignedInteger('rate_limit_per_minute')->default(60);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('api_idempotency_keys', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('api_client_id');
            $table->string('key', 100);
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('response_status')->nullable(); // null = in progress
            $table->longText('response_body')->nullable();
            $table->timestamps();

            $table->unique(['api_client_id', 'key']);
            $table->index('created_at');
        });

        Schema::create('outbound_messages', function (Blueprint $table) {
            $table->sid();
            $table->string('channel', 20);                        // sms | whatsapp
            $table->string('recipient', 40);
            $table->text('body')->nullable();
            $table->string('template', 120)->nullable();
            $table->string('status', 20)->index();                // sending | sent | delivered | read | failed
            $table->string('provider_message_id', 191)->nullable()->index();
            $table->string('error', 1000)->nullable();
            $table->string('driver', 40);
            $table->string('environment', 20)->nullable();
            $table->string('related_type', 120)->nullable();
            $table->string('related_id', 40)->nullable();
            $table->sidRef('sent_by')->nullable();
            $table->sidRef('api_client_id')->nullable();
            $table->timestamps();

            $table->index(['related_type', 'related_id']);
        });

        Schema::create('mpesa_transactions', function (Blueprint $table) {
            $table->sid();
            $table->string('type', 10);                           // stk | c2b
            $table->string('status', 20)->index();                // pending | completed | failed | cancelled
            $table->string('phone', 64)->nullable();              // C2B v2 may send a masked/hashed MSISDN
            $table->decimal('amount', 14, 2);
            $table->decimal('paid_amount', 14, 2)->nullable();
            $table->string('account_reference', 40)->nullable()->index();
            $table->string('description', 60)->nullable();
            $table->string('merchant_request_id', 100)->nullable();
            $table->string('checkout_request_id', 100)->nullable()->unique();
            $table->string('mpesa_receipt', 40)->nullable()->unique();  // duplicate prevention
            $table->integer('result_code')->nullable();
            $table->string('result_desc', 255)->nullable();
            $table->string('payer_name', 150)->nullable();
            $table->string('shortcode', 20)->nullable();
            $table->timestamp('transaction_time')->nullable();
            $table->string('driver', 40);
            $table->string('environment', 20)->nullable();
            $table->longText('raw_callback')->nullable();
            $table->sidRef('initiated_by')->nullable();
            $table->sidRef('api_client_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['mpesa_transactions', 'outbound_messages', 'api_idempotency_keys', 'api_clients', 'webhook_events', 'integration_logs', 'integrations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
