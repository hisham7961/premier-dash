<?php

declare(strict_types=1);

namespace App\Domain\Research\Rules;

/**
 * Doors of this business that stand on the open internet and are still not something to research: this
 * application and the systems it is joined to. Answered in `app/Providers`.
 */
interface OwnSystems
{
    /** @return array<string, list<string>> host => the beginnings of its paths that are ours; `/` is all of it */
    public function doors(): array;
}
