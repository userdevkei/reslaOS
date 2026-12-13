<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use App\Services\Catalogue\PartNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Product extends Model
{
    use Auditable, HasStringId;

    public const TYPES = [
        'stock'     => 'Stocked item',
        'non_stock' => 'Non-stock (order in)',
        'service'   => 'Service / labour',
    ];

    public const GENUINENESS = [
        'genuine'        => 'Genuine (OEM)',
        'oem_equivalent' => 'OEM-equivalent',
        'aftermarket'    => 'Aftermarket',
    ];

    public const TRACKING = [
        'none'   => 'Quantity only',
        'batch'  => 'Batch / lot',
        'serial' => 'Serial number',
    ];

    /** status => [label, badge tone] */
    public const STATUSES = [
        'draft'        => ['Draft', ''],
        'active'       => ['Active', 'success'],
        'inactive'     => ['Inactive', 'warning'],
        'discontinued' => ['Discontinued', 'danger'],
        'superseded'   => ['Superseded', 'info'],
    ];

    /** Statuses a user may set by hand ("superseded" is set by M038 verification). */
    public const MANUAL_STATUSES = ['draft', 'active', 'inactive', 'discontinued'];

    public const SOURCES = [
        'manual'        => 'Entered manually',
        'oem_catalogue' => 'OEM catalogue / EPC',
        'supplier'      => 'Supplier data',
        'import'        => 'Bulk import',
        'migration'     => 'Legacy migration',
    ];

    protected $guarded = ['id'];

    protected array $auditExclude = ['oem_number_norm', 'updated_by'];

    protected function casts(): array
    {
        return [
            'reorder_level'  => 'decimal:4',
            'reorder_qty'    => 'decimal:4',
            'effective_from' => 'date',
            'effective_to'   => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Product $p) {
            $p->sku             = strtoupper(trim((string) $p->sku));
            $p->oem_number      = filled($p->oem_number) ? trim($p->oem_number) : null;
            $p->oem_number_norm = PartNumber::normalise($p->oem_number);
        });
    }

    /* ---------------- relations ---------------- */

    public function category(): BelongsTo     { return $this->belongsTo(Category::class); }
    public function brand(): BelongsTo        { return $this->belongsTo(Brand::class); }
    public function baseUnit(): BelongsTo     { return $this->belongsTo(Unit::class, 'base_unit_id'); }
    public function taxClass(): BelongsTo     { return $this->belongsTo(TaxClass::class); }
    public function creator(): BelongsTo      { return $this->belongsTo(User::class, 'created_by'); }

    public function numbers(): HasMany        { return $this->hasMany(ProductNumber::class)->orderBy('type')->orderBy('number'); }
    public function specs(): HasMany          { return $this->hasMany(ProductAttributeValue::class)->orderBy('sort_order'); }
    public function fitments(): HasMany       { return $this->hasMany(ProductFitment::class); }
    public function images(): HasMany         { return $this->hasMany(ProductImage::class)->orderByDesc('is_primary')->orderBy('sort_order'); }
    public function attachments(): HasMany    { return $this->hasMany(ProductAttachment::class)->latest(); }

    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->orderByDesc('is_primary')->orderBy('sort_order');
    }

    public function balances(): HasMany      { return $this->hasMany(StockBalance::class); }
    public function cost(): HasOne           { return $this->hasOne(ProductCost::class); }
    public function reservations(): HasMany  { return $this->hasMany(StockReservation::class); }

    /** Links where this product is the old part. */
    public function supersededBy(): HasMany   { return $this->hasMany(ProductSupersession::class, 'old_product_id'); }

    /** Links where this product is the replacement. */
    public function supersedes(): HasMany     { return $this->hasMany(ProductSupersession::class, 'new_product_id'); }

    /* ---------------- scopes & helpers ---------------- */

    /** Products whose SKU, OEM number or any alternate number matches (normalised, prefix match). */
    public function scopeMatchingNumber(Builder $query, string $number): Builder
    {
        $norm = PartNumber::normalise($number);
        if ($norm === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $w) use ($norm) {
            $w->where('oem_number_norm', 'like', $norm . '%')
              ->orWhere('sku', 'like', $norm . '%')
              ->orWhereHas('numbers', fn (Builder $n) => $n->where('number_norm', 'like', $norm . '%'));
        });
    }

    public function isSellable(): bool
    {
        return $this->status === 'active';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? ucfirst($this->status);
    }

    public function statusBadge(): string
    {
        [$label, $tone] = self::STATUSES[$this->status] ?? [ucfirst($this->status), ''];

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }

    public function imageUrl(): ?string
    {
        $image = $this->relationLoaded('primaryImage') ? $this->primaryImage : $this->primaryImage()->first();

        return $image ? file_url($image->path) : null;
    }

    public function getAuditLabel(): string
    {
        return $this->sku . ' — ' . $this->name;
    }
}
