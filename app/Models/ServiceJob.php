<?php

namespace App\Models;

use App\Models\Concerns\BranchScoped;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceJob extends Model
{
    use Auditable, HasStringId, BranchScoped;

    public const TYPES = ['service' => 'Service', 'repair' => 'Repair', 'warranty' => 'Warranty', 'inspection' => 'Inspection', 'accident' => 'Accident repair', 'pdi' => 'PDI'];
    /** States in which the vehicle occupies a bay. */
    public const ON_FLOOR = ['in_progress', 'on_hold', 'quality_check'];
    /** States in which the vehicle is on site. */
    /** Steps 2–3: findings and estimate lines are entered here. */
    public const ESTIMATING = ['troubleshooting', 'estimating'];
    public const ON_SITE = ['troubleshooting', 'estimating', 'awaiting_authorisation', 'authorised', 'in_progress', 'on_hold', 'quality_check', 'ready'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['booked_for' => 'datetime', 'promised_at' => 'datetime', 'arrived_at' => 'datetime', 'authorised_at' => 'datetime', 'started_at' => 'datetime',
            'qc_at' => 'datetime', 'released_at' => 'datetime', 'exited_at' => 'datetime', 'next_service_date' => 'date',
            'authorised_total' => 'decimal:2', 'labour_total' => 'decimal:2', 'parts_total' => 'decimal:2', 'other_total' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2'];
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function vehicle(): BelongsTo { return $this->belongsTo(CustomerVehicle::class, 'customer_vehicle_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function bay(): BelongsTo { return $this->belongsTo(WorkshopBay::class, 'bay_id'); }
    public function advisor(): BelongsTo { return $this->belongsTo(User::class, 'advisor_id'); }
    public function technician(): BelongsTo { return $this->belongsTo(User::class, 'technician_id'); }
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
    public function lines(): HasMany { return $this->hasMany(ServiceJobLine::class)->orderBy('line_no'); }
    public function authorisations(): HasMany { return $this->hasMany(ServiceJobAuthorisation::class)->latest(); }
    public function inspections(): HasMany { return $this->hasMany(ServiceJobInspection::class)->latest(); }
    public function timeLogs(): HasMany { return $this->hasMany(ServiceJobTimeLog::class)->latest('started_at'); }
    public function gateMovements(): HasMany { return $this->hasMany(GateMovement::class, 'subject_id')->where('subject_type', $this->getMorphClass())->latest('occurred_at'); }
    public function gatePasses(): HasMany { return $this->hasMany(GatePass::class, 'subject_id')->where('subject_type', $this->getMorphClass())->latest(); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function isOnSite(): bool { return in_array($this->status, self::ON_SITE, true) || ($this->status === 'released' && ! $this->exited_at); }
    public function getAuditLabel(): string { return "Job {$this->number}"; }
}
