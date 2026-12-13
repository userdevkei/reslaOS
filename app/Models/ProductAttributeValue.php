<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One spec on one product: either a library attribute (attribute_id) or a free-form feature (label). */
class ProductAttributeValue extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected array $auditExclude = ['value_number', 'value_bool', 'value_date', 'value_json', 'sort_order'];

    protected function casts(): array
    {
        return [
            'value_number' => 'float',
            'value_bool'   => 'boolean',
            'value_date'   => 'date',
            'value_json'   => 'array',
        ];
    }

    public function product(): BelongsTo   { return $this->belongsTo(Product::class); }
    public function attribute(): BelongsTo { return $this->belongsTo(ProductAttribute::class, 'attribute_id'); }

    public function name(): string
    {
        return $this->attribute_id ? ($this->attribute?->name ?? '') : (string) $this->label;
    }

    public function unitLabel(): ?string
    {
        return $this->attribute_id ? $this->attribute?->unit : $this->unit;
    }

    /** Human-readable value with unit. */
    public function display(): string
    {
        $type = $this->attribute?->data_type ?? 'text';

        $value = match ($type) {
            'boolean'     => $this->value_bool === null ? '' : ($this->value_bool ? 'Yes' : 'No'),
            'multiselect' => implode(', ', (array) $this->value_json),
            'date'        => $this->value_date?->format('d M Y') ?? '',
            default       => (string) $this->value_text,
        };

        return $value === '' ? '' : trim($value . ' ' . ($this->unitLabel() ?? ''));
    }

    /** Shows this record in the product's History tab. */
    public function getAuditMeta(): array
    {
        return ['product_id' => $this->product_id];
    }

    public function getAuditLabel(): string
    {
        return $this->name() . ': ' . $this->display();
    }
}
