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

    /** new: not triaged yet · ticket: being worked on in a ticket · resolved · dismissed (spam, won't fix, not actionable). */
    public const STATUSES = ['new', 'ticket', 'resolved', 'dismissed'];

    public const OPEN_STATUSES = ['new', 'ticket'];

    protected $attributes = ['status' => 'new'];

    protected $fillable = ['website_id', 'name', 'email', 'message', 'user_identifier', 'read_at', 'resolved_at', 'resolution_note', 'status', 'ticket_id'];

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

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(FeedbackTicket::class, 'ticket_id');
    }

    /** Close it as resolved or dismissed, with a note; marks it read too. */
    public function close(string $status, ?string $note): void
    {
        $this->update([
            'status'          => $status,
            'resolved_at'     => now(),
            'resolution_note' => $note,
            'read_at'         => $this->read_at ?? now(),
        ]);
    }

    /** Back to open: in its ticket if it still has an open one, otherwise new. */
    public function reopen(): void
    {
        $this->update([
            'status'          => $this->ticket_id && $this->ticket?->isOpen() ? 'ticket' : 'new',
            'resolved_at'     => null,
            'resolution_note' => null,
        ]);
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            'unread'                                 => $query->whereNull('read_at'),
            'read'                                   => $query->whereNotNull('read_at'),
            'open'                                   => $query->whereIn('status', self::OPEN_STATUSES),
            'closed'                                 => $query->whereNotIn('status', self::OPEN_STATUSES),
            'new', 'ticket', 'resolved', 'dismissed' => $query->where('status', $status),
            default                                  => $query,
        };
    }

    public function scopeOwnedBy(Builder $query, User|int|null $user = null): Builder
    {
        $userId = $user instanceof User ? $user->getKey() : ($user ?? Auth::id());

        return $query->whereHas('website', fn (Builder $q) => $q->where('user_id', $userId));
    }
}
