<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Watching;

use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use Carbon\CarbonImmutable;

/** Whether something that is on a list is really being followed, in one word that never sounds better than it is. */
final class HowItStands
{
    /** Seen as often as it was meant to be. */
    public const FRESH = 'fresh';

    /** Its last look lies further back than two of its rounds. */
    public const STALE = 'stale';

    public const NOT_SEEN_YET = 'not_seen_yet';

    /** The page or the way to search says no. It is on the list and not followed. */
    public const CANNOT = 'cannot';

    /** Research stands still, or its budget is used up. */
    public const HELD = 'held';

    public const SUGGESTED = 'suggested';

    public const SNOOZED = 'snoozed';

    public const PAUSED = 'paused';

    public const STOPPED = 'stopped';

    public const ALL = [self::FRESH, self::STALE, self::NOT_SEEN_YET, self::CANNOT, self::HELD, self::SUGGESTED, self::SNOOZED, self::PAUSED, self::STOPPED];

    private const SAYS_NO = ['refused', 'blocked', 'needs_a_browser', 'gone', 'withheld', 'no_provider', self::NOT_SHOWN];

    /** The page was read, and what is followed on it is not there or is told in two ways. */
    public const NOT_SHOWN = 'not_shown';

    private const FAILS = 3;

    public static function of(StrategyWatchItem $item, StrategyWatchlist $list, CarbonImmutable $now): string
    {
        $isLate = $item->seen_at === null || $item->seen_at->addHours(max($item->every_hours * 2, $item->every_hours + 24))->isBefore($now);

        return match (true) {
            $item->state === StrategyWatchItem::STOPPED || $list->state === StrategyWatchlist::STOPPED => self::STOPPED,
            $item->state === StrategyWatchItem::PAUSED || $list->state === StrategyWatchlist::PAUSED => self::PAUSED,
            $item->state === StrategyWatchItem::SNOOZED && $item->snoozed_until?->isAfter($now) => self::SNOOZED,
            $item->state === StrategyWatchItem::SUGGESTED => self::SUGGESTED,
            in_array($item->last_state, self::SAYS_NO, true), $item->failures >= self::FAILS => self::CANNOT,
            $item->last_state === 'held' && $isLate => self::HELD,
            $item->seen_at === null => self::NOT_SEEN_YET,
            $isLate => self::STALE,
            default => self::FRESH,
        };
    }

    /** How many pages it takes in a month at the rhythm it has now. */
    public static function pagesAMonth(StrategyWatchItem $item): int
    {
        $looks = intdiv(720 + $item->every_hours - 1, $item->every_hours);

        return $item->way === StrategyWatchItem::LAW ? 0 : $looks;
    }
}
