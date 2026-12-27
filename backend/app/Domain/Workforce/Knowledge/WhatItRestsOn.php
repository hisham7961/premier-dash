<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

use App\Models\WorkforceKnowledge;

/** Asks the source of each kept item whether it still says so, with the rights of whoever is asking now. */
final readonly class WhatItRestsOn
{
    /** An item can rest on another one of the same office. */
    public const KNOWLEDGE = 'knowledge';

    /** A figure is read from its engine. What is kept beside one tells of the day it was read. */
    public const FIGURE = 'figure';

    /** So many items may stand one on another. What rests on more than that is told to nobody. */
    private const STEPS = 12;

    public function __construct(private Sources $sources) {}

    /**
     * What is made from an item stands no better than the item, so the question goes down to the first source.
     *
     * @param  list<WorkforceKnowledge>  $items
     * @return array<int, Bearings> by item
     */
    public function of(array $items, SourceAsk $ask, Sight $sight): array
    {
        return $this->down($items, $ask, $sight, self::STEPS);
    }

    /**
     * @param  list<WorkforceKnowledge>  $items
     * @return array<int, Bearings>
     */
    private function down(array $items, SourceAsk $ask, Sight $sight, int $steps): array
    {
        $by = [];
        $out = [];

        foreach ($items as $item) {
            $out[(int) $item->id] = new Bearings;
            $item->source_kind === null || $by[$item->source_kind][] = $item;
        }

        foreach ($by as $kind => $those) {
            $source = $this->sources->named($kind);
            $stand = $source === null ? [] : $source->stands($ask, array_values(array_unique(array_map(static fn (WorkforceKnowledge $one): string => (string) $one->source_id, $those))));
            $kept = $kind === self::KNOWLEDGE ? $sight->narrow(WorkforceKnowledge::query())->whereKey(array_map(static fn (WorkforceKnowledge $one): int => (int) $one->source_id, $those))->get()->keyBy('id') : null;
            $below = $kept === null || $steps === 0 ? [] : $this->down($kept->whereNull('forgotten_at')->values()->all(), $ask, $sight, $steps - 1);

            foreach ($those as $item) {
                $out[(int) $item->id] = match (true) {
                    $kind === self::FIGURE => new Bearings(outOfDate: ($item->source_on ?? $item->observed_on)->toDateString() < $ask->today ? Known::FIGURES_OF_THEN : null, tellsAFigure: true),
                    $kept !== null => self::besideKept($kept->get((int) $item->source_id), $below[(int) $item->source_id] ?? null, $ask->today),
                    // A kind nobody answers for is told by the permissions it names.
                    $source === null => new Bearings,
                    default => self::beside($item, $stand[(string) $item->source_id] ?? null),
                };
            }
        }

        return $out;
    }

    private static function beside(WorkforceKnowledge $item, ?AtSource $now): Bearings
    {
        return $now === null ? new Bearings(isGone: true) : new Bearings(outOfDate: ! $now->holds || ($item->source_mark !== null && $item->source_mark !== $now->mark) ? Known::MOVED_ON : null, source: $now);
    }

    private static function besideKept(?WorkforceKnowledge $on, ?Bearings $its, string $today): Bearings
    {
        return $on === null || $its === null || $its->isGone ? new Bearings(isGone: true)
            : new Bearings(outOfDate: $on->state !== WorkforceKnowledge::APPROVED || $on->isOver($today) ? Known::MOVED_ON : $its->outOfDate, tellsAFigure: $its->tellsAFigure);
    }
}
