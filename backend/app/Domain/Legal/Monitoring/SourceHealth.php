<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Models\LegalSource;

/**
 * How far a source can be relied on to still say what was last read from it.
 *
 * A source nobody watches is `not_watched`, never `current`: silence from a place nobody looked at is
 * not news that nothing changed.
 */
final class SourceHealth
{
    public const CURRENT = 'current';

    public const NOT_WATCHED = 'not_watched';

    public const OVERDUE = 'overdue';

    public const OUT_OF_REACH = 'out_of_reach';

    public const WITHDRAWN = 'withdrawn';

    public const NEVER_READ = 'never_read';

    public const ALL = [
        self::CURRENT, self::NOT_WATCHED, self::OVERDUE, self::OUT_OF_REACH, self::WITHDRAWN, self::NEVER_READ,
    ];

    /** What makes a figure that rests on the source worth a warning. */
    public const STALE = [self::OVERDUE, self::OUT_OF_REACH, self::WITHDRAWN];

    public static function of(LegalSource $source): string
    {
        return match (true) {
            $source->monitoring_state === 'withdrawn' => self::WITHDRAWN,
            $source->monitoring_state === 'unreachable' => self::OUT_OF_REACH,
            $source->isStale(), $source->monitoring_state === 'stale' => self::OVERDUE,
            ! $source->fetch_allowed && $source->monitoring_state === 'not_monitored' => self::NOT_WATCHED,
            $source->last_succeeded_at === null => self::NEVER_READ,
            default => self::CURRENT,
        };
    }

    public static function isStale(LegalSource $source): bool
    {
        return in_array(self::of($source), self::STALE, true);
    }
}
