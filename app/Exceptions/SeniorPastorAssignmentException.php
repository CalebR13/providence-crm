<?php

namespace App\Exceptions;

use RuntimeException;

class SeniorPastorAssignmentException extends RuntimeException
{
    public static function homeChurchMismatch(): self
    {
        return new self("The selected person's home church must be this church.");
    }

    public static function alreadyAssigned(): self
    {
        return new self('That person is already the senior pastor of another church.');
    }
}
