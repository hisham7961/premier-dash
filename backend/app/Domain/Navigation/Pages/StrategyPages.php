<?php

declare(strict_types=1);

namespace App\Domain\Navigation\Pages;

use App\Domain\Navigation\Page;

/**
 * The strategic center, one row for each page that is built. {@see Page} says what stands in a row.
 *
 * Every address begins with `/strategy`. What a page asks is the permission of its first request, and
 * `strategy.view` beside it needs no row, because every permission of the center rests on it. None is
 * opened to an adviser.
 */
final class StrategyPages
{
    /** @return list<Page> */
    public static function all(): array
    {
        return [];
    }
}
