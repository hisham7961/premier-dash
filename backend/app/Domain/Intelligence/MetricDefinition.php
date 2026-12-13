<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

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
     * @param  Closure(Metric, array<string, mixed>): Metric|null  $stateResolver  Downgrades a figure to
     *                                                                             estimated or unavailable based on its companions.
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
        public readonly ?array $ratio = null,
        public readonly ?Closure $stateResolver = null,
        public readonly ?array $dimensions = null,
        public readonly string $group = 'sales',
        public readonly bool $respondsToTaxSwitch = false,
        public readonly string $taxBasis = 'none',
        public readonly bool $sortable = true,
        public readonly bool $higherIsBetter = true,
        public readonly ?string $drilldown = null,
        public readonly ?string $unit = null,
    ) {}

    public function isMoney(): bool
    {
        return $this->valueType === ValueType::MONEY;
    }

    public function isRatio(): bool
    {
        return $this->aggregation === Aggregation::RATIO;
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
            'dimensions' => $this->supportedDimensions(),
            'sortable' => $this->sortable,
            'higher_is_better' => $this->higherIsBetter,
            'drilldown' => $this->drilldown,
            'totals_by_sum' => Aggregation::totalsBySum($this->aggregation),
        ];
    }
}
