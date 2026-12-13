<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartyContact extends Model
{
    use Auditable, HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    public function party(): BelongsTo { return $this->belongsTo(Party::class); }

    public function getAuditLabel(): string
    {
        return $this->name . ($this->party ? ' (' . $this->party->display_name . ')' : '');
    }

    public function getAuditMeta(): array
    {
        return ['party_id' => $this->party_id];
    }
}
