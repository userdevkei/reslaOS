<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A reusable, typed specification (e.g. "Thread size", "Outer diameter (mm)", "Viscosity grade"). */
class ProductAttribute extends Model
{
    use Auditable, HasStringId;

    public const TYPES = [
        'text'        => 'Text',
        'number'      => 'Number',
        'boolean'     => 'Yes / No',
        'select'      => 'Pick one (list)',
        'multiselect' => 'Pick many (list)',
        'date'        => 'Date',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'options'       => 'array',
            'is_required'   => 'boolean',
            'is_filterable' => 'boolean',
            'is_active'     => 'boolean',
            'sort_order'    => 'integer',
        ];
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_product_attribute', 'attribute_id', 'category_id');
    }

    public function values(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class, 'attribute_id');
    }

    /** Attributes expected for a category: assigned to it or to any ancestor. */
    public function scopeForCategory(Builder $query, ?Category $category): Builder
    {
        $ids = $category ? $category->ancestorIds(true) : [];

        return $query->whereHas('categories', fn (Builder $c) => $c->whereIn('categories.id', $ids));
    }

    public function hasOptions(): bool
    {
        return in_array($this->data_type, ['select', 'multiselect'], true);
    }

    public function displayName(): string
    {
        return $this->name . ($this->unit ? ' (' . $this->unit . ')' : '');
    }
}
