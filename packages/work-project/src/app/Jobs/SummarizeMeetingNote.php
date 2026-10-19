<?php

namespace HafizRuslan\WorkProject\app\Jobs;

use HafizRuslan\WorkProject\app\Models\MeetingNote;
use HafizRuslan\WorkProject\app\Services\MeetingNoteSummarizer;
use HafizRuslan\WorkProject\app\Services\SummaryFailed;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Generate the AI summary of a meeting note.
 *
 * - One job per note at a time (a second "regenerate" while one is waiting is ignored).
 * - Timeouts, rate limits and server errors are retried with a backoff; other errors fail at once.
 * - The note's summary_status ends as "done" or "failed", which the SPA polls for.
 */
#[DeleteWhenMissingModels]
#[UniqueFor(600)]
class SummarizeMeetingNote implements ShouldBeUnique, ShouldQueueAfterCommit
{
    use Queueable;

    public const ATTEMPTS = 3;

    /** Seconds to wait before the 2nd and 3rd attempt. */
    private const BACKOFF = [30, 120];

    public int $tries = self::ATTEMPTS;

    public int $timeout;

    public function __construct(public MeetingNote $note)
    {
        $this->timeout = app(MeetingNoteSummarizer::class)->timeout() + 15;
    }

    public function uniqueId(): string
    {
        return (string) $this->note->id;
    }

    public function handle(MeetingNoteSummarizer $summarizer): void
    {
        try {
            $summary = $summarizer->summarize((string) $this->note->content);
        } catch (SummaryFailed $e) {
            if ($e->retryable && $this->canRetry()) {
                Log::info('Meeting note summary will be retried', ['note_id' => $this->note->id, 'error' => $e->getMessage()]);
                $this->release(self::BACKOFF[$this->attempts() - 1] ?? self::BACKOFF[count(self::BACKOFF) - 1]);

                return;
            }

            $this->markFailed($e);

            return;
        }

        $this->note->forceFill(['ai_summary' => $summary, 'summary_status' => MeetingNote::SUMMARY_DONE])->save();
    }

    /**
     * Crashes, timeouts and exhausted retries end here.
     */
    public function failed(?Throwable $exception): void
    {
        $this->markFailed($exception);
    }

    private function canRetry(): bool
    {
        // The sync driver cannot release a job back to the queue.
        return $this->job !== null && !$this->job instanceof SyncJob && $this->attempts() < self::ATTEMPTS;
    }

    private function markFailed(?Throwable $exception): void
    {
        Log::warning('Meeting note summary failed', ['note_id' => $this->note->id, 'error' => $exception?->getMessage()]);

        MeetingNote::whereKey($this->note->id)->update(['summary_status' => MeetingNote::SUMMARY_FAILED]);
    }
}
