<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuotationAcceptance extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    public function quotation(): BelongsTo { return $this->belongsTo(Quotation::class); }
    public function lines(): HasMany { return $this->hasMany(QuotationLine::class, 'acceptance_id'); }
    public function evidence(): BelongsTo { return $this->belongsTo(EvidenceFile::class, 'evidence_file_id'); }
    public function order(): BelongsTo { return $this->belongsTo(SalesOrder::class, 'sales_order_id'); }
    public function recorder(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }

    public function channelLabel(): string
    {
        return config("sales.quotation.acceptance_channels.{$this->channel}", $this->channel);
    }
}
