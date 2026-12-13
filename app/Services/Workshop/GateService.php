<?php

namespace App\Services\Workshop;

use App\Models\CustomerVehicle;
use App\Models\GateMovement;
use App\Models\GatePass;
use App\Models\SalesDelivery;
use App\Models\ServiceJob;
use App\Models\User;
use App\Services\Access\AccessService;
use App\Services\Files\EvidenceService;
use App\Services\Numbering\DocumentNumber;
use App\Services\Workflow\Flow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * M017 gate tracking / chain of custody. Every vehicle or consignment crossing the gate is a movement (who handed it
 * to whom, when, condition, odometer, photos, signature). Exits of workshop vehicles and dispatched goods need a gate
 * pass issued by the releasing department; the guard scans its QR. Exit without a pass needs gate.override + reason
 * and alerts security.
 */
class GateService
{
    public function __construct(private EvidenceService $evidence, private AccessService $access) {}

    public function issuePass(?Model $subject, string $kind, string $branchId, ?string $registration, string $description, ?string $issuedTo, User $by): GatePass
    {
        return DB::transaction(function () use ($subject, $kind, $branchId, $registration, $description, $issuedTo, $by) {
            if ($subject) {   // one live pass per subject
                GatePass::where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->where('status', 'issued')
                    ->update(['status' => 'void', 'void_reason' => 'Replaced by a new pass']);
            }
            $pass = GatePass::create(['number' => DocumentNumber::next('GP'), 'branch_id' => $branchId, 'kind' => $kind,
                'subject_type' => $subject?->getMorphClass(), 'subject_id' => $subject?->getKey(), 'registration' => $registration ? strtoupper(trim($registration)) : null,
                'registration_norm' => CustomerVehicle::normaliseReg($registration), 'description' => mb_substr($description, 0, 255), 'issued_to' => $issuedTo ? mb_substr($issuedTo, 0, 120) : null,
                'token' => Str::random(40), 'valid_until' => now()->addHours((int) config('workshop.gate.pass_valid_hours', 24)), 'status' => 'issued', 'issued_by' => $by->id]);
            audit('gate.pass_issued', "Gate pass {$pass->number} issued: {$pass->description}", $subject ?? $pass);

            return $pass;
        });
    }

    public function passForDelivery(SalesDelivery $d, User $by): GatePass
    {
        $d->loadMissing('order.customer', 'lines');

        return $this->issuePass($d, 'goods', $d->order->branch_id, $d->vehicle_reg, "Delivery {$d->number} · {$d->order->customer->name} · " . $d->lines->count() . ' line(s)',
            $d->received_by ?: $d->order->customer->name, $by);
    }

    public function void(GatePass $pass, string $reason, User $by): void
    {
        if ($pass->status !== 'issued') {
            throw ValidationException::withMessages(['pass' => 'Only an unused pass can be voided.']);
        }
        $pass->forceFill(['status' => 'void', 'void_reason' => $reason])->save();
        audit('gate.pass_void', "Gate pass {$pass->number} voided: {$reason}", $pass);
    }

    /**
     * Record a crossing. $d: direction, kind, purpose, registration, vin, description, driver_*, custody_*, odometer, fuel_level,
     * condition, condition_notes, seal_no, gate_pass_id|pass (number or token), override_reason, branch_id, subject (Model).
     *
     * @param UploadedFile[] $photos
     */
    public function record(array $d, User $by, array $photos = [], ?string $signature = null): GateMovement
    {
        return DB::transaction(function () use ($d, $by, $photos, $signature) {
            $reg = isset($d['registration']) && $d['registration'] !== '' ? strtoupper(trim($d['registration'])) : null;
            $norm = CustomerVehicle::normaliseReg($reg);
            $pass = null;
            if (! empty($d['pass'])) {
                $code = trim($d['pass']);
                $pass = GatePass::where('number', strtoupper($code))->orWhere('token', $code)->lockForUpdate()->first()
                    ?? throw ValidationException::withMessages(['pass' => 'No gate pass ' . $code . '.']);
            }
            $subject = $d['subject'] ?? null;
            if ($d['direction'] === 'out') {
                if ($pass) {
                    if (! $pass->isUsable()) {
                        throw ValidationException::withMessages(['pass' => "Pass {$pass->number} is " . ($pass->status === 'issued' ? 'expired' : $pass->status) . '. Ask the issuing desk for a new one.']);
                    }
                    if ($pass->registration_norm && $norm && $pass->registration_norm !== $norm) {
                        throw ValidationException::withMessages(['registration' => "Pass {$pass->number} is for {$pass->registration}, not {$reg}. Do not release."]);
                    }
                    $reg ??= $pass->registration;
                    $norm ??= $pass->registration_norm;
                    $subject ??= $pass->subject;
                } else {
                    $needs = $this->passRequiredFor($norm, $d['branch_id'] ?? null);
                    if ($needs) {
                        if (! $by->is_platform_admin && ! $this->access->allows($by, 'gate.override')) {
                            throw ValidationException::withMessages(['pass' => "{$reg} is on site for {$needs}. It needs a gate pass to leave."]);
                        }
                        if (trim((string) ($d['override_reason'] ?? '')) === '') {
                            throw ValidationException::withMessages(['override_reason' => "{$reg} is on site for {$needs} and has no pass. Give the reason it is leaving without one."]);
                        }
                        $d['override'] = true;
                        $subject ??= $this->openJobFor($norm, $d['branch_id'] ?? null);   // the job's vehicle has physically left
                    }
                }
            }
            $m = GateMovement::create([
                'branch_id' => $d['branch_id'] ?? $pass?->branch_id, 'direction' => $d['direction'], 'kind' => $d['kind'] ?? ($pass?->kind ?? 'vehicle'), 'purpose' => $d['purpose'] ?? null,
                'registration' => $reg, 'registration_norm' => $norm, 'vin' => $d['vin'] ?? null, 'description' => isset($d['description']) ? mb_substr($d['description'], 0, 255) : $pass?->description,
                'subject_type' => $subject?->getMorphClass(), 'subject_id' => $subject?->getKey(), 'gate_pass_id' => $pass?->id,
                'driver_name' => $d['driver_name'] ?? null, 'driver_id_no' => $d['driver_id_no'] ?? null, 'driver_phone' => $d['driver_phone'] ?? null,
                'custody_from' => $d['custody_from'] ?? null, 'custody_to' => $d['custody_to'] ?? null, 'odometer' => $d['odometer'] ?? null, 'fuel_level' => $d['fuel_level'] ?? null,
                'condition' => $d['condition'] ?? 'ok', 'condition_notes' => $d['condition_notes'] ?? null, 'seal_no' => $d['seal_no'] ?? null,
                'override' => (bool) ($d['override'] ?? false), 'override_reason' => ! empty($d['override']) ? mb_substr((string) $d['override_reason'], 0, 255) : null,
                'occurred_at' => now(), 'recorded_by' => $by->id,
            ]);
            foreach ($photos as $p) {
                $p instanceof UploadedFile && $this->evidence->store($p, 'gate_photo', $m, $by);
            }
            if ($signature) {
                $m->forceFill(['signature_file_id' => $this->storeSignature($signature, 'gate_signature', $m, $by)->id])->save();
            }
            if ($pass && $d['direction'] === 'out') {
                $pass->forceFill(['status' => 'used', 'used_at' => now()])->save();
            }
            if ($d['direction'] === 'out' && $subject instanceof ServiceJob && ! $subject->exited_at) {
                $subject->forceFill(['exited_at' => now()])->save();
                Flow::done($subject, 'workshop.release');
            }
            if ($m->override) {
                Flow::task(['type' => 'gate.override', 'title' => "Exit without pass: {$reg}", 'body' => "{$by->name}: {$m->override_reason}", 'subject' => $m,
                    'url' => route('gate.index', ['show' => 'today']), 'assignee_permission' => 'gate.override', 'branch_id' => $m->branch_id, 'priority' => 'high', 'due_hours' => 4], $by);
            }
            audit('gate.' . $m->direction, $m->getAuditLabel() . ($m->override ? ' (override: ' . $m->override_reason . ')' : ''), $subject ?? $m);

            return $m;
        });
    }

    /** What keeps this vehicle on site (a job not yet exited), or null. */
    public function passRequiredFor(?string $norm, ?string $branchId): ?string
    {
        if (! in_array('service_job', config('workshop.gate.require_pass_for', []), true)) {
            return null;
        }
        $job = $this->openJobFor($norm, $branchId);

        return $job ? "job {$job->number} (" . (config('workflows.definitions.service_job.states.' . $job->status . '.label') ?? $job->status) . ')' : null;
    }

    /** The workshop job holding this vehicle on site, if any. */
    public function openJobFor(?string $norm, ?string $branchId): ?ServiceJob
    {
        if (! $norm) {
            return null;
        }

        return ServiceJob::withoutGlobalScope(\App\Support\Scope\BranchScope::class)->whereNull('exited_at')   // a security check sees every branch->whereNotNull('arrived_at')->whereNotIn('status', ['booked'])
            ->whereHas('vehicle', fn ($q) => $q->where('registration_norm', $norm))->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->first();
    }

    /** Vehicles whose last crossing was in. */
    public function onSite(?string $branchId): Collection
    {
        return GateMovement::from('gate_movements as m')->select('m.*')->where('m.kind', 'vehicle')->where('m.direction', 'in')->whereNotNull('m.registration_norm')
            ->when($branchId, fn ($q) => $q->where('m.branch_id', $branchId))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('gate_movements as o')->whereColumn('o.registration_norm', 'm.registration_norm')
                ->where(fn ($w) => $w->whereColumn('o.occurred_at', '>', 'm.occurred_at')->orWhere(fn ($x) => $x->whereColumn('o.occurred_at', 'm.occurred_at')->whereColumn('o.id', '>', 'm.id'))))
            ->orderBy('m.occurred_at')->get();
    }

    /** A drawn signature (data:image/png;base64,…) stored as evidence. */
    public function storeSignature(string $dataUrl, string $category, Model $owner, User $by): \App\Models\EvidenceFile
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m) || strlen($m[1]) > 2_000_000) {
            throw ValidationException::withMessages(['signature' => 'The signature could not be read. Sign again.']);
        }
        $tmp = tempnam(sys_get_temp_dir(), 'sig');
        file_put_contents($tmp, base64_decode($m[1]));
        try {
            return $this->evidence->store(new UploadedFile($tmp, 'signature.png', 'image/png', null, true), $category, $owner, $by);
        } finally {
            @unlink($tmp);
        }
    }
}
