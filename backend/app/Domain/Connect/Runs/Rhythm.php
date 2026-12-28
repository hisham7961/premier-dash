<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Connect\Manifest\Reads;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use Carbon\CarbonImmutable;

/** When a dataset is read next, from when on it is late, and in whose days it is asked. */
final class Rhythm
{
    /** Nothing is read less often than once a month. */
    public const SELDOM = 44_640;

    /** A rhythm this short is told as nearly at once, and only a manifest that names one may have it. */
    public const NEAR_MINUTES = 15;

    /**
     * The next time after a moment. Each stream has a minute of its own in its rhythm, so a hundred that are read by the
     * hour do not all ask at the full one.
     */
    public static function next(ConnectStream $stream, CarbonImmutable $after): CarbonImmutable
    {
        $every = $stream->every_minutes * 60;
        $its = crc32('stream '.$stream->id) % $every;
        $turn = intdiv($after->getTimestamp() - $its, $every) + 1;

        return CarbonImmutable::createFromTimestampUTC($turn * $every + $its);
    }

    /** Three readings that did not come, and never less than an hour. */
    public static function lateAfterMinutes(ConnectStream $stream): int
    {
        return max(60, 3 * $stream->every_minutes);
    }

    public static function isLate(ConnectStream $stream, ?CarbonImmutable $to): bool
    {
        $since = $to ?? $stream->on_since;

        return $stream->is_on && $since !== null && $since->lessThan(CarbonImmutable::now()->subMinutes(self::lateAfterMinutes($stream)));
    }

    public static function zone(Reads $reads, ConnectSource $source): string
    {
        return $reads->zone === 'source' ? $source->zone : $reads->zone;
    }

    /** The first day that can be asked for by its name: of a list of several questions, the one that all of them still answer. */
    public static function oldestToAsk(Reads $reads, ConnectSource $source): CarbonImmutable
    {
        return array_reduce(array_filter($reads->parts, self::goesByTime(...)), static fn (CarbonImmutable $oldest, Reads $part): CarbonImmutable => $oldest->max(self::oldest($part, $source)), self::oldest($reads, $source));
    }

    /** The first day the provider still hands out. */
    public static function oldest(Reads $reads, ConnectSource $source): CarbonImmutable
    {
        return CarbonImmutable::now()->setTimezone(self::zone($reads, $source))->startOfDay()->subDays($reads->daysBack);
    }

    /** From when on it is wanted: the day a person chose, and no earlier than the provider goes. Empty where time has no part in the question. */
    public static function wantedFrom(ConnectStream $stream, Reads $reads, ConnectSource $source): ?CarbonImmutable
    {
        if (! self::goesByTime($reads)) {
            return null;
        }

        $oldest = self::oldest($reads, $source);
        $chosen = $stream->from_day === null ? null : CarbonImmutable::parse($stream->from_day->format('Y-m-d'), self::zone($reads, $source));

        return $chosen === null || $chosen->lessThan($oldest) ? $oldest : $chosen;
    }

    /** Whether a part of the time can be asked for. Other sources hand out what there is, or what is new since a mark. */
    public static function goesByTime(Reads $reads): bool
    {
        return in_array($reads->by['kind'] ?? 'none', ['changed', 'day'], true);
    }
}
