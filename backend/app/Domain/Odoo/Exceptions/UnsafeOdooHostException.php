<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Exceptions;

/**
 * A destination this server refused to open.
 *
 * It carries an Arabic sentence beside the English one where there is a person to read it. Most
 * of these are refusals of a malformed or hostile URL and reach a log rather than a screen, so
 * the Arabic is optional rather than required — but the one an owner actually meets, a host that
 * has not been authorised yet, is an instruction to go and do something, and an instruction in a
 * language the reader does not use is no instruction at all.
 */
final class UnsafeOdooHostException extends OdooException
{
    public function __construct(
        string $message,
        array $context = [],
        ?\Throwable $previous = null,
        public readonly ?string $messageAr = null,
    ) {
        parent::__construct($message, 'unsafe_host', $context, false, $previous);
    }
}
