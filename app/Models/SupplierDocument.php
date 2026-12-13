<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierDocument extends Model
{
    use Auditable, HasStringId;

    public const STATUSES = [
        'submitted' => ['Awaiting verification', 'warning'],
        'verified'  => ['Verified', 'success'],
        'rejected'  => ['Rejected', 'danger'],
        'expired'   => ['Expired', 'danger'],
        'replaced'  => ['Replaced', ''],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'expires_on' => 'date', 'verified_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function file(): BelongsTo { return $this->belongsTo(EvidenceFile::class, 'evidence_file_id'); }
    public function verifier(): BelongsTo { return $this->belongsTo(User::class, 'verified_by'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function typeLabel(): string
    {
        return config("suppliers.document_types.{$this->type}.label", ucfirst(str_replace('_', ' ', $this->type)));
    }

    /** Counts towards compliance: submitted/verified and not past expiry. */
    public function isCurrent(): bool
    {
        return in_array($this->status, ['submitted', 'verified'], true) && (! $this->expires_on || $this->expires_on->endOfDay()->isFuture());
    }

    public function expiresSoon(): bool
    {
        return $this->expires_on && $this->isCurrent() && $this->expires_on->lte(now()->addDays((int) config('suppliers.expiry_warning_days', 30)));
    }

    public function statusBadge(): string
    {
        [$label, $tone] = self::STATUSES[$this->status] ?? [$this->status, ''];
        if ($this->expiresSoon()) {
            [$label, $tone] = [$label . ' · expires ' . $this->expires_on->format('d M Y'), 'warning'];
        }

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }

    public function getAuditLabel(): string
    {
        return $this->typeLabel() . ($this->number ? " {$this->number}" : '') . ($this->supplier ? ' — ' . $this->supplier->name : '');
    }

    public function getAuditMeta(): array
    {
        return ['supplier_id' => $this->supplier_id];
    }
}
