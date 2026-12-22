<?php

namespace HafizRuslan\Feedbacks\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeedbackTicketEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['ticket_id', 'actor', 'type', 'from_stage', 'to_stage', 'body', 'meta'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(FeedbackTicket::class, 'ticket_id');
    }
}
