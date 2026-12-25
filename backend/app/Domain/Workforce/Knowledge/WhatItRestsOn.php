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

    public function __construct(private Sources $sources) {}

    /**
     * @param  list<WorkforceKnowledge>  $items
     * @return array<int, Bearings> by item
     */
    public function of(array $items, SourceAsk $ask, Sight $sight): array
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

            foreach ($those as $item) {
                $out[(int) $item->id] = match (true) {
                    $kind === self::FIGURE => new Bearings(outOfDate: ($item->source_on ?? $item->observed_on)->toDateString() < $ask->today ? Known::FIGURES_OF_THEN : null),
                    $kept !== null => self::besideKept($kept->get((int) $item->source_id), $ask->today),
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
        return $now === null ? new Bearings(isGone: true) : new Bearings(outOfDate: $item->source_mark !== null && $item->source_mark !== $now->mark ? Known::MOVED_ON : null, source: $now);
    }

    private static function besideKept(?WorkforceKnowledge $on, string $today): Bearings
    {
        return $on === null || $on->forgotten_at !== null ? new Bearings(isGone: true)
            : new Bearings(outOfDate: $on->state !== WorkforceKnowledge::APPROVED || $on->isOver($today) ? Known::MOVED_ON : null);
    }
}
