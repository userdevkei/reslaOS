<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceJobTimeLog extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['started_at' => 'datetime', 'ended_at' => 'datetime']; }

    public function job(): BelongsTo { return $this->belongsTo(ServiceJob::class, 'service_job_id'); }
    public function technician(): BelongsTo { return $this->belongsTo(User::class, 'technician_id'); }
    public function line(): BelongsTo { return $this->belongsTo(ServiceJobLine::class, 'service_job_line_id'); }

    public function liveMinutes(): int { return $this->ended_at ? (int) $this->minutes : (int) $this->started_at->diffInMinutes(now()); }
}
