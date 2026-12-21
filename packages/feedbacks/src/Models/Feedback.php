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

    protected $fillable = ['website_id', 'name', 'email', 'message', 'user_identifier', 'read_at', 'resolved_at', 'resolution_note'];

    protected function casts(): array
    {
        return [
            'user_identifier' => 'array',
            'read_at'         => 'datetime',
            'resolved_at'     => 'datetime',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(FeedbackWebsite::class, 'website_id');
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            'unread'   => $query->whereNull('read_at'),
            'read'     => $query->whereNotNull('read_at'),
            'open'     => $query->whereNull('resolved_at'),
            'resolved' => $query->whereNotNull('resolved_at'),
            default    => $query,
        };
    }

    public function scopeOwnedBy(Builder $query, User|int|null $user = null): Builder
    {
        $userId = $user instanceof User ? $user->getKey() : ($user ?? Auth::id());

        return $query->whereHas('website', fn (Builder $q) => $q->where('user_id', $userId));
    }
}
