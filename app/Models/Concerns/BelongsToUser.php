<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * For models that carry a `user_id` column and must only be visible to their owner.
 */
trait BelongsToUser
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Limit the query to records owned by the given user (defaults to the authenticated user).
     */
    public function scopeOwnedBy(Builder $query, User|int|null $user = null): Builder
    {
        $userId = $user instanceof User ? $user->getKey() : ($user ?? Auth::id());

        return $query->where($this->qualifyColumn('user_id'), $userId);
    }
}
