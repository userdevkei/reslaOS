<?php

namespace App\Models;

use App\Models\Concerns\BranchScoped;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Quote request raised by a customer in the portal (E1.5 / FR-06). */
class PortalRequest extends Model
{
    use BranchScoped, HasStringId, \App\Models\Concerns\GuardsStatus;   // BR14   // staff see their branches' requests (BR22); the portal suspends branch scope and filters by customer

    public const STATUSES = [
        'submitted' => ['Submitted', 'info'],
        'in_review' => ['Being prepared', 'warning'],
        'quoted'    => ['Quoted', 'success'],
        'closed'    => ['Closed', ''],
        'cancelled' => ['Cancelled', ''],
    ];

    protected $guarded = ['id'];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function vehicle(): BelongsTo { return $this->belongsTo(CustomerVehicle::class, 'customer_vehicle_id'); }
    public function quotation(): BelongsTo { return $this->belongsTo(Quotation::class)->withoutGlobalScopes(); }
    public function handler(): BelongsTo { return $this->belongsTo(User::class, 'handled_by'); }
    public function lines(): HasMany { return $this->hasMany(PortalRequestLine::class)->orderBy('line_no'); }

    public function isOpen(): bool { return in_array($this->status, ['submitted', 'in_review'], true); }

    public function statusBadge(): string
    {
        [$label, $tone] = self::STATUSES[$this->status] ?? [$this->status, ''];

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }

    public function vehicleLabel(): ?string
    {
        return $this->vehicle?->label() ?? $this->vehicle_text;
    }
}
