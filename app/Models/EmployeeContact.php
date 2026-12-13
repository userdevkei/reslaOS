<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeContact extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];
    protected array $auditRedact = ['phone', 'email'];

    protected function casts(): array { return ['is_emergency' => 'boolean', 'is_beneficiary' => 'boolean', 'benefit_share' => 'decimal:2']; }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function getAuditLabel(): string { return "Contact {$this->name} of employee {$this->employee_id}"; }
}
