<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use Brick\Math\BigDecimal;

/**
 * Whether a quantity is a quantity, and in what.
 *
 * Odoo records the unit on the document *line*, so one period's "quantity sold" can be a mix of
 * pieces, dozens, boxes and kilograms. Inside one unit category Odoo publishes the ratio and a
 * conversion is exact; across categories there is no such number, and a sum of pieces and
 * kilograms is a fabricated figure with a plausible shape. §9 of the master prompt is explicit:
 * "Convert only compatible units using verified conversion factors. Do not present incompatible
 * quantities as a meaningful combined piece count."
 *
 * Both readers of quantity — the Business Intelligence engine's quantity metrics and the home
 * dashboard's own `units_sold` KPI — make that decision here, once, so the two surfaces cannot
 * answer the same question differently. The conversion is never this application's arithmetic:
 * it multiplies by `units_of_measure.factor_inv`, which is Odoo's own ratio, copied unchanged.
 *
 * Five cases, and they are genuinely different answers:
 *
 *  1. **The mirror knows no units at all** — `uom.uom` has never synced, or this Odoo does not
 *     expose the line's unit. The sum is shown exactly as before, with nothing claimed about
 *     what it counts. This is what every installation looked like before V2.1.
 *  2. **One unit** — the sum is that unit's own, named in the metric's meta. Nothing is
 *     converted, because there is nothing to convert: a hundred dozen is reported as a hundred,
 *     in dozens, which is what the owner's own screen in Odoo says.
 *  3. **Several units in one category** — converted with Odoo's ratio and reported in the
 *     category's reference unit. Twelve pieces and one dozen are twenty-four pieces, not
 *     thirteen of anything.
 *  4. **More than one category** — unavailable. The detail names the units it refused to mix.
 *  5. **Partly unknown** — some lines carry a usable unit and some do not. The lines that do are
 *     brought to one unit where they are in several, the rest are added as recorded, and the sum
 *     is badged as an estimate that says how many lines it could not place.
 *
 * That is one figure on its own. A figure that stands beside others is told in the unit of the
 * whole answer ({@see AnswerUnits}) or in the one its product is kept in ({@see ProductUnit}); the
 * caller hands either in as the companion {@see AnswerUnits::INTO}.
 */
final class UnitBasis
{
    /** The joined unit row, as every caller aliases it. */
    public const ALIAS = 'dim_uom';

    /**
     * The SQL that turns a line's own unit into the category's reference unit.
     *
     * Odoo holds one of the ratio's two halves exactly and computes the other: for a unit bigger
     * than the reference the owner types `factor_inv` (a dozen is 12) and `factor` is derived;
     * for a smaller one it is the other way round. Multiplying by `factor_inv` where there is
     * one keeps the arithmetic exact — dividing by a `factor` truncated to twelve decimal places
     * turns one dozen into 12.000000000048 pieces, and a quantity is not a figure to approximate.
     */
    public static function toReference(string $alias = self::ALIAS): string
    {
        return "(case when {$alias}.factor_inv is not null and {$alias}.factor_inv > 0 "
            ."then {$alias}.factor_inv else 1 / {$alias}.factor end)";
    }

    /**
     * The set of units a row converts within, under either of Odoo's schemes.
     *
     * `unit_group` is `category:<id>` for a unit from Odoo 18 or earlier and `reference:<root>`
     * for one from 19.0, where categories no longer exist and units convert inside the tree
     * of their root unit. A row written before the column existed falls back to its category.
     *
     * Odoo's number of a set is another set in the next account, so the account is part of it.
     * Whether two sets of two accounts are the same kind of quantity is for {@see UnitKinds}.
     */
    public static function group(string $alias = self::ALIAS): string
    {
        return "({$alias}.odoo_connection_id || ':' || coalesce({$alias}.unit_group, 'category:' || {$alias}.category_odoo_id))";
    }

    /**
     * Whether the joined unit row can be converted at all.
     *
     * A unit with no category is not convertible whatever ratio it carries: the ratio says how
     * many of the category's reference unit it holds, and without the category there is no
     * reference unit for it to be a ratio of.
     */
    public static function usable(string $alias = self::ALIAS): string
    {
        $group = self::group($alias);

        return "{$alias}.id is not null and {$group} is not null and ("
            ."({$alias}.factor_inv is not null and {$alias}.factor_inv > 0) "
            ."or ({$alias}.factor is not null and {$alias}.factor > 0))";
    }

    /**
     * The aggregates `decide()` needs, keyed by the name it reads them back under.
     *
     * @param  string  $quantity  the caller's own quantity expression, so the converted figure is
     *                            the same arithmetic as the raw one and not an approximation
     * @param  string  $rows  the caller's own row predicate, so a metric reading only credit
     *                        notes does not count an unrelated line's missing unit against itself
     * @return array<string, string>
     */
    public static function columns(string $quantity, string $rows = 'true', string $alias = self::ALIAS): array
    {
        $usable = self::usable($alias);
        $toReference = self::toReference($alias);

        return [
            // Three DISTINCT aggregates, and they were measured against one: replacing the two
            // counts with min()/max() of the category id, which needs no sort per group, made
            // `report: sales by product` 8% SLOWER on this host across two 21-run passes
            // (p50 2,308 ms against 2,486 ms). The exact counts are kept because they are exact
            // and because the cheaper-looking form was not cheaper. Distinct units are counted by
            // identity, not by name: two categories can both call a unit "Unit" and they still do
            // not convert into each other. By our own identity, because Odoo's number of a unit is
            // another unit in the next account.
            'uom_count' => "COUNT(DISTINCT {$alias}.id) FILTER (WHERE {$rows})",
            'uom_groups' => 'string_agg(DISTINCT '.self::group($alias).", '|') FILTER (WHERE {$rows})",
            'uom_units' => "string_agg(DISTINCT {$alias}.name, '|') FILTER (WHERE {$rows})",
            // The category's reference unit, which is what a converted total is counted in.
            'uom_reference' => "max(coalesce({$alias}.reference_name, {$alias}.name)) FILTER (WHERE {$rows})",
            'uom_rows' => "COUNT(*) FILTER (WHERE {$rows})",
            'uom_unknown_rows' => "COUNT(*) FILTER (WHERE ({$rows}) and not ({$usable}))",
            // The same quantity in the category's reference unit. Null when nothing in the
            // bucket could be converted.
            'uom_converted' => "SUM(({$quantity}) * {$toReference}) FILTER (WHERE ({$rows}) and {$usable})",
            // And what no ratio can be found for, as it was recorded.
            'uom_unplaced' => "SUM({$quantity}) FILTER (WHERE ({$rows}) and not ({$usable}))",
        ];
    }

    /**
     * The kinds of quantity the lines of a figure are of. More than one cannot be added.
     *
     * @param  array<string, mixed>  $companions
     * @return list<string>
     */
    public static function kinds(array $companions): array
    {
        $groups = (string) ($companions['uom_groups'] ?? '');

        return $groups === '' ? [] : app(UnitKinds::class)->of(explode('|', $groups));
    }

    /**
     * Apply the five cases to a figure already summed, given the aggregates above.
     *
     * @param  array<string, mixed>  $companions
     */
    public static function decide(Metric $metric, array $companions): Metric
    {
        if (! $metric->isAvailable()) {
            return $metric;
        }

        $count = (int) ($companions['uom_count'] ?? 0);
        $kinds = self::kinds($companions);
        $rows = (int) ($companions['uom_rows'] ?? 0);
        $unknown = (int) ($companions['uom_unknown_rows'] ?? 0);
        $converted = $companions['uom_converted'] ?? null;
        $units = array_values(array_filter(explode('|', (string) ($companions['uom_units'] ?? ''))));

        // 1. Nothing known.
        if ($count === 0) {
            return $rows > 0
                ? $metric->withMeta(['units_unknown' => true])
                : $metric;
        }

        $into = $companions[AnswerUnits::INTO] ?? null;

        // 4. Units that do not convert. Checked before the partial case: a sum across categories
        //    is wrong whether or not every line was placed.
        if (count($kinds) > 1) {
            return self::notOneUnit($metric, self::named($units, $companions), ['unit_categories' => count($kinds)]);
        }

        // Nor into the unit of the product, where that one belongs to another category.
        if ($into instanceof ProductUnit && $converted !== null && $kinds !== app(UnitKinds::class)->of([$into->group])) {
            return self::notOneUnit($metric, array_values(array_unique([...$units, $into->name])), ['unit_categories' => 2]);
        }

        $told = self::told($metric, $companions, $into);

        // 2 and 3. Every line placed: in its own unit, or converted.
        if ($unknown === 0) {
            return $told;
        }

        // 5. Partly placed.
        $placed = max($rows - $unknown, 0);
        $in = (array) $told->meta['units'];

        return Metric::estimated(
            $told->value,
            "Adds quantities from {$rows} lines, of which {$unknown} carry no unit this mirror can convert. The {$placed} that do are in ".implode(', ', $in).'; the rest are added as recorded.',
            [...$told->meta, 'mixed_units' => true, 'lines_without_unit' => $unknown],
            "يجمع كميات من {$rows} بنداً، منها {$unknown} بلا وحدة قياس يمكن لهذه النسخة تحويلها. البنود الـ{$placed} الباقية بوحدة ".implode('، ', $in).'، وما عداها يُجمع كما هو مسجَّل.',
        );
    }

    /**
     * The figure in the unit it is to be told in, over the lines that carry one.
     *
     * @param  array<string, mixed>  $companions
     */
    private static function told(Metric $metric, array $companions, mixed $into): Metric
    {
        $units = array_values(array_filter(explode('|', (string) ($companions['uom_units'] ?? ''))));
        $reference = $companions['uom_reference'] ?? null;
        $converted = $companions['uom_converted'] ?? null;
        $one = (int) ($companions['uom_count'] ?? 0) === 1;
        $target = $into instanceof ProductUnit ? $into->name : $reference;

        if ($converted === null || $target === null || ($into === null && $one)) {
            return $metric->withMeta(['units' => $units]);
        }

        $placed = BigDecimal::of((string) $converted);

        if ($into instanceof ProductUnit) {
            $placed = $into->fromReference($placed);
        }

        $sum = $placed->plus(BigDecimal::of((string) ($companions['uom_unplaced'] ?? '0')));

        // It was in that unit all along, so nothing was converted and nothing says it was.
        if ($units === [(string) $target] && $metric->value instanceof BigDecimal && $sum->isEqualTo($metric->value)) {
            return $metric->withMeta(['units' => $units]);
        }

        return Metric::ok(BigDecimal::of(self::trim((string) $sum)), [
            ...$metric->meta,
            'units' => [(string) $target],
            'converted_from' => $units,
            'converted_to' => (string) $target,
        ]);
    }

    /**
     * The units a refusal names. Two accounts can call two things by one name, and "Unit" that does
     * not go with "Unit" is not a reason: there the reference units are named beside them.
     *
     * @param  list<string>  $units
     * @param  array<string, mixed>  $companions
     * @return list<string>
     */
    private static function named(array $units, array $companions): array
    {
        return count($units) > 1 ? $units : array_values(array_unique([...$units, (string) ($companions['uom_reference'] ?? '')]));
    }

    /**
     * @param  list<string>  $units
     * @param  array<string, mixed>  $meta
     */
    private static function notOneUnit(Metric $metric, array $units, array $meta): Metric
    {
        return Metric::unavailable(
            Unavailable::UNITS_DO_NOT_CONVERT,
            implode(', ', $units),
            [...$metric->meta, 'units' => $units, ...$meta],
            implode('، ', $units),
        );
    }

    /**
     * A quantity without the trailing zeros its column's scale printed.
     *
     * `inventory_balances.quantity` is `numeric(20,6)`, so PostgreSQL hands back thirty boxes as
     * `30.000000`. The figure is the same either way, but the string reaches a screen and an
     * export, and "30" is what the owner's own Odoo says. Trimming belongs here rather than in each
     * caller because this class is where a converted quantity is built.
     */
    public static function trim(string $decimal): string
    {
        if (! str_contains($decimal, '.')) {
            return $decimal;
        }

        $trimmed = rtrim(rtrim($decimal, '0'), '.');

        return $trimmed === '' || $trimmed === '-' ? '0' : $trimmed;
    }
}
