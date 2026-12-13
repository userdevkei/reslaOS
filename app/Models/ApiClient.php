<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ApiClient extends Model
{
    use Auditable, HasStringId;

    protected $fillable = ['name', 'scopes', 'allowed_ips', 'rate_limit_per_minute', 'expires_at'];

    protected $hidden = ['key_hash'];

    protected array $auditExclude = ['key_hash', 'last_used_at', 'last_used_ip'];

    protected function casts(): array
    {
        return [
            'scopes'       => 'array',
            'allowed_ips'  => 'array',
            'expires_at'   => 'datetime',
            'revoked_at'   => 'datetime',
            'last_used_at' => 'datetime',
            'rate_limit_per_minute' => 'integer',
        ];
    }

    /**
     * Generates a new key, stores only its hash, and returns the plain key (show it once).
     * Format: rsl_<8 prefix>_<40 secret>
     */
    public function issueKey(): string
    {
        $prefix = 'rsl_' . Str::random(8);
        $plain  = $prefix . '_' . Str::random(40);

        $this->key_prefix = $prefix;
        $this->key_hash   = hash('sha256', $plain);

        return $plain;
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->revoked_at !== null                           => 'Revoked',
            $this->expires_at !== null && $this->expires_at->isPast() => 'Expired',
            default                                              => 'Active',
        };
    }
}
