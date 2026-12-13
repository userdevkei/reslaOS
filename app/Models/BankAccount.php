<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankAccount extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['methods' => 'array', 'is_active' => 'boolean']; }

    public function lines(): HasMany { return $this->hasMany(BankLine::class); }
    public function imports(): HasMany { return $this->hasMany(BankImport::class)->latest(); }
}
