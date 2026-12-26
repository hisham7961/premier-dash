<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;

/** Records that contradict each other in something a figure uses. */
final class RecordsThatContradict extends ConnectedSources
{
    protected function about(): string
    {
        return 'conflicts';
    }

    protected function owner(): string
    {
        return 'authority';
    }

    protected function severity(): string
    {
        return Finding::HIGH;
    }
}
