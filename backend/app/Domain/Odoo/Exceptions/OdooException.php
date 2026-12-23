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

    /**
     * The name the advice for this refusal is kept under.
     *
     * Usually the code. Three times what was read off the answer is closer than the kind of exception,
     * and leads to another setting: which companies the user may see, an address where no Odoo is, and
     * something standing in front of it.
     */
    public function kind(): string
    {
        $read = $this->context['category'] ?? null;

        return in_array($read, ['company_scope', 'endpoint_missing', 'server_unavailable'], true) ? $read : $this->errorCode;
    }
}
