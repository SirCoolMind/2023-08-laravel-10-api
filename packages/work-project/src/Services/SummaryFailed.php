<?php

namespace HafizRuslan\WorkProject\Services;

use RuntimeException;

class SummaryFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable)
    {
        parent::__construct($message);
    }
}
