<?php

namespace HafizRuslan\WorkProject\app\Services;

use RuntimeException;

class SummaryFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable)
    {
        parent::__construct($message);
    }
}
