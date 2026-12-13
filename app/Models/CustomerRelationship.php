<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** FR-01: links between accounts — group parent/subsidiary, fleet operator/owner, guarantor, referrer. */
class CustomerRelationship extends Model
{
    use Auditable, HasStringId;

    public const TYPES = [
        'parent'         => ['Parent company of', 'Subsidiary of'],
        'subsidiary'     => ['Subsidiary of', 'Parent company of'],
        'fleet_operator' => ['Operates the fleet of', 'Fleet operated by'],
        'fleet_owner'    => ['Owns the fleet operated by', 'Fleet owner for'],
        'guarantor'      => ['Guaranteed by', 'Guarantor for'],
        'referrer'       => ['Referred by', 'Referred'],
        'branch_of'      => ['Branch / depot of', 'Has branch / depot'],
        'other'          => ['Related to', 'Related to'],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['valid_from' => 'date', 'valid_to' => 'date'];
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }

    public function related(): BelongsTo { return $this->belongsTo(Customer::class, 'related_customer_id'); }

    public function party(): BelongsTo { return $this->belongsTo(Party::class); }

    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    /** Label as seen from $customer's page (the inverse wording on the other account). */
    public function labelFor(Customer $customer): string
    {
        return self::TYPES[$this->type][$this->customer_id === $customer->id ? 0 : 1] ?? $this->type;
    }

    public function otherName(Customer $customer): string
    {
        return $this->customer_id === $customer->id
            ? ($this->related?->name ?? $this->party?->display_name ?? '—')
            : ($this->customer?->name ?? '—');
    }

    public function isCurrent(): bool
    {
        return (! $this->valid_from || $this->valid_from->lte(today())) && (! $this->valid_to || $this->valid_to->gte(today()));
    }
}
