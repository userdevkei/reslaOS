<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;

class EtimsItemClass extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    protected function casts(): array { return ['use_yn' => 'boolean']; }

    public function label(): string { return "{$this->item_cls_cd} — {$this->name}"; }
}
