<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Research\Search\Searches;
use App\Domain\Research\WebSearch;
use App\Domain\Workforce\Costs\Amounts;

/** What looking outside may take at the most, by the prices of whatever is turned on for searching now. */
final class OutsideAtMost
{
    public static function of(int $searches, int $pages): Amounts
    {
        $web = app(WebSearch::class);
        [$dollars, $tokens] = $web instanceof Searches ? $web->mostFor($searches) : ['0', 0];

        return new Amounts($dollars, 'USD', $tokens, $pages, $searches);
    }
}
