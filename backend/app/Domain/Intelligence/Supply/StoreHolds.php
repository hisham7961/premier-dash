<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Supply;

/** What one store has of an article, how fast it goes there, and what was said about the store. */
final readonly class StoreHolds
{
    /**
     * @param  string  $free  what may be moved: neither reserved, damaged nor over its day
     * @param  ?string  $aDay  how many go from here in a day; null is not known
     * @param  ?int  $least  days that should lie here at least
     * @param  ?int  $most  days that should lie here at most
     * @param  int  $daysToReach  how long goods take to it
     * @param  ?string  $room  pieces it still has room for; null is not told
     */
    public function __construct(public string $key, public string $free, public ?string $aDay, public ?int $least, public ?int $most, public int $daysToReach = 0, public ?string $room = null) {}
}
