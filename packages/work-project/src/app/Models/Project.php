<?php

namespace HafizRuslan\WorkProject\app\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Project extends Model
{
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

    /**
     * Projects the user owns or is a member of.
     */
    public function scopeAccessibleBy(Builder $query, User|int|null $user = null): Builder
    {
        $userId = $user instanceof User ? $user->getKey() : ($user ?? Auth::id());

        return $query->where(function (Builder $query) use ($userId) {
            $query->where($this->qualifyColumn('user_id'), $userId)
                ->orWhereHas('members', fn (Builder $members) => $members->where('user_id', $userId));
        });
    }

    public function isAccessibleBy(?User $user): bool
    {
        return $user && static::accessibleBy($user)->whereKey($this->getKey())->exists();
    }

    /**
     * Only the owner, or a member with the admin role, may change the project and its members.
     */
    public function isManageableBy(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return (int) $this->user_id === (int) $user->getKey()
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
