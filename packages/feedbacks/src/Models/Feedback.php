<?php

namespace HafizRuslan\Feedbacks\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class Feedback extends Model
{
    protected $table = 'feedbacks';

    protected $fillable = ['website_id', 'name', 'email', 'message', 'user_identifier', 'read_at'];

    protected function casts(): array
    {
        return [
            'user_identifier' => 'array',
            'read_at'         => 'datetime',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(FeedbackWebsite::class, 'website_id');
    }

    public function scopeOwnedBy(Builder $query, User|int|null $user = null): Builder
    {
        $userId = $user instanceof User ? $user->getKey() : ($user ?? Auth::id());

        return $query->whereHas('website', fn (Builder $q) => $q->where('user_id', $userId));
    }
}
