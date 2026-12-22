<?php

namespace HafizRuslan\Feedbacks\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A helpdesk ticket made from one or more feedback items. It moves through
 * analyze → fix → test → ready → deployed → closed (or cancelled).
 */
class FeedbackTicket extends Model
{
    use BelongsToUser;

    public const STAGES = ['analyze', 'fix', 'test', 'ready', 'deployed', 'closed', 'cancelled'];

    public const OPEN_STAGES = ['analyze', 'fix', 'test', 'ready', 'deployed'];

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    /** Allowed moves. A failed test goes back to fix; closed and cancelled can be reopened. */
    public const TRANSITIONS = [
        'analyze'   => ['fix', 'cancelled'],
        'fix'       => ['test', 'analyze', 'cancelled'],
        'test'      => ['ready', 'fix', 'cancelled'],
        'ready'     => ['deployed', 'closed', 'fix', 'cancelled'],
        'deployed'  => ['closed', 'fix'],
        'closed'    => ['analyze'],
        'cancelled' => ['analyze'],
    ];

    protected $fillable = [
        'user_id', 'website_id', 'title', 'description', 'priority', 'stage', 'analysis', 'fix_plan',
        'branch', 'test_status', 'test_notes', 'deploy_confirmed_at', 'deployed_at', 'deploy_ref', 'closed_at',
    ];

    protected $attributes = ['stage' => 'analyze', 'priority' => 'normal'];

    protected function casts(): array
    {
        return [
            'deploy_confirmed_at' => 'datetime',
            'deployed_at'         => 'datetime',
            'closed_at'           => 'datetime',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(FeedbackWebsite::class, 'website_id');
    }

    public function feedbacks(): HasMany
    {
        return $this->hasMany(Feedback::class, 'ticket_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(FeedbackTicketEvent::class, 'ticket_id');
    }

    /** In deploy order. */
    public function projects(): HasMany
    {
        return $this->hasMany(FeedbackTicketProject::class, 'ticket_id')->orderBy('deploy_order')->orderBy('id');
    }

    public function withdrawConfirmation(string $actor): void
    {
        if (!$this->deploy_confirmed_at) {
            return;
        }

        $this->update(['deploy_confirmed_at' => null]);
        $this->projects()->update(['confirmed_sha' => null]);
        $this->log($actor, 'deploy_revoked');
    }

    public function present(): array
    {
        $this->load(['website:id,name,url', 'website.projects', 'projects', 'feedbacks', 'events' => fn ($q) => $q->orderBy('id')]);

        return [
            ...$this->toArray(),
            'next_stages' => self::TRANSITIONS[$this->stage] ?? [],
        ];
    }

    public function isOpen(): bool
    {
        return in_array($this->stage, self::OPEN_STAGES, true);
    }

    public function canMoveTo(string $stage): bool
    {
        return in_array($stage, self::TRANSITIONS[$this->stage] ?? [], true);
    }

    public function log(string $actor, string $type, ?string $body = null, array $extra = []): FeedbackTicketEvent
    {
        return $this->events()->create(['actor' => $actor, 'type' => $type, 'body' => $body, ...$extra]);
    }
}
