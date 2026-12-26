<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

/**
 * Something rests on these facts, so no rule takes them away: an open case, an improvement, a period that was closed.
 * Whoever answers carries the tag `fabric.holds`.
 */
interface HoldsFacts
{
    /** @return string a code for why, as it stands on the trail */
    public function why(): string;

    /**
     * @param  list<array{id: int, source: int, key: string, day: string}>  $facts
     * @return list<int> the ids of those that have to stay
     */
    public function among(int $company, string $dataset, array $facts): array;
}
