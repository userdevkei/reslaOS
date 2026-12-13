<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceRecord extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'hours' => 'decimal:2', 'overtime_normal' => 'decimal:2', 'overtime_rest' => 'decimal:2', 'excused' => 'boolean'];
    }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function getAuditLabel(): string { return "Attendance {$this->employee_id} {$this->date?->toDateString()}"; }
}
