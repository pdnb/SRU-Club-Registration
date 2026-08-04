<?php

namespace App\Exceptions;

use Exception;
use Throwable;

class DomainException extends Exception
{
    public function __construct(
        public readonly string $errorCode,
        string $message = '',
        public readonly int $status = 409,
        public readonly array $payload = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message !== '' ? $message : $errorCode, $status, $previous);
    }

    public function toArray(): array
    {
        return array_merge([
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
        ], $this->payload);
    }
}
