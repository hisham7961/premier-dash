<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Strategy\Said;

/** Something about how work runs that somebody should look at: what was seen, in how many cases, and what else could explain it. */
final readonly class Standing
{
    public const TARGET_MISSED = 'target_missed';

    public const LATE = 'late';

    public const WAITING = 'waiting';

    public const DONE_AGAIN = 'done_again';

    public const ANOTHER_WAY = 'another_way';

    /** What was agreed and not kept first, then what waits, then what is usual here and not good. */
    public const KINDS = [self::TARGET_MISSED, self::LATE, self::WAITING, self::DONE_AGAIN, self::ANOTHER_WAY];

    /**
     * @param  string  $key  one for one thing, so that it is found once however often it is looked for
     * @param  int  $cases  in how many it was seen
     * @param  int  $of  of how many that could show it
     */
    public function __construct(public string $kind, public string $key, public int $company, public string $process, public int $cases, public int $of, public Said $said, public Said $besides, public string $link) {}
}
