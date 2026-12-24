<?php

declare(strict_types=1);

namespace App\Domain\Support;

use RuntimeException;

/** A place on the open internet that this server did not connect to, and which of the few reasons it was. */
final class AddressRefused extends RuntimeException
{
    public const NOT_ENCRYPTED = 'not_encrypted';

    public const DOES_NOT_RESOLVE = 'host_does_not_resolve';

    public const NOT_PUBLIC = 'address_is_not_public';

    public function __construct(public readonly string $reason)
    {
        // The address stays out of it: this message can end up in a log, and a name that leads inside is
        // a fact about the network.
        parent::__construct('The connection was not made: '.str_replace('_', ' ', $reason).'.');
    }
}
