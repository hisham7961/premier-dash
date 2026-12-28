<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Found;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Paths;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;

/**
 * How an answer stands, where the view does not say: the worst thing that has to be known before it is believed.
 *
 * Never connected, closed to the reader, something missing, too old, and nothing there are five things. An answer that
 * rests on no source at all is ready or empty. One with a part of which no figure is known is not whole, whatever its
 * sources say of themselves.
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
            ! $answer->isHarmed && $answer->withheld !== [] && array_all($answer->blocks, static fn (Block $one): bool => $one instanceof Leads) => Answer::WITHHELD,
            $answer->isHarmed, array_intersect($states, self::NOT_ALL) !== [], array_any($answer->blocks, self::knowsNoFigure(...)) => Answer::PARTIAL,
            in_array(Covered::STALE, $states, true) => Answer::STALE,
            $answer->withheld === [] && array_all($answer->blocks, self::holdsNothing(...)) => Answer::EMPTY,
            default => Answer::READY,
        };
    }

    /**
     * The same as `holdsNothing` of the web. Findings are not among them: that nothing is open is an answer. A way on
     * to another page is none, and a page of rows past the last one is no empty table.
     */
    public static function holdsNothing(Block $block): bool
    {
        $in = self::HOLDS[$block->kind()] ?? null;

        return $block instanceof Leads || ($in !== null && ($block->jsonSerialize()[$in] ?? []) === [] && ! ($block instanceof Table && $block->all > 0));
    }

    /** It is about figures and has not one of them. What happened and what was found is told in words, and a figure is only beside it. */
    private static function knowsNoFigure(Block $block): bool
    {
        if ($block instanceof Found || $block instanceof Paths) {
            return false;
        }

        $figures = self::figuresIn(get_object_vars($block));

        return $figures !== [] && ! array_any($figures, static fn (Metric $one): bool => $one->isAvailable() || $one->isRange());
    }

    /**
     * @param  array<array-key, mixed>  $held
     * @return list<Metric>
     */
    private static function figuresIn(array $held): array
    {
        return array_merge(...array_map(static fn (mixed $one): array => match (true) {
            $one instanceof Metric => [$one],
            // What it was before does not say what it is.
            $one instanceof Tile => [$one->value],
            is_array($one) => self::figuresIn($one),
            default => [],
        }, array_values($held)));
    }
}
