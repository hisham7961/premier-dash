<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Exceptions;

/**
 * Odoo answered, and the answer was that the request is wrong for this database: a field the
 * model does not have, a domain or sort it cannot evaluate, a constraint on the arguments.
 *
 * Deterministic. Sending the same request again returns the same error, so it is never
 * retried in a loop and never counted against the circuit breaker — one model's bad field
 * list must not stop every other model from synchronising.
 *
 * `context` carries the structured, sanitised diagnosis from OdooErrorDiagnostics.
 */
final class OdooRequestException extends OdooException
{
    public function __construct(string $message, string $errorCode, array $context = [], ?\Throwable $previous = null)
    {
        parent::__construct($message, $errorCode, $context, false, $previous);
    }

    public function field(): ?string
    {
        $field = $this->context['field'] ?? null;

        return is_string($field) ? $field : null;
    }
}
