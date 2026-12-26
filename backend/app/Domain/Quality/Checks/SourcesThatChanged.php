<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;

/** Fields that vanished, and words and days nobody has looked at. */
final class SourcesThatChanged extends ConnectedSources
{
    protected function about(): string
    {
        return 'shape';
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
