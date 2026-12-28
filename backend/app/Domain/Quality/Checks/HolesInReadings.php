<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;

/** Days in between that were never read, or fewer days than two people agreed on. */
final class HolesInReadings extends ConnectedSources
{
    protected function about(): string
    {
        return 'holes';
    }

    protected function owner(): string
    {
        return 'connect';
    }

    protected function severity(): string
    {
        return Finding::HIGH;
    }
}
