<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Branches a user works in (BR22). Scope of branch-bound users; ignored for data.all_branches holders. */
class UserBranch extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }

    /** Replace the user's branches; audited; bumps access_version so cached scope refreshes. */
    public static function sync(User $user, array $ids, User $actor): bool
    {
        $current = static::where('user_id', $user->id)->pluck('branch_id')->all();
        $ids = array_values(array_unique($ids));
        $add = array_diff($ids, $current);
        $remove = array_diff($current, $ids);
        if (! $add && ! $remove) {
            return false;
        }
        static::where('user_id', $user->id)->whereIn('branch_id', $remove)->delete();
        foreach ($add as $b) {
            static::create(['user_id' => $user->id, 'branch_id' => $b, 'granted_by' => $actor->id]);
        }
        $user->increment('access_version');
        audit('user.branches_updated', "Branches of {$user->name} changed", $user, ['branches' => array_values($current)], ['branches' => $ids]);

        return true;
    }
}
