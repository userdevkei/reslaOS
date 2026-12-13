<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Partner extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['capabilities' => 'array', 'agreement_start' => 'date', 'agreement_end' => 'date'];
    }

    public const STATUSES = ['prospect' => ['Prospect', ''], 'active' => ['Active', 'success'], 'suspended' => ['Suspended', 'warning'], 'terminated' => ['Terminated', 'danger']];

    public function party(): BelongsTo { return $this->belongsTo(Party::class); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function offers(): HasMany { return $this->hasMany(PartnerOffer::class); }

    public function hasCapability(string $capability): bool { return in_array($capability, $this->capabilities ?? [], true); }

    public function statusBadge(): string
    {
        [$l, $t] = self::STATUSES[$this->status] ?? [$this->status, ''];

        return '<span class="badge' . ($t ? ' badge-' . $t : '') . '">' . e($l) . '</span>';
    }

    public function getAuditLabel(): string { return "Partner {$this->code} " . ($this->party?->display_name ?? ''); }
}
