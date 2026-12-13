<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use App\Services\Catalogue\PartNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductNumber extends Model
{
    use Auditable, HasStringId;

    public const TYPES = [
        'oem_alt'     => 'OEM alternate',
        'supplier'    => 'Supplier number',
        'aftermarket' => 'Aftermarket cross-reference',
        'barcode'     => 'Barcode / EAN',
        'old'         => 'Old / legacy number',
    ];

    protected $guarded = ['id'];

    protected array $auditExclude = ['number_norm'];

    protected static function booted(): void
    {
        static::saving(function (ProductNumber $n) {
            $n->number      = trim($n->number);
            $n->number_norm = PartNumber::normalise($n->number) ?? '';
        });
    }

    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function brand(): BelongsTo   { return $this->belongsTo(Brand::class); }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** Shows this record in the product's History tab. */
    public function getAuditMeta(): array
    {
        return ['product_id' => $this->product_id];
    }

    public function getAuditLabel(): string
    {
        return $this->typeLabel() . ' ' . $this->number;
    }
}
