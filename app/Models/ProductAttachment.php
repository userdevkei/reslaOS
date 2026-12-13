<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductAttachment extends Model
{
    use Auditable, HasStringId;

    public const TYPES = [
        'datasheet'   => 'Datasheet / specification',
        'certificate' => 'Certificate / conformity',
        'catalogue'   => 'Catalogue extract',
        'evidence'    => 'Fitment / supersession evidence',
        'other'       => 'Other',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    public function product(): BelongsTo  { return $this->belongsTo(Product::class); }
    public function uploader(): BelongsTo { return $this->belongsTo(User::class, 'uploaded_by'); }

    /** Shows this record in the product's History tab. */
    public function getAuditMeta(): array
    {
        return ['product_id' => $this->product_id];
    }

    public function getAuditLabel(): string
    {
        return $this->title;
    }
}
