<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence;

use App\Domain\Research\PageRead;
use App\Domain\Research\Why;

/** Where nobody was let ask: whether that is so of one site or page only, or of everything that is still to be read. */
final class Stops
{
    /** What is said of one site or one page. Any other pause, and any other limit, is one of the whole round. */
    private const OF_ONE = [Why::HOST_RESTS, Why::HOST_PAUSED, Why::HOST_WAITS, Why::HOST_DAY, Why::BEING_READ, Why::BROWSER_BUSY];

    /** Nobody asked, so nothing was learned. */
    public static function wasNotAsked(PageRead $read): bool
    {
        return in_array($read->state, [PageRead::PAUSED, PageRead::OVER_BUDGET], true);
    }

    /** Nothing more of this site either. Two who read one page at once, or a busy browser, say nothing of the next page. */
    public static function theSite(PageRead $read): bool
    {
        return self::wasNotAsked($read) && ! in_array($read->reason, [Why::BEING_READ, Why::BROWSER_BUSY], true);
    }

    public static function theRound(PageRead $read): bool
    {
        return self::wasNotAsked($read) && ! in_array($read->reason, self::OF_ONE, true);
    }
}
