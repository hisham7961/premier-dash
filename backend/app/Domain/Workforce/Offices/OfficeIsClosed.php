<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Offices;

use RuntimeException;

/**
 * Somebody was to enter an office that is closed to them now. `why` is one of the reasons of {@see OfficesInReach}.
 * A job that meets it ends without a result; it is no fault to be tried again.
 */
final class OfficeIsClosed extends RuntimeException
{
    public function __construct(public readonly string $why)
    {
        parent::__construct('The office is closed: '.$why);
    }
}
