<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Exceptions;

final class OdooUnavailableException extends OdooException
{
    public function __construct(string $message, array $context = [], ?\Throwable $previous = null)
    {
        parent::__construct($message, 'unavailable', $context, true, $previous);
    }
}
