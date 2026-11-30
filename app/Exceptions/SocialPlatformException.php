<?php

namespace App\Exceptions;

use RuntimeException;

class SocialPlatformException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $isPermanentAuthFailure = false,
        int $code = 0,
    ) {
        parent::__construct($message, $code);
    }

    public static function permanentAuthFailure(string $message, int $code = 401): self
    {
        return new self($message, isPermanentAuthFailure: true, code: $code);
    }
}
