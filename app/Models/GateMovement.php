<?php

namespace App\Models;

use App\Models\Concerns\BranchScoped;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class GateMovement extends Model
{
    use Auditable, HasStringId, BranchScoped;

    public const PURPOSES = ['service' => 'Workshop / service', 'delivery' => 'Delivery / dispatch', 'collection' => 'Customer collection', 'supplier' => 'Supplier / goods in',
        'staff' => 'Staff / company vehicle', 'visitor' => 'Visitor', 'test_drive' => 'Test drive', 'other' => 'Other'];
    public const FUEL = ['E' => 'Empty', '1/4' => '¼', '1/2' => '½', '3/4' => '¾', 'F' => 'Full'];

    protected $guarded = ['id'];

    protected function casts(): array { return ['occurred_at' => 'datetime', 'override' => 'boolean']; }

    public function subject(): MorphTo { return $this->morphTo(); }
    public function pass(): BelongsTo { return $this->belongsTo(GatePass::class, 'gate_pass_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function recorder(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }
    public function signature(): BelongsTo { return $this->belongsTo(EvidenceFile::class, 'signature_file_id'); }
    public function photos(): HasMany { return $this->hasMany(EvidenceFile::class, 'owner_id')->where('owner_type', $this->getMorphClass())->whereNull('voided_at')->where('category', 'gate_photo'); }

    public function getAuditLabel(): string { return 'Gate ' . strtoupper($this->direction) . ' ' . ($this->registration ?: $this->description); }
}
