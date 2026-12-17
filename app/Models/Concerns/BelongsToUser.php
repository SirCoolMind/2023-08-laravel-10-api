<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

trait BelongsToUser
{
    public static function resolveOwnerId(User|int|null $user = null): int|string|null
    {
        return $user instanceof User ? $user->getKey() : ($user ?? Auth::id());
    }

    public static function findOwned(int|string $id, array $with = [], User|int|null $user = null): ?static
    {
        return static::ownedBy($user)->with($with)->find($id);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ensureOwner(): static
    {
        $this->user_id ??= static::resolveOwnerId();

        return $this;
    }

    public function scopeOwnedBy(Builder $query, User|int|null $user = null): Builder
    {
        return $query->where($this->qualifyColumn('user_id'), static::resolveOwnerId($user));
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && (int) $this->user_id === (int) $user->getKey();
    }
}
