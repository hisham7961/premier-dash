<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Exceptions;

final class OdooTimeoutException extends OdooException
{
    public function __construct(string $message, array $context = [], ?\Throwable $previous = null)
    {
        parent::__construct($message, 'timeout', $context, true, $previous);
    }
}
