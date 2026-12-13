<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;

/** Items registered with KRA (saveItem) per device; a sale line must reference a registered itemCd. */
class EtimsItem extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['registered_at' => 'datetime']; }

    public function device(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(EtimsDevice::class, 'etims_device_id'); }
}
