<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;

/** A stream that stands still, is late or broke off. */
final class ReadingsThatStand extends ConnectedSources
{
    protected function about(): string
    {
        return 'standing';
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
