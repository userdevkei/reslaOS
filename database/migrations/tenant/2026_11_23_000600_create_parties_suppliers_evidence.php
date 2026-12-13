<?php

use App\Models\Party;
use App\Services\Parties\PartyMatcher;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FND-02 shared party record, M006 suppliers (onboarding, documents, contacts, reviews), FND-05 evidence files.
 *
 *  evidence_files       every uploaded proof (certificates, delivery notes…) with SHA-256, verified on download
 *  parties              one record per real-world person/organisation, whatever roles it plays
 *  party_contacts       people at a party (sales rep, accounts, driver…)
 *  suppliers            + party_id, onboarding status, category, bank/payment details, VAT flag, rating
 *  supplier_documents   KRA PIN certificate, tax compliance, incorporation… with numbers and expiry
 *  supplier_reviews     periodic scored reviews (quality, delivery, price, service)
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('evidence_files', function (Blueprint $table) {
            $table->sid();
            $table->string('category', 40)->index();                   // supplier_document | product_document | …
            $table->string('owner_type', 100)->nullable();
            $table->sidRef('owner_id')->nullable();
            $table->string('original_name', 190);
            $table->string('path', 255);
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->char('sha256', 64)->index();
            $table->string('integrity', 10)->nullable();               // ok | mismatch | missing (last check)
            $table->timestamp('verified_at')->nullable();
            $table->sidRef('uploaded_by')->nullable();
            $table->timestamp('voided_at')->nullable();                // never deleted — voided with a reason
            $table->sidRef('voided_by')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['owner_type', 'owner_id']);
        });

        Schema::create('parties', function (Blueprint $table) {
            $table->sid();
            $table->string('kind', 15)->default('organization');      // organization | person
            $table->string('display_name', 190);
            $table->string('legal_name', 190)->nullable();
            $table->string('first_name', 60)->nullable();
            $table->string('last_name', 60)->nullable();
            $table->string('kra_pin', 20)->nullable()->index();
            $table->string('registration_no', 50)->nullable();
            $table->string('phone', 25)->nullable();
            $table->string('phone_norm', 20)->nullable()->index();
            $table->string('phone_alt', 25)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('email_norm', 150)->nullable()->index();
            $table->string('website', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('country', 80)->default('Kenya');
            $table->string('name_key', 190)->index();                 // normalised name for fuzzy matching
            $table->json('roles')->nullable();                         // ["supplier","customer",…]
            $table->string('status', 15)->default('active')->index();  // active | inactive | merged
            $table->sidRef('merged_into_id')->nullable();
            $table->text('notes')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('party_contacts', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('party_id');
            $table->string('name', 120);
            $table->string('title', 80)->nullable();                   // role: Sales, Accounts, Driver…
            $table->string('phone', 25)->nullable();
            $table->string('phone_norm', 20)->nullable()->index();
            $table->string('email', 150)->nullable();
            $table->string('email_norm', 150)->nullable()->index();
            $table->boolean('is_primary')->default(false);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->foreign('party_id')->references('id')->on('parties')->cascadeOnDelete();
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->sidRef('party_id')->nullable()->after('id');
            $table->string('status', 15)->default('draft')->index()->after('type');   // draft | pending | approved | suspended | blocked
            $table->string('category', 30)->nullable()->after('status');             // parts | consumables | services | logistics | other
            $table->boolean('vat_registered')->default(true)->after('kra_pin');
            $table->string('bank_name', 80)->nullable();
            $table->string('bank_branch', 80)->nullable();
            $table->string('bank_account_name', 120)->nullable();
            $table->text('bank_account_no')->nullable();                             // encrypted at rest (model cast)
            $table->string('mpesa_paybill', 20)->nullable();
            $table->decimal('credit_limit', 18, 2)->nullable();                       // what they extend to us
            $table->unsignedTinyInteger('rating')->nullable();                        // latest review average ×20 (0–100)
            $table->sidRef('created_by')->nullable();
            $table->sidRef('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();

            $table->foreign('party_id')->references('id')->on('parties')->restrictOnDelete();
        });

        Schema::create('supplier_documents', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('supplier_id');
            $table->string('type', 30);                                // kra_pin_certificate | tax_compliance | …
            $table->string('number', 80)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable()->index();
            $table->sidRef('evidence_file_id')->nullable();
            $table->string('status', 15)->default('submitted');       // submitted | verified | rejected | expired | replaced
            $table->sidRef('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->sidRef('created_by')->nullable();
            $table->timestamps();

            $table->index(['supplier_id', 'type']);
            $table->foreign('supplier_id')->references('id')->on('suppliers')->cascadeOnDelete();
            $table->foreign('evidence_file_id')->references('id')->on('evidence_files')->restrictOnDelete();
        });

        Schema::create('supplier_reviews', function (Blueprint $table) {
            $table->sid();
            $table->sidRef('supplier_id');
            $table->date('period_end');
            $table->unsignedTinyInteger('quality');                     // 1–5
            $table->unsignedTinyInteger('delivery');
            $table->unsignedTinyInteger('price');
            $table->unsignedTinyInteger('service');
            $table->string('comments', 1000)->nullable();
            $table->sidRef('reviewed_by')->nullable();
            $table->timestamps();

            $table->foreign('supplier_id')->references('id')->on('suppliers')->cascadeOnDelete();
        });

        // Existing suppliers were already in use: create their party records and mark them approved.
        foreach (DB::table('suppliers')->get() as $s) {
            $id = Party::generateStringId();
            DB::table('parties')->insert([
                'id' => $id, 'kind' => 'organization', 'display_name' => $s->name, 'legal_name' => $s->name, 'kra_pin' => $s->kra_pin,
                'phone' => $s->phone, 'phone_norm' => PartyMatcher::phone($s->phone), 'email' => $s->email, 'email_norm' => PartyMatcher::email($s->email),
                'address' => $s->address, 'country' => 'Kenya', 'name_key' => PartyMatcher::nameKey($s->name), 'roles' => json_encode(['supplier']),
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($s->contact_person) {
                DB::table('party_contacts')->insert([
                    'id' => \App\Models\PartyContact::generateStringId(), 'party_id' => $id, 'name' => $s->contact_person,
                    'phone' => $s->phone, 'phone_norm' => PartyMatcher::phone($s->phone), 'email' => $s->email, 'email_norm' => PartyMatcher::email($s->email),
                    'is_primary' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            DB::table('suppliers')->where('id', $s->id)->update(['party_id' => $id, 'status' => 'approved', 'approved_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_reviews');
        Schema::dropIfExists('supplier_documents');
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropForeign(['party_id']);
            $table->dropColumn(['party_id', 'status', 'category', 'vat_registered', 'bank_name', 'bank_branch', 'bank_account_name', 'bank_account_no',
                                'mpesa_paybill', 'credit_limit', 'rating', 'created_by', 'approved_by', 'approved_at']);
        });
        Schema::dropIfExists('party_contacts');
        Schema::dropIfExists('parties');
        Schema::dropIfExists('evidence_files');
    }
};
