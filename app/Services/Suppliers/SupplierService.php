<?php

namespace App\Services\Suppliers;

use App\Models\EvidenceFile;
use App\Models\Party;
use App\Models\Supplier;
use App\Models\SupplierDocument;
use App\Models\SupplierReview;
use App\Models\User;
use App\Services\Files\EvidenceService;
use App\Services\Parties\PartyService;
use App\Services\Workflow\Flow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * M006 suppliers. Identity goes to the shared Party (FND-02) and is mirrored on the supplier; status changes only
 * through the 'supplier_onboarding' workflow (FND-03); documents are evidence files with a fingerprint (FND-05).
 */
class SupplierService
{
    /** Supplier-only columns (the rest of the form goes to the party). */
    public const FIELDS = ['code', 'type', 'category', 'currency', 'payment_terms_days', 'lead_time_days', 'credit_limit', 'vat_registered', 'notes', 'is_active'];
    public const BANK   = ['bank_name', 'bank_branch', 'bank_account_name', 'bank_account_no', 'mpesa_paybill'];

    public function __construct(private PartyService $parties, private EvidenceService $evidence) {}

    /**
     * @param ?string $partyId use an existing party (picked from the duplicate warning) instead of creating one
     */
    public function create(array $partyData, array $supplierData, User $by, ?string $partyId = null, bool $confirmed = false): Supplier
    {
        return DB::transaction(function () use ($partyData, $supplierData, $by, $partyId, $confirmed) {
            if ($partyId) {
                $party = Party::where('status', '!=', 'merged')->findOrFail($partyId);
                if ($existing = $party->suppliers()->first()) {
                    throw ValidationException::withMessages(['party_id' => "{$party->display_name} is already supplier {$existing->code} — open that record instead."]);
                }
                // Keep what the party already has; fill its gaps from this form.
                $this->parties->update($party, array_filter($party->only(PartyService::FIELDS), fn ($v) => filled($v)) + $partyData);
            } else {
                $party = $this->parties->create(['kind' => 'organization'] + $partyData, $by, ['supplier'], $confirmed);
            }
            $this->parties->addRole($party, 'supplier');

            $supplier = Supplier::create($this->supplierColumns($supplierData, $by) + $this->mirror($party) + [
                'party_id' => $party->id, 'status' => 'draft', 'created_by' => $by->id,
            ]);
            Flow::event('supplier.created', $supplier, ['party_id' => $party->id]);

            return $supplier;
        });
    }

    public function update(Supplier $supplier, array $partyData, array $supplierData, User $by): Supplier
    {
        return DB::transaction(function () use ($supplier, $partyData, $supplierData, $by) {
            $party = $supplier->party;
            if ($party && $partyData) {
                $this->parties->update($party, $partyData);
            }
            $supplier->fill($this->supplierColumns($supplierData, $by) + ($party ? $this->mirror($party->refresh()) : []))->save();

            return $supplier;
        });
    }

    /** Copy the party identity onto the supplier row (LPO PDFs, reports, older screens). */
    public function mirror(Party $party): array
    {
        $primary = $party->contacts()->where('is_primary', true)->first();

        return [
            'name' => $party->display_name, 'kra_pin' => $party->kra_pin, 'phone' => $party->phone ?? $primary?->phone,
            'email' => $party->email ?? $primary?->email, 'address' => $party->address, 'contact_person' => $primary?->name,
        ];
    }

    public function syncFromParty(Party $party): void
    {
        $party->suppliers()->get()->each(fn (Supplier $s) => $s->fill($this->mirror($party))->save());
    }

    /* -------------------------- documents -------------------------- */

    public function addDocument(Supplier $supplier, array $data, UploadedFile $upload, User $by): SupplierDocument
    {
        return DB::transaction(function () use ($supplier, $data, $upload, $by) {
            $file = $this->evidence->store($upload, 'supplier_document', $supplier, $by);

            // A new copy of the same type replaces the previous current one (kept for the record).
            $supplier->documents()->where('type', $data['type'])->whereIn('status', ['submitted', 'verified', 'expired'])->get()
                ->each(fn ($d) => $d->forceFill(['status' => 'replaced'])->save());

            $autoVerify = $by->is_platform_admin;   // super admin uploads need no second check
            $doc = SupplierDocument::create([
                'supplier_id' => $supplier->id, 'type' => $data['type'], 'number' => $data['number'] ?? null,
                'issued_on' => $data['issued_on'] ?? null, 'expires_on' => $data['expires_on'] ?? null, 'notes' => $data['notes'] ?? null,
                'evidence_file_id' => $file->id, 'status' => $autoVerify ? 'verified' : 'submitted',
                'verified_by' => $autoVerify ? $by->id : null, 'verified_at' => $autoVerify ? now() : null, 'created_by' => $by->id,
            ]);
            $this->evidence->attach($file, $doc);

            if ($doc->type === 'kra_pin_certificate' && filled($doc->number) && $supplier->party && blank($supplier->party->kra_pin)) {
                $this->parties->update($supplier->party, ['kra_pin' => $doc->number] + $supplier->party->only(PartyService::FIELDS));
                $supplier->forceFill(['kra_pin' => $supplier->party->refresh()->kra_pin])->save();
            }
            if (! $autoVerify && $supplier->status === 'approved') {
                Flow::task(['type' => 'follow_up', 'title' => "Verify {$doc->typeLabel()} — {$supplier->name}", 'subject' => $doc,
                            'url' => route('suppliers.show', [$supplier, 'documents']), 'assignee_permission' => 'suppliers.approve'], $by);
            }
            Flow::event('supplier.document_added', $supplier, ['document_id' => $doc->id, 'type' => $doc->type]);

            return $doc;
        });
    }

    public function verifyDocument(SupplierDocument $doc, User $by, bool $accept, ?string $note = null): void
    {
        if ($doc->status !== 'submitted') {
            throw ValidationException::withMessages(['document' => 'Only documents awaiting verification can be verified or rejected.']);
        }
        if (! $by->is_platform_admin && $doc->created_by === $by->id) {
            throw ValidationException::withMessages(['document' => 'Maker-checker: someone other than the uploader must verify this document.']);
        }
        if (! $accept && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Say why the document is rejected.']);
        }
        if ($accept && $doc->file && app(EvidenceService::class)->verify($doc->file) !== 'ok') {
            throw ValidationException::withMessages(['document' => 'The file failed its integrity check — ask for a fresh copy.']);
        }

        DB::transaction(function () use ($doc, $by, $accept, $note) {
            $doc->forceFill(['status' => $accept ? 'verified' : 'rejected', 'verified_by' => $by->id, 'verified_at' => now(),
                             'notes' => $note ? mb_substr($note, 0, 255) : $doc->notes])->save();
            Flow::done($doc, null, 'done', $by, $accept ? 'Verified' : 'Rejected: ' . $note);
            audit($accept ? 'supplier.document_verified' : 'supplier.document_rejected', ($accept ? 'Verified ' : 'Rejected ') . $doc->getAuditLabel() . ($note ? ": {$note}" : ''),
                $doc->supplier, [], [], ['document_id' => $doc->id]);
            Flow::notify($doc->created_by, $doc->typeLabel() . ' ' . ($accept ? 'verified' : 'rejected') . ' — ' . $doc->supplier->name, $note,
                route('suppliers.show', [$doc->supplier, 'documents']), $accept ? 'success' : 'warning');
        });
    }

    /* -------------------------- compliance / guards -------------------------- */

    /** @return array<string, string> required type => problem (missing / expired / not verified) */
    public function complianceIssues(Supplier $supplier, bool $requireVerified = false): array
    {
        $required = config("suppliers.required.{$supplier->type}", []);
        $docs     = $supplier->documents()->whereIn('status', ['submitted', 'verified'])->get()->groupBy('type');
        $issues   = [];
        foreach ($required as $type) {
            $label   = config("suppliers.document_types.{$type}.label", $type);
            $current = ($docs[$type] ?? collect())->filter(fn (SupplierDocument $d) => $d->isCurrent());
            if ($current->isEmpty()) {
                $issues[$type] = ($docs[$type] ?? collect())->isNotEmpty() ? "{$label} has expired" : "{$label} is missing";
            } elseif ($requireVerified && $current->where('status', 'verified')->isEmpty()) {
                $issues[$type] = "{$label} is not verified yet";
            }
        }

        return $issues;
    }

    /** Workflow guard for "submit": the required documents are uploaded and current. */
    public function submitBlocker(Supplier $supplier, User $user): ?string
    {
        if (! $supplier->party_id) {
            return 'Link the supplier to a party first.';
        }
        $issues = $this->complianceIssues($supplier);

        return $issues ? 'Before submitting: ' . implode('; ', $issues) . '.' : null;
    }

    /** Workflow guard for "approve"/"reinstate": the required documents are verified (super admins verify by approving). */
    public function approveBlocker(Supplier $supplier, User $user): ?string
    {
        if ($user->is_platform_admin) {
            return null;
        }
        $issues = $this->complianceIssues($supplier, true);

        return $issues ? 'Verify the documents first: ' . implode('; ', $issues) . '.' : null;
    }

    /* -------------------------- reviews -------------------------- */

    public function addReview(Supplier $supplier, array $data, User $by): SupplierReview
    {
        return DB::transaction(function () use ($supplier, $data, $by) {
            $review = SupplierReview::create(['supplier_id' => $supplier->id, 'reviewed_by' => $by->id] + $data);
            $avg    = (float) $supplier->reviews()->where('period_end', '>=', now()->subYear())->get()->avg(fn ($r) => $r->average());
            $supplier->forceFill(['rating' => (int) round($avg * 20)])->save();
            Flow::event('supplier.reviewed', $supplier, ['review_id' => $review->id, 'average' => $review->average()]);

            return $review;
        });
    }

    /* ------------------------------------------------------------------ */

    private function supplierColumns(array $data, User $by): array
    {
        $out = array_intersect_key($data, array_flip(self::FIELDS));
        if (Gate::forUser($by)->allows('suppliers.bank')) {
            foreach (self::BANK as $f) {
                if (! array_key_exists($f, $data)) {
                    continue;
                }
                // A blank account number on edit keeps the stored one (it is never sent back to the form).
                if ($f === 'bank_account_no' && blank($data[$f])) {
                    continue;
                }
                $out[$f] = filled($data[$f]) ? trim((string) $data[$f]) : null;
            }
        }
        if (isset($out['code'])) {
            $out['code'] = strtoupper(trim($out['code']));
        }

        return $out;
    }
}
