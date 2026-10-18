<?php

namespace HafizRuslan\WorkProject\app\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Summarise meeting notes with Google Gemini (AI Studio).
 * Returns null when no API key is configured or the call fails, so uploads never break because of AI.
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

    public function summarize(string $text): ?string
    {
        if (!$this->isEnabled() || blank($text)) {
            return null;
        }

        try {
            $response = Http::timeout((int) config('services.gemini.timeout', 60))
                ->withHeaders(['x-goog-api-key' => config('services.gemini.key')])
                ->post(sprintf(self::ENDPOINT, config('services.gemini.model')), [
                    'contents' => [
                        ['parts' => [['text' => self::PROMPT."\n\n".$text]]],
                    ],
                ]);
        } catch (\Throwable $e) {
            Log::warning('MeetingNoteSummarizer request failed', ['error' => $e->getMessage()]);

            return null;
        }

        if (!$response->successful()) {
            Log::warning('MeetingNoteSummarizer returned an error', [
                'status' => $response->status(),
                'body'   => $response->json('error.message'),
            ]);

            return null;
        }

        return $response->json('candidates.0.content.parts.0.text');
    }
}
