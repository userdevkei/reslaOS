<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductFitment extends Model
{
    use Auditable, HasStringId;

    /** FR-07: where the fit came from. 'strong' sources make a verified line "Confirmed". */
    public const SOURCES = [
        'oem_epc'      => ['Isuzu EPC / parts catalogue', true],
        'oem_bulletin' => ['Isuzu technical bulletin', true],
        'workshop_fit' => ['Fitted & confirmed in our workshop', true],
        'supplier_spec'=> ['Supplier / manufacturer spec sheet', false],
        'cross_ref'    => ['Cross-reference / interchange list', false],
        'customer'     => ['Customer / mechanic report', false],
        'other'        => ['Other', false],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_verified' => 'boolean', 'verified_at' => 'datetime', 'year_from' => 'integer', 'year_to' => 'integer'];
    }

    public function product(): BelongsTo      { return $this->belongsTo(Product::class); }
    public function vehicleModel(): BelongsTo { return $this->belongsTo(VehicleModel::class); }
    public function verifier(): BelongsTo     { return $this->belongsTo(User::class, 'verified_by'); }
    public function creator(): BelongsTo      { return $this->belongsTo(User::class, 'created_by'); }
    public function evidenceFile(): BelongsTo { return $this->belongsTo(EvidenceFile::class, 'evidence_file_id'); }

    /** FR-07 confidence shown wherever fitment is used: Confirmed / Probable / Unverified. */
    public function confidence(): string
    {
        $strong = (bool) (self::SOURCES[$this->evidence_source][1] ?? false);

        return match (true) {
            $this->is_verified && ($strong || $this->evidence_file_id) => 'confirmed',
            $this->is_verified || $strong                             => 'probable',
            default                                                  => 'unverified',
        };
    }

    public function confidenceBadge(): string
    {
        [$l, $t, $h] = match ($this->confidence()) {
            'confirmed' => ['Confirmed', 'success', 'Verified by a second person against strong evidence'],
            'probable'  => ['Probable', 'info', $this->is_verified ? 'Verified, but on secondary evidence' : 'Strong source, not yet verified by a second person'],
            default     => ['Unverified', 'warning', 'Not verified — confirm with the customer\'s VIN / old part before selling'],
        };

        return '<span class="badge badge-' . $t . '" title="' . e($h) . '">' . $l . '</span>';
    }

    public function years(): string
    {
        return match (true) {
            $this->year_from && $this->year_to => $this->year_from === $this->year_to ? (string) $this->year_from : $this->year_from . '–' . $this->year_to,
            (bool) $this->year_from            => $this->year_from . ' on',
            (bool) $this->year_to              => 'up to ' . $this->year_to,
            default                            => 'All years',
        };
    }

    /** Shows this record in the product's History tab. */
    public function getAuditMeta(): array
    {
        return ['product_id' => $this->product_id];
    }

    public function getAuditLabel(): string
    {
        return trim(($this->vehicleModel?->getAuditLabel() ?? '') . ' ' . $this->years() . ' ' . ($this->engine_code ?? ''));
    }
}
