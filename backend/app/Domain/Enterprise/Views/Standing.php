<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views;

use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Leads;

/**
 * How an answer stands, where the view does not say: the worst thing that has to be known before it is believed.
 *
 * Never connected, something missing, too old, and nothing there are four things. An answer that rests on no source at
 * all is ready or empty.
 */
final class Standing
{
    /** The states of a source that take something away from the answer. */
    private const NOT_ALL = [Covered::PARTIAL, Covered::UNAVAILABLE, Covered::CONFLICTING];

    /** What a block holds its things in, by its kind. */
    private const HOLDS = [
        'figures' => 'tiles', 'bars' => 'bars', 'shares' => 'parts', 'funnel' => 'stages', 'table' => 'rows', 'cohorts' => 'rows', 'points' => 'points',
        'paths' => 'activities', 'beside' => 'things', 'timeline' => 'entries', 'said' => 'sentences', 'trust' => 'sources', 'course' => 'steps', 'steps' => 'steps',
    ];

    public static function of(Answer $answer): string
    {
        $states = array_map(static fn (Covered $one): string => $one->state, $answer->coverage);

        return match (true) {
            $states !== [] && array_all($states, static fn (string $one): bool => $one === Covered::UNAVAILABLE) => Answer::UNAVAILABLE,
            $answer->isHarmed, array_intersect($states, self::NOT_ALL) !== [] => Answer::PARTIAL,
            in_array(Covered::STALE, $states, true) => Answer::STALE,
            $answer->withheld === [] && array_all($answer->blocks, self::holdsNothing(...)) => Answer::EMPTY,
            default => Answer::READY,
        };
    }

    /**
     * The same as `holdsNothing` of the web. Findings are not among them: that nothing is open is an answer. A way on
     * to another page is none.
     */
    public static function holdsNothing(Block $block): bool
    {
        $in = self::HOLDS[$block->kind()] ?? null;

        return $block instanceof Leads || ($in !== null && ($block->jsonSerialize()[$in] ?? []) === []);
    }
}
