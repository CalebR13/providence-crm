<?php

namespace App\Exceptions;

use RuntimeException;

class ChurchIntegrationException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $apiCode,
        string $message
    ) {
        parent::__construct($message);
    }
}
