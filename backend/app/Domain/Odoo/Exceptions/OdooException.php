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
     * What is closer than the code where it was read, because it leads to another setting: which
     * companies the user may see, an address where no Odoo is or something stands in front of it, a
     * host this account was not approved for, a name that leads nowhere, and one that leads into a
     * private network.
     */
    private const CLOSER = [
        'company_scope', 'endpoint_missing', 'server_unavailable', 'host_not_approved', 'dns_failure', 'address_not_public',
        'private_destination_off', 'private_destination_not_approved', 'private_destination_changed', 'private_destination_revoked',
    ];

    /** The name the advice for this refusal is kept under. Usually the code. */
    public function kind(): string
    {
        $read = $this->context['category'] ?? null;

        return in_array($read, self::CLOSER, true) ? $read : $this->errorCode;
    }
}
