<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use Auditable, HasStringId;

    public const MAX_DEPTH = 5;
    public const SEPARATOR = ' › ';

    protected $guarded = ['id'];

    /** path/depth are derived; changes to them are not worth an audit entry. */
    protected array $auditExclude = ['path', 'depth'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'depth' => 'integer', 'sort_order' => 'integer'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function defaultUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'default_unit_id');
    }

    public function defaultTaxClass(): BelongsTo
    {
        return $this->belongsTo(TaxClass::class, 'default_tax_class_id');
    }

    /** Spec attributes assigned directly to this category (products also inherit the ancestors'). */
    public function productAttributes(): BelongsToMany
    {
        return $this->belongsToMany(ProductAttribute::class, 'category_product_attribute', 'category_id', 'attribute_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** IDs from the root down to this category (depth ≤ MAX_DEPTH, so a few cheap lookups). */
    public function ancestorIds(bool $includeSelf = false): array
    {
        $ids  = $includeSelf ? [$this->getKey()] : [];
        $next = $this->parent_id;
        $seen = 0;

        while ($next && $seen++ <= self::MAX_DEPTH) {
            $ids[] = $next;
            $next  = static::query()->whereKey($next)->value('parent_id');
        }

        return array_reverse($ids);
    }

    /** IDs of every category below this one (small table: walk it in memory). */
    public function descendantIds(): array
    {
        $byParent = static::query()->get(['id', 'parent_id'])->groupBy('parent_id');
        $out      = [];
        $stack    = [$this->getKey()];

        while ($stack) {
            foreach ($byParent->get(array_pop($stack), collect()) as $child) {
                $out[]   = $child->id;
                $stack[] = $child->id;
            }
        }

        return $out;
    }

    /** Recompute path/depth for this node and everything below it (after rename or move). */
    public function refreshPath(): void
    {
        $parent      = $this->parent_id ? static::find($this->parent_id) : null;
        $this->path  = $parent ? $parent->path . self::SEPARATOR . $this->name : $this->name;
        $this->depth = $parent ? $parent->depth + 1 : 0;
        $this->saveQuietly();

        foreach ($this->children()->get() as $child) {
            $child->refreshPath();
        }
    }

    public function getAuditLabel(): string
    {
        return $this->path ?: $this->name;
    }
}
