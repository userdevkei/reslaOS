<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M005 ledger line. Written only by App\Services\Stock\StockLedger; never updated or deleted (DB triggers). */
class StockMove extends Model
{
    use HasStringId;

    public $timestamps   = false;
    public $incrementing = false;
    protected $keyType   = 'string';
    protected $guarded   = [];

    /** move_type => [label, tone] */
    public const TYPES = [
        'opening'          => ['Opening stock', 'info'],
        'receipt'          => ['Goods received', 'success'],
        'issue'            => ['Issued', 'warning'],
        'sale'             => ['Sold', 'warning'],
        'workshop'         => ['Issued to workshop job', 'warning'],
        'adjustment_in'    => ['Adjustment +', 'success'],
        'adjustment_out'   => ['Adjustment −', 'danger'],
        'state_change'     => ['Status change', ''],
        'transfer_out'     => ['Transfer out', 'warning'],
        'transfer_transit' => ['In transit', 'info'],
        'transfer_in'      => ['Transfer in', 'success'],
        'count_gain'       => ['Count gain', 'success'],
        'count_loss'       => ['Count loss', 'danger'],
        'reserve'          => ['Reserved', ''],
        'release'          => ['Released', ''],
        'return_in'        => ['Customer return', 'success'],
        'return_out'       => ['Return to supplier', 'warning'],
    ];

    protected function casts(): array
    {
        return [
            'quantity'       => 'decimal:4',
            'unit_cost'      => 'decimal:4',
            'value'          => 'decimal:4',
            'balance_after'  => 'decimal:4',
            'avg_cost_after' => 'decimal:4',
            'occurred_on'    => 'date',
            'created_at'     => 'datetime',
            'seq'            => 'integer',
        ];
    }

    public function product(): BelongsTo   { return $this->belongsTo(Product::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function bin(): BelongsTo       { return $this->belongsTo(Bin::class); }
    public function user(): BelongsTo      { return $this->belongsTo(User::class); }
    public function posting(): BelongsTo   { return $this->belongsTo(StockPosting::class); }

    public function typeBadge(): string
    {
        [$label, $tone] = self::TYPES[$this->move_type] ?? [$this->move_type, ''];

        return '<span class="badge' . ($tone ? ' badge-' . $tone : '') . '">' . e($label) . '</span>';
    }
}
