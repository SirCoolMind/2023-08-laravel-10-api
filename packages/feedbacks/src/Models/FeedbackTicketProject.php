<?php

namespace HafizRuslan\Feedbacks\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeedbackTicketProject extends Model
{
    protected $fillable = [
        'ticket_id', 'project_id', 'name', 'type', 'folder', 'subfolder', 'repository', 'local_path', 'deploy_order',
        'branch', 'commit_sha', 'test_status', 'test_notes', 'confirmed_sha', 'deployed_at', 'released_at',
    ];

    protected function casts(): array
    {
        return [
            'deploy_order' => 'integer',
            'deployed_at'  => 'datetime',
            'released_at'  => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(FeedbackTicket::class, 'ticket_id');
    }

    public function isTested(): bool
    {
        return $this->test_status === 'passed' && $this->branch && $this->commit_sha;
    }
}
