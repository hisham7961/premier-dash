<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Exceptions;

use RuntimeException;

class OdooException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'unknown',
        public readonly array $context = [],
        public readonly bool $retryable = false,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
