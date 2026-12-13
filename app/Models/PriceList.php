<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PriceList extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['prices_include_vat' => 'boolean', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function items(): HasMany { return $this->hasMany(PriceListItem::class); }

    public function getAuditLabel(): string
    {
        return "Price list {$this->code} {$this->name}";
    }
}
