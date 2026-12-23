<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

/**
 * What every setting that changes only once somebody else agrees has in common: one change of a thing
 * waits at a time, and it is agreed to over what the thing said when it was asked.
 */
final class WaitingChange
{
    /** Somebody asked for a change of the same thing, and nobody has answered yet. */
    public const ALREADY_WAITING = 'a_change_is_already_waiting';

    /** What would be written over no longer says what it said when this was asked. */
    public const MOVED_SINCE = 'changed_since_it_was_asked';

    /**
     * Whether two lists of values say the same, in whichever order they were kept.
     *
     * @param  array<string, mixed>  $one
     * @param  array<string, mixed>  $other
     */
    public static function same(array $one, array $other): bool
    {
        ksort($one);
        ksort($other);

        return $one === $other;
    }
}
