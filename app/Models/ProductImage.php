<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductImage extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected array $auditExclude = ['sort_order', 'width', 'height', 'mime', 'size'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'sort_order' => 'integer', 'size' => 'integer'];
    }

    public function product(): BelongsTo { return $this->belongsTo(Product::class); }

    public function url(): string
    {
        return file_url($this->path);
    }

    /** Shows this record in the product's History tab. */
    public function getAuditMeta(): array
    {
        return ['product_id' => $this->product_id];
    }

    public function getAuditLabel(): string
    {
        return 'Image ' . ($this->original_name ?: basename($this->path));
    }
}
