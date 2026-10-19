<?php

namespace HafizRuslan\WorkProject\app\Services;

use RuntimeException;

/**
 * The AI summary could not be generated. Retryable failures (timeouts, rate limits, 5xx) are worth another try.
 */
class SummaryFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable)
    {
        parent::__construct($message);
    }
}
