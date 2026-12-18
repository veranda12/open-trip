<?php

namespace App\Libraries;

use RuntimeException;

/** Error with a message that is safe to show to the user, plus the HTTP status to send. */
class TripException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 400)
    {
        parent::__construct($message);
    }
}
