<?php

namespace App\Services\Workshop;

use App\Models\Customer;
use App\Models\CustomerVehicle;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Product;
use App\Models\ServiceJob;
use App\Models\ServiceJobAuthorisation;
use App\Models\ServiceJobInspection;
use App\Models\ServiceJobLine;
use App\Models\ServiceJobTimeLog;
use App\Models\StockReservation;
use App\Models\TaxClass;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Access\AccessService;
use App\Services\Finance\InvoiceService;
use App\Services\Finance\PaymentService;
use App\Services\Numbering\DocumentNumber;
use App\Services\Pricing\PricingService;
use App\Services\Stock\StockService;
use App\Services\Workflow\Flow;
use App\Services\Workflow\WorkflowEngine;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M018 job card lifecycle. Booking → check-in (arrival inspection, odometer, fuel, photos, gate IN) → estimate lines →
 * customer authorisation (who, how, evidence) → parts reserved → work (bay, technician, clocking) → variations need
 * their own authorisation → quality check by someone other than the lead technician → invoice of authorised work →
 * release with signed handover and gate pass → vehicle history and next-service date.
 * Labour is billed at estimate hours (flat rate); parts at what was issued from stores.
 */
class WorkshopService
{
    public function __construct(private WorkflowEngine $workflow, private StockService $stock, private PricingService $pricing, private AccessService $access,
        private GateService $gate, private InvoiceService $invoices) {}

    /* ---------------- booking & check-in ---------------- */

    public function book(array $d, User $by): ServiceJob
    {
        return DB::transaction(function () use ($d, $by) {
            $customer = Customer::findOrFail($d['customer_id']);
            $vehicle = ! empty($d['customer_vehicle_id'])
                ? CustomerVehicle::where('customer_id', $customer->id)->findOrFail($d['customer_vehicle_id'])
                : $this->vehicleFor($customer, $d);
            if (ServiceJob::withoutGlobalScope(\App\Support\Scope\BranchScope::class)->where('customer_vehicle_id', $vehicle->id)->whereNotIn('status', ['released', 'cancelled'])->exists()) {
                throw ValidationException::withMessages(['customer_vehicle_id' => "{$vehicle->registration} already has an open job card."]);
            }
            $warehouse = Warehouse::where('is_active', true)->findOrFail($d['warehouse_id']);
            $job = ServiceJob::create([
                'number' => DocumentNumber::next('JOB'), 'branch_id' => $warehouse->branch_id, 'customer_id' => $customer->id, 'customer_vehicle_id' => $vehicle->id,
                'status' => 'booked', 'job_type' => $d['job_type'] ?? 'service', 'priority' => $d['priority'] ?? 'normal', 'booked_for' => $d['booked_for'] ?? now(),
                'promised_at' => $d['promised_at'] ?? null, 'contact_name' => $d['contact_name'] ?? null, 'contact_phone' => $d['contact_phone'] ?? $customer->phone,
                'complaint' => $d['complaint'], 'warehouse_id' => $warehouse->id, 'advisor_id' => $d['advisor_id'] ?? $by->id, 'created_by' => $by->id,
            ]);
            $this->workflow->instance($job, 'service_job');
            audit('workshop.booked', "Job {$job->number} booked for {$vehicle->registration}", $job);

            return $job;
        });
    }

    private function vehicleFor(Customer $customer, array $d): CustomerVehicle
    {
        $norm = CustomerVehicle::normaliseReg($d['registration'] ?? null);
        if (! $norm) {
            throw ValidationException::withMessages(['registration' => 'Choose the vehicle or enter its registration.']);
        }
        $other = CustomerVehicle::where('registration_norm', $norm)->where('customer_id', '!=', $customer->id)->where('is_active', true)->with('customer')->first();
        if ($other) {
            throw ValidationException::withMessages(['registration' => "{$other->registration} is registered to {$other->customer->name}. Transfer it on the customer record first."]);
        }

        return CustomerVehicle::firstOrCreate(['customer_id' => $customer->id, 'registration_norm' => $norm], [
            'registration' => strtoupper(trim($d['registration'])), 'vin' => $d['vin'] ?? null, 'vehicle_model_id' => $d['vehicle_model_id'] ?? null, 'year' => $d['year'] ?? null, 'is_active' => true]);
    }

    /** @param UploadedFile[] $photos */
    public function checkIn(ServiceJob $job, array $d, array $photos, ?string $signature, User $by): void
    {
        DB::transaction(function () use ($job, $d, $photos, $signature, $by) {
            $job->loadMissing('vehicle', 'customer');
            $results = $this->checklist('arrival', $d['check'] ?? [], $d['check_note'] ?? []);
            ServiceJobInspection::create(['service_job_id' => $job->id, 'stage' => 'arrival', 'results' => $results, 'passed' => null, 'odometer' => $d['odometer'],
                'notes' => $d['condition_notes'] ?? null, 'inspected_by' => $by->id]);
            if ($job->vehicle->odometer_km && (int) $d['odometer'] < (int) $job->vehicle->odometer_km) {
                audit('workshop.odometer_lower', "Odometer {$d['odometer']} km is below the last recorded {$job->vehicle->odometer_km} km", $job);
            }
            $job->forceFill(['arrived_at' => now(), 'odometer_in' => $d['odometer'], 'fuel_in' => $d['fuel_level'] ?? null,
                'technician_id' => $d['technician_id'] ?? $job->technician_id,
                'contact_name' => $d['driver_name'] ?? $job->contact_name, 'contact_phone' => $d['driver_phone'] ?? $job->contact_phone])->save();
            $job->vehicle->forceFill(['odometer_km' => max((int) $job->vehicle->odometer_km, (int) $d['odometer'])])->save();
            $this->gate->record(['direction' => 'in', 'kind' => 'vehicle', 'purpose' => 'service', 'branch_id' => $job->branch_id, 'subject' => $job,
                'registration' => $job->vehicle->registration, 'vin' => $job->vehicle->vin, 'description' => "Job {$job->number} · {$job->customer->name}",
                'driver_name' => $d['driver_name'] ?? null, 'driver_phone' => $d['driver_phone'] ?? null, 'driver_id_no' => $d['driver_id_no'] ?? null,
                'custody_from' => $d['driver_name'] ?? $job->customer->name, 'custody_to' => $by->name, 'odometer' => $d['odometer'], 'fuel_level' => $d['fuel_level'] ?? null,
                'condition' => collect($results)->contains(fn ($r) => $r['result'] === 'fail') || ! empty($d['condition_notes']) ? 'damage' : 'ok',
                'condition_notes' => $d['condition_notes'] ?? null], $by, $photos, $signature);
            $this->workflow->apply($job, 'service_job', 'check_in', $by, 'Odometer ' . number_format((int) $d['odometer']) . ' km');
            if ($job->technician_id) {
                Flow::task(['type' => 'workshop.troubleshoot', 'title' => "Troubleshoot {$job->vehicle->registration} ({$job->number})", 'body' => mb_substr($job->complaint, 0, 200),
                    'subject' => $job, 'url' => route('workshop.jobs.show', $job), 'assignee_id' => $job->technician_id, 'branch_id' => $job->branch_id, 'priority' => $job->priority === 'urgent' ? 'high' : 'normal', 'due_hours' => 4], $by);
            }
        });
    }

    private function checklist(string $stage, array $check, array $notes): array
    {
        $out = [];
        foreach (config("workshop.checklists.{$stage}", []) as $k => $label) {
            $r = in_array($check[$k] ?? null, ['ok', 'attention', 'fail', 'na'], true) ? $check[$k] : 'na';
            $out[] = ['key' => $k, 'label' => $label, 'result' => $r, 'note' => isset($notes[$k]) ? mb_substr((string) $notes[$k], 0, 200) : null];
        }

        return $out;
    }

    /* ---------------- estimate & variations ---------------- */

    public function addLine(ServiceJob $job, array $d, User $by): ServiceJobLine
    {
        $variation = in_array($job->status, ['authorised', 'in_progress', 'on_hold'], true);
        if (! $variation && ! in_array($job->status, ['booked', ...ServiceJob::ESTIMATING], true)) {
            throw ValidationException::withMessages(['line' => 'Lines are added while troubleshooting / preparing the estimate, or as variations during work. Revise the estimate first.']);
        }
        $type = $d['type'];
        $qty = round((float) $d['quantity'], 4);
        $product = null;
        if ($type === 'part') {
            $product = Product::with('taxClass', 'baseUnit')->findOrFail($d['product_id']);
            if (! $product->isSellable()) {
                throw ValidationException::withMessages(['product_id' => "{$product->sku} cannot be sold ({$product->statusLabel()})."]);
            }
            $p = $this->pricing->resolve($product, $job->customer, $job->branch_id, $qty);
            $unit = isset($d['unit_price']) && $d['unit_price'] !== '' ? (float) $d['unit_price'] : (float) ($p['reference_price'] ?? 0);
            $taxClass = $product->taxClass;
            $rate = (float) ($taxClass?->rate ?? 0);
            $source = isset($d['unit_price']) && $d['unit_price'] !== '' && abs($unit - (float) $p['reference_price']) > 0.004 ? 'manual' : $p['source'];
            if ($unit <= 0) {
                throw ValidationException::withMessages(['unit_price' => "No price for {$product->sku}. Enter one."]);
            }
            if ($p['floor'] !== null && $unit * (1 - (float) ($d['discount_percent'] ?? 0) / 100) < (float) $p['floor'] - 0.004
                && ! $by->is_platform_admin && ! $this->access->allows($by, 'pricing.below_floor')) {
                throw ValidationException::withMessages(['unit_price' => "{$product->sku} would sell below its floor price."]);
            }
            $desc = trim($product->sku . ' — ' . $product->name . (! empty($d['description']) ? ' (' . $d['description'] . ')' : ''));
        } else {
            $unit = $type === 'labour' && (! isset($d['unit_price']) || $d['unit_price'] === '') ? (float) config('workshop.labour.rate') : (float) ($d['unit_price'] ?? 0);
            $rate = (float) ($type === 'labour' ? config('workshop.labour.tax_rate', 16) : ($type === 'sublet' ? config('workshop.labour.sublet_tax_rate', 16) : config('workshop.labour.tax_rate', 16)));
            $taxClass = TaxClass::where('is_active', true)->where('rate', $rate)->orderByDesc('is_default')->first();
            $source = $type === 'labour' ? 'labour_rate' : 'manual';
            $desc = trim((string) ($d['description'] ?? ''));
            if ($desc === '') {
                throw ValidationException::withMessages(['description' => 'Describe the work.']);
            }
        }
        if ($qty <= 0) {
            throw ValidationException::withMessages(['quantity' => $type === 'labour' ? 'Enter the hours.' : 'Enter a quantity.']);
        }
        $disc = max(0, min(100, (float) ($d['discount_percent'] ?? 0)));
        $net = round($unit * (1 - $disc / 100), 4);

        return DB::transaction(function () use ($job, $type, $product, $desc, $qty, $unit, $disc, $net, $taxClass, $rate, $source, $variation, $d, $by) {
            $line = ServiceJobLine::create(['service_job_id' => $job->id, 'line_no' => (int) $job->lines()->max('line_no') + 1, 'type' => $type, 'product_id' => $product?->id,
                'description' => mb_substr($desc, 0, 255), 'quantity' => $qty, 'unit' => $type === 'labour' ? 'HR' : ($product?->baseUnit?->code ?? 'EA'), 'unit_price' => $unit,
                'discount_percent' => $disc, 'net_price' => $net, 'tax_class_id' => $taxClass?->id, 'tax_rate' => $rate, 'line_total' => round($net * $qty, 2),
                'status' => 'proposed', 'is_variation' => $variation, 'technician_id' => $d['technician_id'] ?? null, 'price_source' => $source, 'created_by' => $by->id]);
            $this->totals($job);
            if ($variation) {
                Flow::task(['type' => 'workshop.variation', 'title' => "Variation on {$job->number}: get customer approval", 'body' => $desc . ' · KES ' . number_format($line->totalWithTax(), 2),
                    'subject' => $job, 'url' => route('workshop.jobs.show', $job), 'assignee_id' => $job->advisor_id, 'branch_id' => $job->branch_id, 'priority' => 'high', 'due_hours' => 2], $by);
            }

            return $line;
        });
    }

    public function updateLine(ServiceJobLine $line, array $d, User $by): void
    {
        $job = $line->job;
        if ($line->status === 'proposed') {
            $qty = round((float) $d['quantity'], 4);
            if ($qty <= 0) {
                throw ValidationException::withMessages(['quantity' => 'Enter a quantity.']);
            }
            $disc = max(0, min(100, (float) ($d['discount_percent'] ?? $line->discount_percent)));
            $unit = isset($d['unit_price']) && $d['unit_price'] !== '' ? (float) $d['unit_price'] : (float) $line->unit_price;
            $net = round($unit * (1 - $disc / 100), 4);
            $line->forceFill(['quantity' => $qty, 'unit_price' => $unit, 'discount_percent' => $disc, 'net_price' => $net, 'line_total' => round($net * $qty, 2),
                'technician_id' => $d['technician_id'] ?? $line->technician_id, 'price_source' => abs($unit - (float) $line->unit_price) > 0.004 ? 'manual' : $line->price_source])->save();
        } elseif ($line->status === 'authorised' && $line->isPart()) {
            // Fewer parts than authorised: allowed down to what stores issued; the rest of the hold is released.
            $qty = round((float) $d['quantity'], 4);
            if ($qty > (float) $line->quantity + 0.00005 || $qty < (float) $line->quantity_issued - 0.00005) {
                throw ValidationException::withMessages(['quantity' => 'An authorised part can only be reduced, and not below the ' . (float) $line->quantity_issued . ' already issued. More needs a variation.']);
            }
            $line->forceFill(['quantity' => $qty, 'line_total' => round((float) $line->net_price * $qty, 2)])->save();
            $this->trimReservations($line, $by);
        } elseif ($line->status === 'authorised') {
            $line->forceFill(['technician_id' => $d['technician_id'] ?? $line->technician_id])->save();   // labour: reassign only
        } else {
            throw ValidationException::withMessages(['line' => 'Declined lines cannot be changed.']);
        }
        $this->totals($job);
    }

    public function removeLine(ServiceJobLine $line, User $by): void
    {
        if ($line->status !== 'proposed') {
            throw ValidationException::withMessages(['line' => 'Only lines the customer has not authorised can be removed.']);
        }
        $job = $line->job;
        $line->delete();
        $this->totals($job);
    }

    public function totals(ServiceJob $job): void
    {
        $lines = $job->lines()->where('status', '!=', 'declined')->get();
        $sum = fn ($t) => round((float) $lines->whereIn('type', (array) $t)->sum('line_total'), 2);
        $tax = round($lines->sum(fn ($l) => (float) $l->line_total * (float) $l->tax_rate / 100), 2);
        $sub = $sum(['labour', 'part', 'sublet', 'fee']);
        $job->forceFill(['labour_total' => $sum('labour'), 'parts_total' => $sum('part'), 'other_total' => $sum(['sublet', 'fee']), 'tax_total' => $tax, 'total' => round($sub + $tax, 2)])->save();
    }

    /**
     * Customer said yes (estimate or variation). Lines not chosen on an estimate are declined and noted as recommendations.
     *
     * @param string[] $lineIds
     */
    public function authorise(ServiceJob $job, array $lineIds, array $d, ?UploadedFile $evidence, ?string $signature, User $by): ServiceJobAuthorisation
    {
        $kind = $job->status === 'awaiting_authorisation' ? 'estimate' : 'variation';
        if ($kind === 'variation' && ! in_array($job->status, ['authorised', 'in_progress', 'on_hold'], true)) {
            throw ValidationException::withMessages(['job' => 'Nothing is waiting for the customer on this job.']);
        }
        $proposed = $job->lines()->where('status', 'proposed')->get()->keyBy('id');
        // Eloquent\Collection::only()/except() match on primary key but re-index 0..n, so carry ids explicitly.
        $chosen = $proposed->filter(fn ($l) => in_array($l->id, $lineIds, true));
        if ($chosen->isEmpty() && $kind === 'variation') {
            throw ValidationException::withMessages(['lines' => 'Choose the lines the customer approved.']);
        }

        return DB::transaction(function () use ($job, $kind, $proposed, $chosen, $d, $evidence, $signature, $by) {
            $auth = ServiceJobAuthorisation::create(['service_job_id' => $job->id, 'kind' => $kind, 'amount' => round($chosen->sum(fn ($l) => $l->totalWithTax()), 2),
                'method' => $d['method'], 'authorised_by_name' => $d['authorised_by_name'], 'reference' => $d['reference'] ?? null, 'note' => $d['note'] ?? null, 'recorded_by' => $by->id]);
            $file = $signature ? $this->gate->storeSignature($signature, 'job_authorisation', $auth, $by) : ($evidence ? app(\App\Services\Files\EvidenceService::class)->store($evidence, 'job_authorisation', $auth, $by) : null);
            $file && $auth->forceFill(['evidence_file_id' => $file->id])->save();
            ServiceJobLine::whereIn('id', $chosen->pluck('id')->all())->update(['status' => 'authorised', 'authorisation_id' => $auth->id]);
            $declined = $kind === 'estimate' ? $proposed->reject(fn ($l) => $chosen->has($l->id)) : collect($d['decline'] ?? [])->map(fn ($id) => $proposed[$id] ?? null)->filter();
            if ($declined->isNotEmpty()) {
                ServiceJobLine::whereIn('id', $declined->pluck('id'))->update(['status' => 'declined']);
                $job->recommendations = trim(($job->recommendations ? $job->recommendations . "\n" : '') . 'Declined ' . today()->format('d M Y') . ': ' . $declined->pluck('description')->implode('; '));
            }
            $job->authorised_total = round((float) $job->lines()->where('status', 'authorised')->get()->sum(fn ($l) => $l->totalWithTax()), 2);
            $job->save();
            $this->totals($job);
            if ($kind === 'estimate') {
                $job->forceFill(['authorised_at' => now()])->save();
                $this->workflow->apply($job, 'service_job', 'authorise', $by, ServiceJobAuthorisation::METHODS[$d['method']] . ' — ' . $d['authorised_by_name']);
            } else {
                Flow::done($job, 'workshop.variation');
            }
            $this->reserveParts($job->refresh(), $by);
            audit('workshop.authorised', "{$job->number}: {$kind} authorised by {$auth->authorised_by_name} (" . ServiceJobAuthorisation::METHODS[$auth->method] . '), KES ' . number_format((float) $auth->amount, 2), $job);

            return $auth;
        });
    }

    /* ---------------- parts ---------------- */

    /** Hold authorised parts in the job's warehouse; tell stores what is short. */
    public function reserveParts(ServiceJob $job, User $by): array
    {
        $warehouse = $job->warehouse()->firstOrFail();
        $short = [];
        foreach ($job->lines()->where('type', 'part')->where('status', 'authorised')->with('product')->get() as $l) {
            $need = round((float) $l->quantity - (float) $l->quantity_issued - $l->reservedQty(), 4);
            if ($need <= 0.00005) {
                continue;
            }
            $take = min($need, $this->stock->availableQty($l->product, $warehouse->id));
            if ($take > 0) {
                $this->stock->reserve($l->product, $warehouse, $take, ['source_type' => 'job', 'source_reference' => $l->id, 'customer_name' => mb_substr($job->customer->name, 0, 190),
                    'expires_at' => null, 'notes' => "{$job->number} line {$l->line_no}"], $by);
            }
            if ($need - $take > 0.00005) {
                $short[] = rtrim(rtrim(number_format($need - $take, 4, '.', ''), '0'), '.') . " × {$l->product->sku}";
            }
        }
        if ($short) {
            Flow::task(['type' => 'workshop.parts_short', 'title' => "Parts short for {$job->number}", 'body' => implode(', ', $short) . " at {$warehouse->code}",
                'subject' => $job, 'url' => route('workshop.jobs.show', $job), 'assignee_permission' => 'workshop.parts', 'branch_id' => $job->branch_id, 'priority' => 'high', 'due_hours' => 4], $by);
        }

        return $short;
    }

    /** Stores hands parts to the technician. @param array<string,float> $qty line id => quantity */
    public function issueParts(ServiceJob $job, array $qty, User $by): int
    {
        if (! in_array($job->status, ['authorised', 'in_progress', 'on_hold', 'quality_check'], true)) {
            throw ValidationException::withMessages(['job' => 'Parts are issued to authorised jobs.']);
        }
        $n = 0;
        DB::transaction(function () use ($job, $qty, $by, &$n) {
            $lines = $job->lines()->where('type', 'part')->where('status', 'authorised')->with('product')->get()->keyBy('id');
            foreach ($qty as $id => $q) {
                $q = round((float) $q, 4);
                $l = $lines[$id] ?? null;
                if (! $l || $q <= 0) {
                    continue;
                }
                $left = round((float) $l->quantity - (float) $l->quantity_issued, 4);
                if ($q > $left + 0.00005) {
                    throw ValidationException::withMessages(["issue.{$id}" => "Line {$l->line_no}: only {$left} still to issue."]);
                }
                if ($l->reservedQty() + 0.00005 < $q) {
                    $this->reserveParts($job, $by);
                }
                $todo = $q;
                foreach (StockReservation::where('source_type', 'job')->where('source_reference', $l->id)->where('status', 'active')->orderBy('created_at')->get() as $r) {
                    $take = min($todo, $r->open());
                    if ($take > 0) {
                        $this->stock->issue($r, $take, $job->number, $by, 'workshop');
                        $todo = round($todo - $take, 4);
                    }
                    if ($todo <= 0.00005) {
                        break;
                    }
                }
                if ($todo > 0.00005) {
                    throw ValidationException::withMessages(["issue.{$id}" => "Line {$l->line_no}: {$l->product->sku} is not in stock to issue."]);
                }
                $l->forceFill(['quantity_issued' => round((float) $l->quantity_issued + $q, 4)])->save();
                $n++;
            }
            if ($n) {
                audit('workshop.parts_issued', "{$job->number}: parts issued on {$n} line(s)", $job);
                if ($job->lines()->where('type', 'part')->where('status', 'authorised')->whereColumn('quantity_issued', '<', 'quantity')->doesntExist()) {
                    Flow::done($job, 'workshop.parts_short');
                }
            }
        });

        return $n;
    }

    private function trimReservations(ServiceJobLine $l, User $by): void
    {
        $excess = round($l->reservedQty() - ((float) $l->quantity - (float) $l->quantity_issued), 4);
        foreach (StockReservation::where('source_type', 'job')->where('source_reference', $l->id)->where('status', 'active')->latest()->get() as $r) {
            if ($excess <= 0.00005) {
                break;
            }
            $take = min($excess, $r->open());
            $this->stock->release($r, $take, $by);
            $excess = round($excess - $take, 4);
        }
    }

    private function releaseAll(ServiceJob $job, User $by): void
    {
        $ids = $job->lines()->pluck('id');
        foreach (StockReservation::where('source_type', 'job')->whereIn('source_reference', $ids)->where('status', 'active')->get() as $r) {
            $this->stock->release($r, null, $by);
        }
    }

    /* ---------------- floor: clocking ---------------- */

    public function clockOn(ServiceJob $job, User $tech, ?string $lineId): ServiceJobTimeLog
    {
        if ($job->status !== 'in_progress') {
            throw ValidationException::withMessages(['job' => 'Clock on to jobs that are in progress.']);
        }

        return DB::transaction(function () use ($job, $tech, $lineId) {
            foreach (ServiceJobTimeLog::where('technician_id', $tech->id)->whereNull('ended_at')->lockForUpdate()->get() as $open) {
                $this->close($open);   // one job at a time
            }

            return ServiceJobTimeLog::create(['service_job_id' => $job->id, 'service_job_line_id' => $lineId ?: null, 'technician_id' => $tech->id, 'bay_id' => $job->bay_id, 'started_at' => now()]);
        });
    }

    public function clockOff(ServiceJob $job, User $tech, ?string $notes = null): void
    {
        $open = ServiceJobTimeLog::where('service_job_id', $job->id)->where('technician_id', $tech->id)->whereNull('ended_at')->get();
        if ($open->isEmpty()) {
            throw ValidationException::withMessages(['job' => 'You are not clocked on to this job.']);
        }
        $open->each(fn ($l) => $this->close($l, $notes));
    }

    /** Step 5: technician logs hours and what was done (instead of, or as well as, clocking). */
    public function logWork(ServiceJob $job, array $d, User $tech): ServiceJobTimeLog
    {
        if (! in_array($job->status, ['in_progress', 'on_hold'], true)) {
            throw ValidationException::withMessages(['job' => 'Work is logged while the job is in progress.']);
        }
        $minutes = (int) round((float) $d['hours'] * 60);
        if ($minutes < 1 || $minutes > 24 * 60) {
            throw ValidationException::withMessages(['hours' => 'Enter between 0.1 and 24 hours.']);
        }
        $line = ! empty($d['line_id']) ? $job->lines()->whereKey($d['line_id'])->first() : null;
        $log = ServiceJobTimeLog::create(['service_job_id' => $job->id, 'service_job_line_id' => $line?->id, 'technician_id' => $tech->id, 'bay_id' => $job->bay_id,
            'started_at' => now()->subMinutes($minutes), 'ended_at' => now(), 'minutes' => $minutes, 'notes' => mb_substr($d['notes'], 0, 255)]);
        audit('workshop.work_logged', "{$job->number}: {$tech->name} logged " . round($minutes / 60, 2) . " h — {$log->notes}", $job);

        return $log;
    }

    private function close(ServiceJobTimeLog $l, ?string $notes = null): void
    {
        $l->forceFill(['ended_at' => now(), 'minutes' => max(1, (int) $l->started_at->diffInMinutes(now())), 'notes' => $notes ? mb_substr($notes, 0, 255) : $l->notes])->save();
    }

    public function assign(ServiceJob $job, array $d, User $by): void
    {
        if (! empty($d['bay_id'])) {
            $busy = ServiceJob::where('bay_id', $d['bay_id'])->whereIn('status', ServiceJob::ON_FLOOR)->where('id', '!=', $job->id)->first();
            if ($busy) {
                throw ValidationException::withMessages(['bay_id' => "That bay is occupied by {$busy->number}."]);
            }
        }
        $job->forceFill(array_intersect_key($d, array_flip(['bay_id', 'technician_id', 'promised_at', 'advisor_id', 'priority'])))->save();
        if ($job->wasChanged('technician_id') && $job->technician_id) {
            Flow::notify($job->technician_id, "Job {$job->number} assigned to you", $job->vehicle?->registration . ' · ' . mb_substr($job->complaint, 0, 120), route('workshop.jobs.show', $job), 'info', false);
        }
        audit('workshop.assigned', "{$job->number}: bay / technician / promise updated", $job);
    }

    /* ---------------- quality check, invoice, release ---------------- */

    public function inspect(ServiceJob $job, string $stage, array $d, User $by): ServiceJobInspection
    {
        if ($stage === 'qc') {
            if ($job->status !== 'quality_check') {
                throw ValidationException::withMessages(['job' => 'The job is not waiting for a quality check.']);
            }
            if (config('workshop.qc_by_other') && $job->technician_id === $by->id && ! $by->is_platform_admin) {
                throw ValidationException::withMessages(['job' => 'The lead technician cannot pass their own quality check.']);
            }
        }

        return DB::transaction(function () use ($job, $stage, $d, $by) {
            $results = $this->checklist($stage === 'qc' ? 'qc' : 'arrival', $d['check'] ?? [], $d['check_note'] ?? []);
            $passed = $stage === 'qc' ? ! collect($results)->contains(fn ($r) => $r['result'] === 'fail') && ($d['outcome'] ?? 'pass') === 'pass' : null;
            $i = ServiceJobInspection::create(['service_job_id' => $job->id, 'stage' => $stage, 'results' => $stage === 'diagnosis' ? [] : $results, 'passed' => $passed,
                'odometer' => $d['odometer'] ?? null, 'notes' => $d['notes'] ?? null, 'inspected_by' => $by->id]);
            if ($stage === 'diagnosis' && ! empty($d['notes'])) {
                $job->forceFill(['diagnosis' => trim(($job->diagnosis ? $job->diagnosis . "\n" : '') . $d['notes'])])->save();
            }
            if ($stage === 'qc') {
                $job->forceFill(['qc_at' => now(), 'qc_by' => $by->id])->save();
                $this->workflow->apply($job, 'service_job', $passed ? 'qc_pass' : 'qc_fail', $by, $passed ? 'Passed' : ('Failed: ' . ($d['notes'] ?? collect($results)->where('result', 'fail')->pluck('label')->implode(', '))));
                Flow::done($job, 'workshop.qc');
                if ($passed) {
                    if (config('workshop.auto_invoice_on_qc') && ! $job->invoice_id) {
                        $this->invoice($job->refresh(), $by);
                    }
                    Flow::task(['type' => 'workshop.ready', 'title' => "{$job->number} ready — call the customer", 'body' => $job->vehicle?->registration . ($job->invoice ? ' · invoice ' . $job->invoice->number . ' KES ' . number_format((float) $job->invoice->total, 2) : ''),
                        'subject' => $job, 'url' => route('workshop.jobs.show', $job), 'assignee_id' => $job->advisor_id, 'branch_id' => $job->branch_id, 'due_hours' => 2], $by);
                } elseif ($job->technician_id) {
                    Flow::notify($job->technician_id, "QC failed on {$job->number}", $d['notes'] ?? null, route('workshop.jobs.show', $job), 'warning', false);
                }
            }

            return $i;
        });
    }

    /** Invoice authorised work: labour at authorised hours, parts at the quantity issued, sublet and fees as authorised. */
    public function invoice(ServiceJob $job, User $by): ?Invoice
    {
        if ($job->invoice_id) {
            throw ValidationException::withMessages(['job' => 'This job is already invoiced.']);
        }
        $lines = $job->lines()->where('status', 'authorised')->with('product.baseUnit')->get()
            ->map(fn ($l) => [$l, $l->type === 'part' ? (float) $l->quantity_issued : (float) $l->quantity])->filter(fn ($x) => $x[1] > 0.00005);
        if ($lines->isEmpty()) {
            return null;   // nothing chargeable (e.g. goodwill / warranty with no lines)
        }

        return DB::transaction(function () use ($job, $lines, $by) {
            $c = $job->customer()->firstOrFail();
            $terms = $c->payment_mode === 'credit' ? (int) $c->credit_days : (int) config('finance.invoicing.default_terms_days', 0);
            $inv = Invoice::create(['number' => DocumentNumber::next('INV'), 'type' => 'invoice', 'customer_id' => $c->id, 'service_job_id' => $job->id, 'branch_id' => $job->branch_id,
                'invoice_date' => today(), 'due_date' => today()->addDays($terms), 'currency' => 'KES', 'status' => 'draft', 'customer_name' => $c->name, 'customer_pin' => $c->kra_pin,
                'customer_reference' => mb_substr("Job {$job->number} · " . ($job->vehicle?->registration ?? ''), 0, 60), 'created_by' => $by->id]);
            $taxes = TaxClass::whereIn('id', $lines->map(fn ($x) => $x[0]->tax_class_id)->filter())->get()->keyBy('id');
            $no = 0;
            foreach ($lines as [$l, $q]) {
                $net = round((float) $l->net_price * $q, 2);
                InvoiceLine::create(['invoice_id' => $inv->id, 'line_no' => ++$no, 'service_job_line_id' => $l->id, 'product_id' => $l->product_id, 'description' => mb_substr($l->description, 0, 255),
                    'quantity' => $q, 'unit' => $l->unit, 'unit_price' => $l->net_price, 'tax_class_id' => $l->tax_class_id, 'tax_rate' => $l->tax_rate,
                    'etims_tax_code' => $this->invoices->taxCode($taxes[$l->tax_class_id] ?? null, (float) $l->tax_rate), 'line_total' => $net, 'tax_amount' => round($net * (float) $l->tax_rate / 100, 2)]);
            }
            $this->invoices->totals($inv);
            $this->invoices->issue($inv, $by);
            $job->forceFill(['invoice_id' => $inv->id])->save();
            if (config('finance.payments.auto_allocate', true)) {   // deposits taken on account settle it
                foreach (\App\Models\Payment::where('customer_id', $c->id)->where('status', 'posted')->where('unallocated', '>', 0)->where('notes', 'like', "%{$job->number}%")->get() as $p) {
                    app(PaymentService::class)->allocate($p, [$inv->id => min((float) $p->unallocated, (float) $inv->fresh()->balance)], $by);
                }
            }

            return $inv->refresh();
        });
    }

    public function releaseBlocker(ServiceJob $job, User $by): ?string
    {
        if ($job->status !== 'ready') {
            return 'Only jobs that passed quality check can be released.';
        }
        if (! $job->invoice_id && $job->lines()->where('status', 'authorised')->exists() && (float) $job->total > 0) {
            return 'Invoice the job before release.';
        }
        $inv = $job->invoice;
        if ($inv && (float) $inv->balance > 0.004 && config('workshop.release_requires_payment') && $job->customer->payment_mode !== 'credit'
            && ! $by->is_platform_admin && ! $this->access->allows($by, 'workshop.release_unpaid')) {
            return "Invoice {$inv->number} has KES " . number_format((float) $inv->balance, 2) . ' unpaid. Receive payment first, or ask someone allowed to release unpaid vehicles.';
        }

        return null;
    }

    public function release(ServiceJob $job, array $d, ?string $signature, User $by): \App\Models\GatePass
    {
        if ($msg = $this->releaseBlocker($job, $by)) {
            throw ValidationException::withMessages(['job' => $msg]);
        }

        return DB::transaction(function () use ($job, $d, $signature, $by) {
            $job->loadMissing('vehicle', 'customer');
            $km = (int) ($d['odometer_out'] ?? $job->odometer_in);
            if ($km < (int) $job->odometer_in) {
                throw ValidationException::withMessages(['odometer_out' => 'Odometer out cannot be below odometer in (' . number_format((int) $job->odometer_in) . ' km).']);
            }
            $nextDate = ! empty($d['next_service_date']) ? $d['next_service_date'] : today()->addMonths((int) config('workshop.next_service.months', 6))->toDateString();
            $nextKm = ! empty($d['next_service_km']) ? (int) $d['next_service_km'] : $km + (int) config('workshop.next_service.km', 10000);
            $job->forceFill(['odometer_out' => $km, 'released_at' => now(), 'released_by' => $by->id, 'next_service_date' => $nextDate, 'next_service_km' => $nextKm])->save();
            if ($signature) {
                $this->gate->storeSignature($signature, 'job_handover', $job, $by);
            }
            $job->vehicle->forceFill(['odometer_km' => max((int) $job->vehicle->odometer_km, $km), 'last_service_at' => today(), 'last_service_km' => $km,
                'next_service_date' => $nextDate, 'next_service_km' => $nextKm, 'reminded_at' => null])->save();
            ServiceJobTimeLog::where('service_job_id', $job->id)->whereNull('ended_at')->get()->each(fn ($l) => $this->close($l));
            $this->releaseAll($job, $by);
            $this->workflow->apply($job, 'service_job', 'release', $by, 'Handed to ' . ($d['collected_by'] ?? 'customer'));
            Flow::done($job, 'workshop.ready');

            return $this->gate->issuePass($job, 'vehicle', $job->branch_id, $job->vehicle->registration, "Job {$job->number} · {$job->customer->name}", $d['collected_by'] ?? $job->customer->name, $by);
        });
    }

    /**
     * What has to happen next on this job and what (if anything) is stopping it — shown on the job card so a hidden
     * workflow button is never a mystery. @return array{0: string, 1: ?string}
     */
    public function nextStep(ServiceJob $job, User $u): array
    {
        $wf = fn (string $t) => $this->workflow->blocker($job, 'service_job', $t, $u);

        return match ($job->status) {
            'booked'                 => ['Step 1 — check the vehicle in when it arrives (form on the left).', null],
            'troubleshooting'        => ['Step 2 — the technician troubleshoots and records the findings, then “Troubleshooting done — prepare estimate”.', $wf('findings_done')],
            'estimating'             => ['Step 3 — add labour and parts to the estimate, then “Estimate ready — ask customer”.', $wf('send_estimate')],
            'awaiting_authorisation' => ['Step 4 — record the customer’s authorisation (form on the left).', null],
            'authorised'             => ['Step 5 — assign a bay and lead technician, then “Log job — start work”.', $wf('start')],
            'in_progress'            => ['Step 5 — issue parts, do the work and log it (hours and what was done). Then step 6: “Finish job — to quality check”.', $wf('submit_qc')],
            'on_hold'                => ['Click “Resume” when the job can continue.', $wf('resume')],
            'quality_check'          => ['Step 6 — someone other than the lead technician records the quality check (form on the left). Passing invoices the job.', null],
            'ready'                  => ['Step 6 — release to the customer (form on the left). Release issues the gate pass.', $this->releaseBlocker($job, $u)],
            'released'               => [$job->exited_at ? 'Done — the vehicle has left the site.' : 'Print the gate pass; the gate officer records the exit against it.', null],
            'cancelled'              => [$job->arrived_at && ! $job->exited_at ? 'Cancelled — print the exit pass for the vehicle.' : 'Cancelled.', null],
            default                  => ['', null],
        };
    }

    /* ---------------- workflow guards & hooks ---------------- */

    public function findingsBlocker(ServiceJob $job, User $u): ?string
    {
        return trim((string) $job->diagnosis) === '' ? 'Record the troubleshooting findings first.' : null;
    }

    public function onFindingsDone(ServiceJob $job, User $u): void
    {
        Flow::done($job, 'workshop.troubleshoot');
        Flow::task(['type' => 'workshop.estimate', 'title' => "Prepare the estimate for {$job->number}", 'body' => mb_substr((string) $job->diagnosis, 0, 200),
            'subject' => $job, 'url' => route('workshop.jobs.show', $job), 'assignee_id' => $job->advisor_id, 'branch_id' => $job->branch_id, 'priority' => 'high', 'due_hours' => 2], $u);
    }

    public function estimateBlocker(ServiceJob $job, User $u): ?string
    {
        return $job->lines()->where('status', 'proposed')->exists() ? null : 'Add the estimate lines (labour, parts) first.';
    }

    public function startBlocker(ServiceJob $job, User $u): ?string
    {
        $bays = \App\Models\WorkshopBay::where('branch_id', $job->branch_id)->where('is_active', true)->count();

        return match (true) {
            ! $bays => 'No workshop bays are set up for ' . ($job->branch?->name ?? 'this branch') . '. Add one under Workshop → Bays, then assign it.',
            ! $job->bay_id => 'Assign a bay first (Assignment card → Assign).',
            ! $job->technician_id => 'Assign a lead technician first.',
            ServiceJob::where('bay_id', $job->bay_id)->whereIn('status', ServiceJob::ON_FLOOR)->where('id', '!=', $job->id)->exists() => 'The bay is occupied.',
            default => null,
        };
    }

    public function qcBlocker(ServiceJob $job, User $u): ?string
    {
        if ($job->lines()->where('status', 'proposed')->exists()) {
            return 'A variation is waiting for the customer. Record the approval or remove the line.';
        }
        if (ServiceJobTimeLog::where('service_job_id', $job->id)->doesntExist()) {
            return 'Log the work first: hours and what was done (Work log card).';
        }
        $missing = $job->lines()->where('type', 'part')->where('status', 'authorised')->whereColumn('quantity_issued', '<', 'quantity')->count();
        if ($missing) {
            return "{$missing} authorised part line(s) not issued from stores. Issue them, or reduce the quantity to what was used.";
        }
        return null;
    }

    public function cancelBlocker(ServiceJob $job, User $u): ?string
    {
        return $job->lines()->where('quantity_issued', '>', 0)->exists() ? 'Parts were issued to this job. Return them to stores (stock adjustment) and reduce the lines first.' : null;
    }

    public function onEstimateSent(ServiceJob $job, User $u): void
    {
        Flow::done($job, 'workshop.estimate');
        Flow::task(['type' => 'workshop.authorisation', 'title' => "Get customer authorisation for {$job->number}", 'body' => 'Estimate KES ' . number_format((float) $job->total, 2) . ' · ' . $job->contact_phone,
            'subject' => $job, 'url' => route('workshop.jobs.show', $job), 'assignee_id' => $job->advisor_id, 'branch_id' => $job->branch_id, 'priority' => 'high', 'due_hours' => 2], $u);
    }

    public function onStarted(ServiceJob $job, User $u): void
    {
        $job->forceFill(['started_at' => $job->started_at ?? now()])->save();
        Flow::done($job, 'workshop.authorisation');
    }

    public function onHold(ServiceJob $job, User $u): void
    {
        ServiceJobTimeLog::where('service_job_id', $job->id)->whereNull('ended_at')->get()->each(fn ($l) => $this->close($l, 'Job put on hold'));
    }

    public function onQcRequested(ServiceJob $job, User $u): void
    {
        // Work is done: anyone still clocked on is clocked off now rather than blocking the hand-over.
        ServiceJobTimeLog::where('service_job_id', $job->id)->whereNull('ended_at')->get()->each(fn ($l) => $this->close($l, 'Clocked off: sent to quality check'));
        Flow::task(['type' => 'workshop.qc', 'title' => "Quality check {$job->number}", 'body' => $job->vehicle?->registration . ' · bay ' . $job->bay?->code, 'subject' => $job,
            'url' => route('workshop.jobs.show', $job), 'assignee_permission' => 'workshop.qc', 'branch_id' => $job->branch_id, 'priority' => 'high', 'due_hours' => 1], $u);
    }

    public function onCancelled(ServiceJob $job, User $u, ?string $note = null): void
    {
        $this->releaseAll($job, $u);
        Flow::done($job, null, 'cancelled', $u);
        if ($job->arrived_at && ! $job->exited_at) {   // the vehicle still has to leave through the gate
            $this->gate->issuePass($job, 'vehicle', $job->branch_id, $job->vehicle?->registration, "Job {$job->number} cancelled — vehicle returned unrepaired", $job->contact_name ?? $job->customer?->name, $u);
        }
    }

    /** Daily: tasks to service advisors for vehicles due a service. */
    public function reminders(): int
    {
        $days = (int) config('workshop.next_service.remind_days', 7);
        $n = 0;
        CustomerVehicle::where('is_active', true)->whereNotNull('next_service_date')->whereNull('reminded_at')->whereDate('next_service_date', '<=', today()->addDays($days))
            ->whereHas('customer', fn ($q) => $q->where('status', '!=', 'blocked'))->with('customer')->limit(500)->get()
            ->each(function ($v) use (&$n) {
                if (ServiceJob::where('customer_vehicle_id', $v->id)->whereNotIn('status', ['released', 'cancelled'])->exists()) {
                    return;
                }
                $last = ServiceJob::where('customer_vehicle_id', $v->id)->where('status', 'released')->latest('released_at')->first();
                Flow::task(['type' => 'workshop.reminder', 'title' => "Service due: {$v->registration}", 'body' => "{$v->customer->name} · due " . $v->next_service_date->format('d M Y')
                    . ($v->next_service_km ? ' or ' . number_format($v->next_service_km) . ' km' : '') . ' · ' . $v->customer->phone, 'subject' => $v,
                    'url' => route('workshop.jobs.create', ['customer' => $v->customer_id, 'vehicle' => $v->id]), 'assignee_id' => $last?->advisor_id,
                    'assignee_permission' => $last?->advisor_id ? null : 'workshop.manage', 'branch_id' => $last?->branch_id, 'due_hours' => 48]);
                $v->forceFill(['reminded_at' => now()])->save();
                $n++;
            });

        return $n;
    }
}
