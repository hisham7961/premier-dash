<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Watching;

use App\Domain\Research\PageRead;
use App\Models\StrategyWatchItem;

/**
 * How often something is looked at. Half as long after a change, half as long again after none, so that what moves is
 * seen soon and what stands still costs little. An hour a person asked for stays as it was asked.
 */
final class Rhythm
{
    private const LEAST = 6;

    private const MOST = 720;

    private const MOST_WHERE_URGENT = 168;

    private const LEAST_WHERE_NOT = 72;

    /** Nobody of the company has said yet that it matters. */
    private const SUGGESTED = 168;

    private const BEGINS_WITH = [
        'price' => 24, 'product' => 24, 'channel' => 24, 'brand' => 48, 'word' => 48, 'competitor' => 72, 'site' => 72, 'opportunity' => 72,
        'supplier' => 168, 'partner' => 168, 'category' => 168, 'market' => 168, 'law' => 24,
    ];

    public static function first(string $kind, ?int $asked = null, bool $isSuggested = false): int
    {
        return $asked ?? ($isSuggested ? self::SUGGESTED : self::BEGINS_WITH[$kind]);
    }

    public static function after(StrategyWatchItem $item, bool $changed, string $priority): int
    {
        if ($item->asked_hours !== null) {
            return $item->asked_hours;
        }

        if ($item->state === StrategyWatchItem::SUGGESTED) {
            return self::SUGGESTED;
        }

        $next = $changed ? intdiv($item->every_hours, 2) : intdiv($item->every_hours * 3, 2);

        return max($priority === 'low' ? self::LEAST_WHERE_NOT : self::LEAST, min($priority === 'high' ? self::MOST_WHERE_URGENT : self::MOST, $next));
    }

    /** Somebody who keeps saying no is asked less and less. What failed by accident is tried again soon. */
    public static function hoursAfterNoAnswer(StrategyWatchItem $item, string $state, int $failures): int
    {
        $hours = in_array($state, [PageRead::FAILED, 'over_budget'], true) ? min(6 * (2 ** min($failures - 1, 5)), self::MOST_WHERE_URGENT) : $item->every_hours * min($failures + 1, 4);

        return min(max($hours, self::LEAST), self::MOST);
    }
}
