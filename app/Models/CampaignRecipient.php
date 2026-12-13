<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignRecipient extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    public function activity(): BelongsTo { return $this->belongsTo(MarketingActivity::class, 'activity_id'); }
    public function party(): BelongsTo { return $this->belongsTo(Party::class); }
}
