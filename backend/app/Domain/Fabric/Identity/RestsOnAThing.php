<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

/**
 * Something is kept or worked out by thing, so a decision about which things are one moves it: a case, a figure, a page.
 * Whoever answers carries the tag `fabric.rests_on_things`.
 */
interface RestsOnAThing
{
    public const TAG = 'fabric.rests_on_things';

    /**
     * @param  list<int>  $things
     * @param  list<int>  $links  the keys that would hang elsewhere
     * @return list<array{what: string, key: string, count: int}> `figure`, `case` or `page`, its name in its own piece, and how many of it
     */
    public function among(int $company, string $kind, array $things, array $links): array;
}
