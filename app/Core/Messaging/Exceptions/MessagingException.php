<?php

namespace App\Core\Messaging\Exceptions;

use RuntimeException;
use Throwable;

final class MessagingException extends RuntimeException
{
    private function __construct(string $message, public readonly bool $retryable, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function unavailable(string $detail, ?Throwable $previous = null): self
    {
        return new self($detail, true, $previous);
    }

    public static function rejected(string $detail, ?Throwable $previous = null): self
    {
        return new self($detail, false, $previous);
    }
}
