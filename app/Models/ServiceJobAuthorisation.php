<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceJobAuthorisation extends Model
{
    use HasStringId;

    public const METHODS = ['in_person' => 'In person (signed)', 'phone' => 'Phone call', 'email' => 'Email', 'whatsapp' => 'WhatsApp / SMS', 'fleet_po' => 'Fleet PO / LPO', 'portal' => 'Customer portal'];

    protected $guarded = ['id'];

    protected function casts(): array { return ['amount' => 'decimal:2']; }

    public function evidence(): BelongsTo { return $this->belongsTo(EvidenceFile::class, 'evidence_file_id'); }
    public function recorder(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }
}
