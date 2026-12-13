<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerNote extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['next_action_at' => 'datetime'];
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function author(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function task(): BelongsTo { return $this->belongsTo(Task::class); }
}
