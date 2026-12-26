<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use Closure;
use JsonSerializable;

/**
 * The complete contract of one figure.
 *
 * Everything that consumes a number — dashboard, statistics, reports, exports, the AI tools —
 * reads it from here. A metric that is not in this registry does not exist in the product, and a
 * metric that is here is computed exactly one way, which is what keeps the same question from
 * getting two different answers in two different places.
 *
 * Every field the brief requires of a metric is a property: identifier, both labels, description,
 * data source, calculation, data type, unit, currency behaviour, tax behaviour, supported
 * dimensions, date basis, permission, availability, aggregation class, sorting and drilldown.
 */
final class MetricDefinition implements JsonSerializable
{
    /**
     * @param  string  $expression  SQL aggregate over the fact source's aliases. Written in this file
     *                              only; never built from request input.
     * @param  array<string, string>  $companions  Extra aggregates fetched alongside, used to decide the
     *                                             metric's state and to fill its meta — coverage of recorded cost, the number of
     *                                             distinct units of measure, and so on.
     * @param  list<array{alias: string, sql: string}>  $joins  Joins this metric needs for its own
     *                                                          expressions, deduplicated against the dimensions' joins by alias.
     * @param  array{numerator: string, denominator: string, scale?: int}|null  $ratio  For RATIO metrics:
     *                                                                                  the two metrics it is recomputed from. A ratio is never summed and never averaged.
     * @param  array{minuend: string, subtrahend: string}|null  $difference  For a figure that is one
     *                                                                       metric less another. It is still additive — its rows do add to its total — but it is
     *                                                                       subtracted from the two converted figures at every level rather than summed in SQL,
     *                                                                       so the three always reconcile. Computed in SQL it would round its own conversion
     *                                                                       once while its components round theirs twice, and a reader subtracting the two
     *                                                                       columns shown beside it would land a thousandth away from the answer printed.
     * @param  Closure(Metric, array<string, mixed>, MetricContext): Metric|null  $stateResolver  Downgrades a
     *                                                                                            figure to estimated or unavailable based on its companions, and on the
     *                                                                                            request's own scope where the fact rows cannot settle the question —
     *                                                                                            an empty subscription count looks the same whether this Odoo records
     *                                                                                            subscriptions or has no subscription model at all, and only the
     *                                                                                            connection knows which. A resolver with no use for the scope declares
     *                                                                                            two parameters and never sees the third.
     * @param  bool  $nullableMeasure  This metric's availability requirement: whether the column it
     *                                 measures is nullable in the mirror. `SUM` answers null both when nothing matched and
     *                                 when everything that matched was itself null, and only the metric knows which of the
     *                                 two its own null means. True here — stock valuation Odoo never exposed — makes a null
     *                                 sum over rows that exist mean "held, but not measured", so the engine reports it
     *                                 unavailable instead of as a figure of nothing. False, the default, means the column
     *                                 is NOT NULL, so a null sum can only be the absence of a matching row: a true zero.
     *                                 It is never set for a metric that is merely filtered — a `FILTER` that matched no row
     *                                 is exactly the clean month whose honest answer is zero.
     * @param  list<string>|null  $dimensions  Dimensions this metric may be cut by; null means every
     *                                         dimension its fact source supports.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $labelAr,
        public readonly string $description,
        public readonly string $descriptionAr,
        public readonly string $source,
        public readonly string $valueType,
        public readonly string $aggregation,
        public readonly string $permission,
        public readonly string $expression = '',
        public readonly array $companions = [],
        public readonly array $joins = [],
        /**
         * numerator, denominator, and optionally scale.
         *
         * `scale` multiplies the numerator before the division: 100 turns a share into a
         * percentage. {@see self::SCALE_DAYS} is the one scale that is not a constant — it
         * resolves to the length of the reporting period in days, which is what turns a stock
         * balance over a period's consumption into a number of days of cover.
         *
         * @var array{numerator: string, denominator: string, scale?: int|string}|null
         */
        public readonly ?array $ratio = null,
        public readonly ?array $difference = null,
        public readonly ?Closure $stateResolver = null,
        public readonly bool $nullableMeasure = false,
        public readonly ?array $dimensions = null,
        public readonly string $group = 'sales',
        public readonly bool $respondsToTaxSwitch = false,
        /**
         * Which side of tax this figure is already on, whatever the switch is set to.
         *
         * `net` excludes tax, `gross` includes it, `tax` is the recorded tax alone, and
         * `none` means tax does not enter the figure at all — a quantity ratio, or stock
         * valued at cost. It is not the same question as `$respondsToTaxSwitch`: only
         * `revenue` and `invoiced_total` have a gross sibling to switch to, but every money
         * figure sits on one side of tax and the reader is entitled to know which. An
         * average order value stays net while revenue beside it turns gross, and without
         * this the two read as one basis.
         */
        public readonly string $taxBasis = 'none',
        public readonly bool $sortable = true,
        public readonly bool $higherIsBetter = true,
        public readonly ?string $drilldown = null,
        public readonly ?string $unit = null,
        /**
         * What else it takes to read it: the cost of what a shop sold is behind the shops and behind profit.
         *
         * @var list<string>
         */
        public readonly array $alsoNeeds = [],
    ) {}

    /** @return non-empty-list<string> every permission this figure stands behind, each with what it brings along */
    public function needs(): array
    {
        return [$this->permission, ...$this->alsoNeeds];
    }

    public function isMoney(): bool
    {
        return $this->valueType === ValueType::MONEY;
    }

    /**
     * A ratio scale meaning "the number of days in the reporting period".
     *
     * Stock coverage is the only figure in this registry that needs the period's own length
     * inside its arithmetic: a balance divided by a period's consumption is a fraction of a
     * period, and multiplying by the period's days is what makes it a number of days. Written as
     * a named scale rather than resolved in SQL because the components are already computed and
     * converted, and a second expression reading the range would be a second definition of it.
     */
    public const SCALE_DAYS = 'days_in_range';

    public function isRatio(): bool
    {
        return $this->aggregation === Aggregation::RATIO;
    }

    /** Whether this figure is recomputed from other figures rather than read from the records. */
    public function isDerived(): bool
    {
        return $this->isRatio() || $this->difference !== null;
    }

    /**
     * The metrics this one is recomputed from, if any.
     *
     * @return list<string>
     */
    public function componentIds(): array
    {
        if ($this->ratio !== null) {
            return [$this->ratio['numerator'], $this->ratio['denominator']];
        }

        if ($this->difference !== null) {
            return [$this->difference['minuend'], $this->difference['subtrahend']];
        }

        return [];
    }

    public function dateBasis(): string
    {
        return FactSource::dateBasis($this->source);
    }

    /** Whether this metric may be cut by the given dimension. */
    public function supportsDimension(string $dimension): bool
    {
        if (! DimensionRegistry::has($dimension)) {
            return false;
        }

        if (! DimensionRegistry::get($dimension)->supports($this->source)) {
            return false;
        }

        return $this->dimensions === null || in_array($dimension, $this->dimensions, true);
    }

    /** @return list<string> */
    public function supportedDimensions(): array
    {
        return array_values(array_filter(
            DimensionRegistry::forSource($this->source),
            fn (string $id): bool => $this->supportsDimension($id),
        ));
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $source = FactSource::describe($this->source);

        return [
            'id' => $this->id,
            'label' => $this->label,
            'label_ar' => $this->labelAr,
            'description' => $this->description,
            'description_ar' => $this->descriptionAr,
            'group' => $this->group,
            'source' => $this->source,
            'source_description' => $source['en'],
            'source_description_ar' => $source['ar'],
            'value_type' => $this->valueType,
            'aggregation' => $this->aggregation,
            'unit' => $this->unit,
            'currency_behaviour' => $this->isMoney() ? 'converted_at_transaction_date' : 'not_applicable',
            'tax_basis' => $this->taxBasis,
            'responds_to_tax_switch' => $this->respondsToTaxSwitch,
            'date_basis' => $this->dateBasis(),
            'permission' => $this->permission,
            ...($this->alsoNeeds === [] ? [] : ['also_needs' => $this->alsoNeeds]),
            'nullable_measure' => $this->nullableMeasure,
            'dimensions' => $this->supportedDimensions(),
            'sortable' => $this->sortable,
            'higher_is_better' => $this->higherIsBetter,
            'drilldown' => $this->drilldown,
            /*
             * V3 §20: a figure that cannot be opened into a list of records must explain how it
             * was derived instead. Every derived figure in this registry is derived the same two
             * ways — a ratio of two metrics or the difference of two — so the sentence is BUILT
             * from the components rather than written beside them. A hand-written one would be a
             * second statement of the same arithmetic, and the two would part company the first
             * time a numerator was renamed.
             *
             * Null for a figure that traces to records; `DerivationCoverageTest` holds the two
             * together, so a metric can have a drilldown or a derivation and never neither.
             */
            'derivation' => $this->derivation()['en'],
            'derivation_ar' => $this->derivation()['ar'],
            'totals_by_sum' => Aggregation::totalsBySum($this->aggregation),
        ];
    }

    /**
     * How a derived figure was arrived at, in both languages, or nulls where it was not derived.
     *
     * @return array{en: ?string, ar: ?string}
     */
    public function derivation(): array
    {
        if ($this->ratio !== null) {
            $numerator = self::labelsOf($this->ratio['numerator']);
            $denominator = self::labelsOf($this->ratio['denominator']);
            $scale = $this->ratio['scale'] ?? 1;

            // The three scales, each a different sentence rather than a multiplier a reader has to
            // interpret. `SCALE_DAYS` is the only one that is not a constant: it is the reporting
            // period's own length, which is what turns a balance over a period's consumption into
            // a number of days.
            [$suffix, $suffixAr] = match (true) {
                $scale === self::SCALE_DAYS => [
                    ', multiplied by the number of days in the period',
                    '، مضروباً في عدد أيام الفترة',
                ],
                $scale === 100 => [', as a percentage', '، كنسبة مئوية'],
                default => ['', ''],
            };

            return [
                'en' => "{$numerator['en']} divided by {$denominator['en']}{$suffix}.",
                'ar' => "{$numerator['ar']} مقسوماً على {$denominator['ar']}{$suffixAr}.",
            ];
        }

        if ($this->difference !== null) {
            $minuend = self::labelsOf($this->difference['minuend']);
            $subtrahend = self::labelsOf($this->difference['subtrahend']);

            return [
                'en' => "{$minuend['en']} less {$subtrahend['en']}.",
                'ar' => "{$minuend['ar']} ناقص {$subtrahend['ar']}.",
            ];
        }

        return ['en' => null, 'ar' => null];
    }

    /**
     * One component's own labels, or its id where the registry does not hold it.
     *
     * The fallback is the id rather than an exception, because this is called while serialising a
     * catalogue: a component that has been renamed out from under a ratio should show up as a
     * sentence naming an id — visibly wrong, in the response, where someone will see it — and not
     * as a 500 on the screen that lists every figure.
     *
     * @return array{en: string, ar: string}
     */
    private static function labelsOf(string $id): array
    {
        $component = MetricRegistry::all()[$id] ?? null;

        return $component === null
            ? ['en' => $id, 'ar' => $id]
            : ['en' => $component->label, 'ar' => $component->labelAr];
    }
}
