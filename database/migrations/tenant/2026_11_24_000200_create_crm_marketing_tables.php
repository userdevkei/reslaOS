<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Patch 4 — customer-facing growth and sourcing.
 *
 *  M039 consents (append-only ledger) · consent_suppressions · data_subject_requests
 *  M012 leads · lead_activities
 *  M027 lost_sales
 *  M016 conversations · conversation_messages
 *  M022 oem_orders · oem_order_lines            (on top of LPOs)
 *  M023 partners · partner_rfqs · partner_offers
 *  M024 sales_agents · vehicle_deals · vehicle_deal_events · agent_commissions
 *  M020 marketing_plans · marketing_activities · campaign_recipients
 */
return new class extends Migration {
    public function up(): void
    {
        /* ====================== M039 Consent ====================== */

        Schema::create('consents', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('party_id');
            $table->string('purpose', 20);                         // marketing | service | profiling | data_sharing
            $table->string('channel', 10);                         // sms | whatsapp | email | call | all
            $table->string('status', 10);                          // granted | withdrawn
            $table->string('source', 20);                          // form | verbal | whatsapp | sms_reply | web | email | import | migration | system
            $table->string('wording_version', 30)->nullable();     // notice the person agreed to
            $table->sidRef('evidence_file_id')->nullable();
            $table->string('notes', 255)->nullable();
            $table->sidRef('captured_by')->nullable();
            $table->timestamp('captured_at', 6);

            $table->index(['party_id', 'purpose', 'channel', 'captured_at']);
            $table->foreign('party_id')->references('id')->on('parties')->restrictOnDelete();
            $table->foreign('evidence_file_id')->references('id')->on('evidence_files')->restrictOnDelete();
        });

        Schema::create('consent_suppressions', function (Blueprint $table) {
            $table->sid();
            $table->string('channel', 10);                          // sms | whatsapp | email | all
            $table->string('handle', 150);                          // normalised phone / email
            $table->string('reason', 20);                           // stop_reply | complaint | erasure | bounce | manual
            $table->sidRef('party_id')->nullable();
            $table->string('notes', 255)->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->unique(['channel', 'handle']);
        });

        Schema::create('data_subject_requests', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->sidRef('party_id')->nullable();
            $table->string('requester_name', 120);
            $table->string('contact', 150);
            $table->string('type', 20);                             // access | rectification | erasure | objection | portability | restriction
            $table->text('details');
            $table->string('identity_check', 120)->nullable();      // how identity was verified
            $table->timestamp('received_at');
            $table->timestamp('due_at');
            $table->string('status', 15)->default('open')->index(); // open | in_progress | completed | rejected
            $table->text('outcome')->nullable();
            $table->sidRef('evidence_file_id')->nullable();
            $table->sidRef('handled_by')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
        });

        /* ====================== M020 Marketing (referenced by leads) ====================== */

        Schema::create('marketing_plans', function (Blueprint $table) {
            $table->sid();
            $table->date('week_start');                             // Monday
            $table->sidRef('branch_id')->nullable();                // null = company-wide
            $table->string('title', 150);
            $table->text('objectives')->nullable();
            $table->decimal('budget', 18, 2)->default(0);
            $table->string('status', 15)->default('draft')->index(); // draft | pending | approved | closed
            $table->text('review')->nullable();                     // results & lessons (on close)
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->unique(['week_start', 'branch_id']);
            $table->foreign('branch_id')->references('id')->on('branches')->restrictOnDelete();
        });

        Schema::create('marketing_activities', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('plan_id');
            $table->string('code', 30)->unique();                   // attribution code (leads, web forms)
            $table->string('channel', 15);                          // sms | whatsapp | email | social | radio | event | field | print | web
            $table->string('title', 150);
            $table->string('offer', 255)->nullable();
            $table->text('message')->nullable();                    // for sms / whatsapp / email sends
            $table->string('whatsapp_template', 120)->nullable();
            $table->json('audience')->nullable();                   // segment filters
            $table->timestamp('scheduled_at')->nullable();
            $table->sidRef('owner_id')->nullable();
            $table->decimal('budget', 18, 2)->default(0);
            $table->decimal('actual_cost', 18, 2)->default(0);
            $table->unsignedInteger('target_leads')->default(0);
            $table->string('status', 15)->default('planned')->index(); // planned | sending | done | cancelled
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('plan_id')->references('id')->on('marketing_plans')->cascadeOnDelete();
        });

        Schema::create('campaign_recipients', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('activity_id');
            $table->sidRef('party_id')->nullable();
            $table->sidRef('customer_id')->nullable();
            $table->string('handle', 150);
            $table->sidRef('outbound_message_id')->nullable();
            $table->string('status', 25)->default('queued')->index(); // queued | sent | failed | skipped_no_consent | skipped_suppressed
            $table->string('error', 255)->nullable();
            $table->timestamps();

            $table->unique(['activity_id', 'handle']);
            $table->foreign('activity_id')->references('id')->on('marketing_activities')->cascadeOnDelete();
        });

        /* ====================== M024 Agents (referenced by leads) ====================== */

        Schema::create('sales_agents', function (Blueprint $table) {
            $table->sid();
            $table->string('code', 20)->unique();
            $table->string('type', 10)->default('internal');        // internal (staff user) | external (party)
            $table->sidRef('user_id')->nullable();
            $table->sidRef('party_id')->nullable();
            $table->string('name', 150);
            $table->string('phone', 25)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('region', 80)->nullable();
            $table->string('commission_type', 10)->default('percent'); // percent | fixed
            $table->decimal('commission_value', 14, 4)->default(0);    // % of final price, or KES per unit
            $table->boolean('is_active')->default(true);
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('party_id')->references('id')->on('parties')->restrictOnDelete();
        });

        /* ====================== M012 Leads ====================== */

        Schema::create('leads', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->string('title', 190);                           // what they want
            $table->string('interest', 15)->default('parts');       // parts | service | vehicle | fleet | other
            $table->sidRef('party_id')->nullable();
            $table->sidRef('customer_id')->nullable();
            $table->string('name', 150);
            $table->string('company', 150)->nullable();
            $table->string('phone', 25)->nullable();
            $table->string('phone_norm', 20)->nullable()->index();
            $table->string('email', 150)->nullable();
            $table->string('source', 20);                           // walk_in | phone | whatsapp | web | referral | campaign | event | field | partner
            $table->sidRef('marketing_activity_id')->nullable();
            $table->sidRef('vehicle_model_id')->nullable();
            $table->decimal('estimated_value', 18, 2)->default(0);
            $table->unsignedTinyInteger('probability')->default(10);
            $table->unsignedTinyInteger('score')->default(0);
            $table->string('stage', 15)->default('new')->index();   // new | contacted | qualified | proposal | won | lost
            $table->sidRef('owner_id')->nullable();
            $table->sidRef('agent_id')->nullable();
            $table->sidRef('branch_id')->nullable();
            $table->string('next_action', 190)->nullable();
            $table->timestamp('next_action_at')->nullable();
            $table->sidRef('task_id')->nullable();
            $table->string('lost_reason', 30)->nullable();
            $table->string('lost_note', 255)->nullable();
            $table->timestamp('first_contact_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'stage']);
            $table->foreign('party_id')->references('id')->on('parties')->nullOnDelete();
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
            $table->foreign('marketing_activity_id')->references('id')->on('marketing_activities')->nullOnDelete();
            $table->foreign('vehicle_model_id')->references('id')->on('vehicle_models')->nullOnDelete();
            $table->foreign('owner_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('agent_id')->references('id')->on('sales_agents')->nullOnDelete();
            $table->foreign('branch_id')->references('id')->on('branches')->nullOnDelete();
        });

        Schema::create('lead_activities', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('lead_id');
            $table->string('kind', 15);                              // call | whatsapp | sms | email | meeting | visit | note | stage
            $table->text('body');
            $table->sidRef('user_id')->nullable();
            $table->timestamp('created_at', 6);

            $table->index(['lead_id', 'created_at']);
            $table->foreign('lead_id')->references('id')->on('leads')->cascadeOnDelete();
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->sidRef('lead_id')->nullable()->after('customer_id');
            $table->foreign('lead_id')->references('id')->on('leads')->nullOnDelete();
        });

        /* ====================== M027 Lost sales ====================== */

        Schema::create('lost_sales', function (Blueprint $table) {
            $table->sid();
            $table->timestamp('occurred_at');
            $table->sidRef('branch_id')->nullable();
            $table->sidRef('customer_id')->nullable();
            $table->sidRef('lead_id')->nullable();
            $table->string('contact_name', 150)->nullable();
            $table->string('phone', 25)->nullable();
            $table->sidRef('product_id')->nullable();
            $table->string('part_number', 60)->nullable();           // as the customer asked for it
            $table->string('description', 255)->nullable();
            $table->sidRef('vehicle_model_id')->nullable();
            $table->decimal('quantity', 18, 4)->default(1);
            $table->string('reason', 25)->index();
            $table->string('competitor', 120)->nullable();
            $table->decimal('competitor_price', 18, 2)->nullable();
            $table->decimal('our_price', 18, 2)->nullable();
            $table->decimal('estimated_value', 18, 2)->default(0);
            $table->unsignedSmallInteger('lead_time_days')->nullable(); // what we could offer
            $table->boolean('follow_up')->default(false);            // customer agreed to be called when available
            $table->string('status', 12)->default('open')->index();  // open | notified | recovered | closed
            $table->string('source', 15)->default('counter');        // counter | phone | whatsapp | web | quotation | order
            $table->sidRef('quotation_line_id')->nullable()->unique();
            $table->sidRef('sales_order_id')->nullable();             // recovered into
            $table->timestamp('notified_at')->nullable();
            $table->sidRef('captured_by')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'status']);
            $table->foreign('product_id')->references('id')->on('products')->nullOnDelete();
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
            $table->foreign('branch_id')->references('id')->on('branches')->nullOnDelete();
        });

        /* ====================== M016 Conversations ====================== */

        Schema::create('conversations', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('party_id')->nullable()->index();
            $table->string('handle', 150)->nullable()->index();      // unmatched sender (normalised phone / email)
            $table->string('display_name', 150);
            $table->string('status', 10)->default('open')->index();  // open | closed
            $table->sidRef('assigned_to')->nullable()->index();
            $table->unsignedInteger('unread')->default(0);
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamp('last_inbound_at')->nullable();
            $table->timestamp('last_whatsapp_inbound_at')->nullable(); // 24-hour service window
            $table->string('last_channel', 10)->nullable();
            $table->string('last_preview', 190)->nullable();
            $table->sidRef('lead_id')->nullable();
            $table->timestamps();

            $table->foreign('party_id')->references('id')->on('parties')->nullOnDelete();
            $table->foreign('assigned_to')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('conversation_messages', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('conversation_id');
            $table->string('channel', 10);                            // whatsapp | sms | email | call | note
            $table->string('direction', 10);                          // in | out | internal
            $table->string('handle', 150)->nullable();                // the other side's number / address
            $table->string('subject', 190)->nullable();
            $table->text('body')->nullable();
            $table->string('status', 12)->default('logged');          // received | sending | sent | delivered | read | failed | logged
            $table->sidRef('outbound_message_id')->nullable()->index();
            $table->sidRef('webhook_event_id')->nullable();
            $table->string('provider_message_id', 191)->nullable();
            $table->unsignedInteger('call_seconds')->nullable();
            $table->string('call_outcome', 30)->nullable();
            $table->sidRef('user_id')->nullable();
            $table->timestamp('occurred_at', 6);
            $table->timestamps();

            $table->index(['conversation_id', 'occurred_at']);
            $table->unique(['channel', 'provider_message_id', 'direction'], 'conv_msg_provider');
            $table->foreign('conversation_id')->references('id')->on('conversations')->cascadeOnDelete();
        });

        /* ====================== M022 Isuzu East Africa orders ====================== */

        Schema::create('oem_orders', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('purchase_order_id')->unique();
            $table->string('order_type', 10)->default('stock');       // stock | vor | special | campaign
            $table->string('oem_reference', 60)->nullable();          // distributor's order number
            $table->string('acknowledgement_no', 60)->nullable();
            $table->string('status', 20)->default('preparing')->index(); // preparing | submitted | acknowledged | partially_shipped | shipped | closed | cancelled
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->date('eta')->nullable();
            $table->string('shipment_ref', 120)->nullable();           // distributor invoice / waybill
            $table->text('notes')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders')->cascadeOnDelete();
        });

        Schema::create('oem_order_lines', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('oem_order_id');
            $table->sidRef('purchase_order_line_id')->unique();
            $table->sidRef('sales_order_line_id')->nullable()->index(); // customer this is for (backorder / special order)
            $table->decimal('confirmed_qty', 18, 4)->default(0);
            $table->decimal('backorder_qty', 18, 4)->default(0);
            $table->decimal('shipped_qty', 18, 4)->default(0);
            $table->decimal('cancelled_qty', 18, 4)->default(0);
            $table->string('oem_status', 20)->default('pending');      // pending | confirmed | backordered | partially_shipped | shipped | cancelled | superseded
            $table->date('eta')->nullable();
            $table->string('superseded_by', 60)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamp('updated_from_oem_at')->nullable();
            $table->timestamps();

            $table->foreign('oem_order_id')->references('id')->on('oem_orders')->cascadeOnDelete();
            $table->foreign('purchase_order_line_id')->references('id')->on('purchase_order_lines')->cascadeOnDelete();
        });

        /* ====================== M023 Partner network ====================== */

        Schema::create('partners', function (Blueprint $table) {
            $table->sid();
            $table->string('code', 20)->unique();
            $table->sidRef('party_id');
            $table->sidRef('supplier_id')->nullable();                  // to raise LPOs for awarded RFQs
            $table->string('type', 15);                                  // dealer | parts_trader | workshop | courier | importer
            $table->json('capabilities')->nullable();                    // sourcing | fulfilment | fitting | delivery
            $table->string('regions', 190)->nullable();
            $table->string('status', 12)->default('prospect')->index(); // prospect | active | suspended | terminated
            $table->string('agreement_ref', 60)->nullable();
            $table->date('agreement_start')->nullable();
            $table->date('agreement_end')->nullable();
            $table->string('terms', 500)->nullable();
            $table->text('notes')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->foreign('party_id')->references('id')->on('parties')->restrictOnDelete();
            $table->foreign('supplier_id')->references('id')->on('suppliers')->nullOnDelete();
        });

        Schema::create('partner_rfqs', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->sidRef('product_id')->nullable();
            $table->string('part_number', 60)->nullable();
            $table->string('description', 255);
            $table->decimal('quantity', 18, 4);
            $table->date('needed_by')->nullable();
            $table->sidRef('branch_id')->nullable();
            $table->sidRef('sales_order_line_id')->nullable();
            $table->sidRef('lost_sale_id')->nullable();
            $table->json('invited')->nullable();                         // partner ids asked
            $table->string('status', 12)->default('open')->index();     // open | awarded | cancelled
            $table->sidRef('awarded_offer_id')->nullable();
            $table->sidRef('purchase_order_id')->nullable();
            $table->timestamp('closes_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('partner_offers', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('rfq_id');
            $table->sidRef('partner_id');
            $table->decimal('unit_price', 18, 2);
            $table->decimal('freight', 18, 2)->default(0);               // per unit, KES
            $table->decimal('quantity_available', 18, 4);
            $table->unsignedSmallInteger('lead_days')->default(0);
            $table->string('genuineness', 20)->default('genuine');       // genuine | oem_equivalent | aftermarket
            $table->unsignedSmallInteger('warranty_months')->default(0);
            $table->date('valid_until')->nullable();
            $table->string('received_via', 15)->default('phone');
            $table->string('notes', 255)->nullable();
            $table->string('status', 10)->default('received');           // received | selected | declined
            $table->sidRef('recorded_by')->nullable();
            $table->timestamps();

            $table->unique(['rfq_id', 'partner_id']);
            $table->foreign('rfq_id')->references('id')->on('partner_rfqs')->cascadeOnDelete();
            $table->foreign('partner_id')->references('id')->on('partners')->restrictOnDelete();
        });

        /* ====================== M024 Vehicle deals ====================== */

        Schema::create('vehicle_deals', function (Blueprint $table) {
            $table->sid();
            $table->string('number', 30)->unique();
            $table->sidRef('lead_id')->nullable();
            $table->sidRef('customer_id')->nullable();
            $table->sidRef('agent_id')->nullable();
            $table->sidRef('branch_id')->nullable();
            $table->sidRef('vehicle_model_id')->nullable();
            $table->string('configuration', 255)->nullable();            // body, cab, colour, spec
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->string('finance_type', 15)->default('cash');         // cash | bank | asset_finance | lease | tender
            $table->string('financier', 120)->nullable();
            $table->string('trade_in', 255)->nullable();
            $table->decimal('budget', 18, 2)->nullable();
            $table->decimal('quoted_price', 18, 2)->nullable();          // per unit incl. VAT
            $table->decimal('final_price', 18, 2)->nullable();
            $table->string('stage', 25)->default('enquiry')->index();
            $table->string('allocation_ref', 60)->nullable();            // distributor allocation / indent
            $table->string('chassis_no', 30)->nullable();
            $table->string('engine_no', 30)->nullable();
            $table->string('registration', 15)->nullable();
            $table->date('expected_handover')->nullable();
            $table->timestamp('handed_over_at')->nullable();
            $table->string('lost_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->foreign('lead_id')->references('id')->on('leads')->nullOnDelete();
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
            $table->foreign('agent_id')->references('id')->on('sales_agents')->nullOnDelete();
        });

        Schema::create('vehicle_deal_events', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('vehicle_deal_id');
            $table->string('stage', 25);
            $table->string('note', 500)->nullable();
            $table->sidRef('user_id')->nullable();
            $table->timestamp('created_at', 6);

            $table->foreign('vehicle_deal_id')->references('id')->on('vehicle_deals')->cascadeOnDelete();
        });

        Schema::create('agent_commissions', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('agent_id');
            $table->sidRef('vehicle_deal_id')->unique();
            $table->decimal('base_amount', 18, 2);
            $table->decimal('amount', 18, 2);
            $table->string('basis', 120);
            $table->string('status', 10)->default('pending')->index();   // pending | approved | paid | cancelled
            $table->sidRef('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('paid_reference', 120)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->sidRef('paid_by')->nullable();
            $table->timestamps();

            $table->foreign('agent_id')->references('id')->on('sales_agents')->restrictOnDelete();
            $table->foreign('vehicle_deal_id')->references('id')->on('vehicle_deals')->cascadeOnDelete();
        });

        // Consent ledger is append-only (DPA evidence): no UPDATE / DELETE on MySQL.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared("CREATE TRIGGER consents_no_update BEFORE UPDATE ON consents FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'consents is append-only'");
            DB::unprepared("CREATE TRIGGER consents_no_delete BEFORE DELETE ON consents FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'consents is append-only'");
        }

        // Existing customer consent flags become the first ledger entries.
        $now = now()->format('Y-m-d H:i:s.u');
        foreach (DB::table('customers')->get(['party_id', 'consent_sms', 'consent_email', 'consent_whatsapp', 'consent_source', 'consent_updated_at']) as $c) {
            foreach (['sms' => $c->consent_sms, 'email' => $c->consent_email, 'whatsapp' => $c->consent_whatsapp] as $channel => $on) {
                if ($on) {
                    DB::table('consents')->insert([
                        'id' => \App\Models\Consent::generateStringId(), 'party_id' => $c->party_id, 'purpose' => 'marketing', 'channel' => $channel,
                        'status' => 'granted', 'source' => 'migration', 'notes' => $c->consent_source ? mb_substr("Recorded on customer: {$c->consent_source}", 0, 255) : 'Recorded on customer before the consent register',
                        'captured_at' => $c->consent_updated_at ?? $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS consents_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS consents_no_delete');
        }
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropForeign(['lead_id']);
            $table->dropColumn('lead_id');
        });
        foreach (['agent_commissions', 'vehicle_deal_events', 'vehicle_deals', 'partner_offers', 'partner_rfqs', 'partners', 'oem_order_lines', 'oem_orders',
                  'conversation_messages', 'conversations', 'lost_sales', 'lead_activities', 'leads', 'sales_agents', 'campaign_recipients',
                  'marketing_activities', 'marketing_plans', 'data_subject_requests', 'consent_suppressions', 'consents'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
