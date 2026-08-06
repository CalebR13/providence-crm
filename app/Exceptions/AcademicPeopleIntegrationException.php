<?php

namespace App\Exceptions;

use RuntimeException;

class AcademicPeopleIntegrationException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $apiCode,
        string $message,
        public readonly array $details = []
    ) {
        parent::__construct($message);
    }
}
