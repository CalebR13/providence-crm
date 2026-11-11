<?php

namespace App\Services\EmailBroadcasts;

final class SanitizedTemplate
{
    /**
     * @param  list<string>  $errors  Problems that block saving.
     * @param  list<string>  $warnings  Problems worth showing that do not block saving.
     */
    public function __construct(
        public readonly string $html,
        public readonly array $errors = [],
        public readonly array $warnings = [],
    ) {}

    public function isValid(): bool
    {
        return $this->errors === [];
    }
}
