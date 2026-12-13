<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One KRA eTIMS OSCU device per branch and environment. cmc_key is encrypted and never shown back. */
class EtimsDevice extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected $hidden = ['cmc_key'];

    protected function casts(): array
    {
        return ['cmc_key' => 'encrypted', 'initialised_at' => 'datetime', 'is_active' => 'boolean', 'last_invc_no' => 'integer'];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }

    public function isReady(): bool { return $this->is_active && filled($this->cmc_key); }

    /** Device for an invoice: the branch's own, else the default (no branch). */
    public static function forBranch(?string $branchId, string $environment): ?self
    {
        $q = static::where('environment', $environment)->where('is_active', true);

        return ($branchId ? (clone $q)->where('branch_id', $branchId)->first() : null) ?? (clone $q)->whereNull('branch_id')->first();
    }

    /**
     * OSCU serials are issued by the integrating system, not KRA: the taxpayer enters this value
     * on the eTIMS portal (Service request → OSCU). Format: RESLA + PIN + bhfId + 3-digit sequence, unique per environment.
     */
    public static function generateSerial(string $pin, string $bhfId, string $environment): string
    {
        $base = 'RESLA' . strtoupper(preg_replace('/[^A-Z0-9]/i', '', $pin)) . str_pad(preg_replace('/\D/', '', $bhfId) ?: '0', 2, '0', STR_PAD_LEFT);
        $n = 1;
        while (static::where('environment', $environment)->where('device_serial', $base . str_pad((string) $n, 3, '0', STR_PAD_LEFT))->exists()) {
            $n++;
        }

        return $base . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }

    public function label(): string
    {
        return ($this->branch?->name ?? 'Default') . " · bhfId {$this->bhf_id}";
    }
}
