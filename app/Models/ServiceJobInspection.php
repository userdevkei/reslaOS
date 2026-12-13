<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceJobInspection extends Model
{
    use HasStringId;

    public const STAGES = ['arrival' => 'Arrival check', 'diagnosis' => 'Inspection / diagnosis', 'qc' => 'Quality check', 'road_test' => 'Road test'];

    protected $guarded = ['id'];

    protected function casts(): array { return ['results' => 'array', 'passed' => 'boolean']; }

    public function inspector(): BelongsTo { return $this->belongsTo(User::class, 'inspected_by'); }

    public function failures(): array { return array_values(array_filter($this->results ?? [], fn ($r) => in_array($r['result'] ?? '', ['fail', 'attention'], true))); }
}
