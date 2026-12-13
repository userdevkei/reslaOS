<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OutboxEvent extends Model
{
    use HasStringId;

    public $timestamps = false;
    protected $guarded = ['id'];

    public const STATUSES = [
        'pending'    => ['Pending', 'info'],
        'processing' => ['Processing', 'warning'],
        'done'       => ['Delivered', 'success'],
        'failed'     => ['Retrying', 'warning'],
        'dead'       => ['Dead letter', 'danger'],
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array', 'available_at' => 'datetime', 'reserved_until' => 'datetime',
            'processed_at' => 'datetime', 'created_at' => 'datetime', 'attempts' => 'integer',
        ];
    }

    public function deliveries(): HasMany { return $this->hasMany(OutboxDelivery::class, 'event_id'); }

    public function statusBadge(): string
    {
        [$label, $tone] = self::STATUSES[$this->status] ?? [$this->status, ''];

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }
}
