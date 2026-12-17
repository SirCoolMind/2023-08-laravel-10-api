<?php

namespace HafizRuslan\WorkProject\Models;

use App\Models\Concerns\BelongsToUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    use BelongsToUser;

    protected $table = 'wproject_projects';

    protected $fillable = [
        'name',
        'description',
        'company',
        'user_id',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function members()
    {
        return $this->hasMany(ProjectMember::class, 'project_id');
    }

    public function notes()
    {
        return $this->hasMany(MeetingNote::class, 'project_id');
    }

    public function scopeAccessibleBy(Builder $query, User|int|null $user = null): Builder
    {
        $userId = static::resolveOwnerId($user);

        return $query->where(function (Builder $query) use ($userId) {
            $query->ownedBy($userId)
                ->orWhereHas('members', fn (Builder $members) => $members->where('user_id', $userId));
        });
    }

    public function isAccessibleBy(?User $user): bool
    {
        return $user && static::accessibleBy($user)->whereKey($this->getKey())->exists();
    }

    public function isManageableBy(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $this->isOwnedBy($user)
            || $this->members()->where('user_id', $user->getKey())->where('role', 'admin')->exists();
    }

    protected static function booted()
    {
        // Notes cascade in the database, but their uploaded files must be removed too.
        static::deleting(function (Project $project) {
            $project->notes()->get()->each->deleteFile();
        });
    }
}
