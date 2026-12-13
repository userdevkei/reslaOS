<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeSkill extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['level' => 'integer', 'certified_on' => 'date', 'expires_on' => 'date']; }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function skill(): BelongsTo { return $this->belongsTo(Skill::class); }
    public function file(): BelongsTo { return $this->belongsTo(EvidenceFile::class, 'evidence_file_id'); }
    public function levelLabel(): string { return config("hr.skill_levels.{$this->level}", (string) $this->level); }
}
