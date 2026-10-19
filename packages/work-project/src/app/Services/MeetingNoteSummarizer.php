<?php

namespace HafizRuslan\WorkProject\app\Services;

use Illuminate\Support\Facades\Http;

/**
 * Summarise meeting notes with Google Gemini (AI Studio).
 * Called from the SummarizeMeetingNote job, so a slow or failing AI call never holds up an upload.
 */
class MeetingNoteSummarizer
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    private const PROMPT = <<<'PROMPT'
        Summarise the following meeting notes in Markdown with these sections:
        ## Summary
        A short paragraph.
        ## Decisions
        Bullet list (write "None recorded" if empty).
        ## Action items
        Bullet list in the form "- [ ] Owner: task (due date if mentioned)".

        Meeting notes:
        PROMPT;

    public function isEnabled(): bool
    {
        return filled(config('services.gemini.key'));
    }

    public function timeout(): int
    {
        return (int) config('services.gemini.timeout', 60);
    }

    /**
     * @throws SummaryFailed
     */
    public function summarize(string $text): string
    {
        if (!$this->isEnabled()) {
            throw new SummaryFailed('AI summary is not configured.', retryable: false);
        }

        if (blank($text)) {
            throw new SummaryFailed('The note has no text to summarise.', retryable: false);
        }

        try {
            $response = Http::timeout($this->timeout())
                ->withHeaders(['x-goog-api-key' => config('services.gemini.key')])
                ->post(sprintf(self::ENDPOINT, config('services.gemini.model')), [
                    'contents' => [
                        ['parts' => [['text' => self::PROMPT."\n\n".$text]]],
                    ],
                ]);
        } catch (\Throwable $e) {
            throw new SummaryFailed('Gemini request failed: '.$e->getMessage(), retryable: true);
        }

        if (!$response->successful()) {
            $status = $response->status();

            throw new SummaryFailed(
                "Gemini returned {$status}: ".($response->json('error.message') ?? 'no message'),
                retryable: $status === 429 || $status >= 500,
            );
        }

        $summary = $response->json('candidates.0.content.parts.0.text');

        if (blank($summary)) {
            // Usually a safety block or an empty candidate; asking again rarely helps.
            throw new SummaryFailed('Gemini returned no summary text.', retryable: false);
        }

        return $summary;
    }
}
