<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Domain\Analytics\Support\BusinessTime;
use Carbon\CarbonImmutable;

/**
 * SQL for how goods stand with somebody now: for each store of each source, the day whose count holds.
 *
 * A source that is read whole names every store on that day, so a store it names no more has been empty since. One that is
 * brought by hand speaks for the stores it names, a file for this one and a file for that one, and each stands with its own
 * last count. Whoever left the second kind to the last day of the source lost whole stores without a word; whoever left the
 * first kind to the last day of the store kept goods that are long gone.
 *
 * It is one question for all stores. Asked beside every row instead, it reads all that was ever counted once for each of
 * them, which for three months of eight articles in two stores took twenty seconds. So the answer is worked out once and
 * kept: of a table that was filled a moment ago the engine does not know yet how large it is, and would ask again and again.
 */
final class LastCounted
{
    /**
     * @param  string|list<int>  $companies  their numbers, or SQL for the number of one
     * @param  array<int, string>  $wholeOn  by source: the day it was last read whole on. What came after it is a reading that did not end.
     * @return string rows of `legal_entity_id`, `connect_source_id`, `place_key` and `on_day`
     */
    public static function sql(string|array $companies, array $wholeOn = []): string
    {
        $of = is_string($companies) ? "= {$companies}" : 'in ('.implode(', ', array_map(intval(...), [...$companies, 0])).')';
        $day = 'max(on_day)';

        if ($wholeOn !== []) {
            $whole = '(case connect_source_id '.implode(' ', array_map(static fn (int $source, string $on): string => "when {$source} then date '".CarbonImmutable::parse($on)->toDateString()."'", array_keys($wholeOn), $wholeOn)).' end)';
            $its = 'partition by legal_entity_id, connect_source_id';
            // Where every count is younger than the last whole reading there is nothing better than the last of them.
            $day = 'case when connect_source_id in ('.implode(', ', array_keys($wholeOn)).") then coalesce(max(max(on_day) filter (where on_day <= {$whole})) over ({$its}), max(max(on_day)) over ({$its})) else max(on_day) end";
        }

        return "with last_counted as materialized (select legal_entity_id, connect_source_id, place_key, {$day} as on_day from fabric_stock where legal_entity_id {$of} and gone_at is null and on_day <= date '".BusinessTime::today()->toDateString()."' group by legal_entity_id, connect_source_id, place_key)
            select legal_entity_id, connect_source_id, place_key, on_day from last_counted";
    }

    /**
     * SQL: whether a row `f` of `fabric_stock` belongs to the count that holds.
     *
     * @param  string|list<int>  $companies
     * @param  array<int, string>  $wholeOn
     */
    public static function holds(string|array $companies, array $wholeOn = []): string
    {
        return '(f.legal_entity_id, f.connect_source_id, f.place_key, f.on_day) in ('.self::sql($companies, $wholeOn).')';
    }
}
