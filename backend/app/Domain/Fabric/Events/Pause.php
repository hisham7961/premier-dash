<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

/** How long something that failed is left alone: longer each time, and never as long as another one that failed with it. */
final class Pause
{
    /** @param  int  $tries  how often it failed, this time among them */
    public static function after(int $tries, int $least = 0): int
    {
        $wait = max($least, min((int) config('premier.hub.longest_pause_seconds'), (int) config('premier.hub.pause_seconds') * 4 ** max(0, min(12, $tries - 1))));

        return $wait + random_int(0, max(1, intdiv($wait, 4)));
    }

    public static function isEnough(int $tries): bool
    {
        return $tries >= max(1, (int) config('premier.hub.tries'));
    }
}
