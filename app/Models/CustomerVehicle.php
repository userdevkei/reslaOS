<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerVehicle extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'year' => 'integer', 'odometer_km' => 'integer', 'last_service_at' => 'date', 'next_service_date' => 'date', 'reminded_at' => 'datetime'];
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function vehicleModel(): BelongsTo { return $this->belongsTo(VehicleModel::class, 'vehicle_model_id'); }

    /** "KDA 123A" → "KDA123A" */
    public static function normaliseReg(?string $reg): ?string
    {
        $r = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $reg));

        return $r !== '' ? $r : null;
    }

    public function label(): string
    {
        $m     = $this->vehicleModel;
        $model = $m ? trim(($m->make?->name ?? '') . ' ' . $m->name) : null;

        return trim(($this->registration ?? $this->vin ?? 'Vehicle') . ($model ? " · {$model}" : '') . ($this->year ? " ({$this->year})" : ''));
    }

    public function getAuditLabel(): string
    {
        return $this->label();
    }

    public function getAuditMeta(): array
    {
        return ['customer_id' => $this->customer_id];
    }
}
