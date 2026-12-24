<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Figures;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\MetricRegistry;
use JsonSerializable;

/**
 * One figure of one company over a span of days, with what its reader has to hold for it.
 *
 * The books of a company in two Odoo accounts are read apart: then `parts` has one figure for each, by
 * the name of the account's company, and `metric` is the total only where an engine gives one.
 */
final readonly class Figure implements JsonSerializable
{
    /**
     * @param  string  $id  of the registry of metrics
     * @param  list<int>  $companyIds  the companies in Odoo it was read from, none for books kept here
     * @param  list<string>  $needs  permissions
     * @param  list<array{company_id: int, name: string, metric: Metric}>  $parts
     */
    public function __construct(
        public string $id,
        public Metric $metric,
        public DateRange $days,
        public array $companyIds = [],
        public array $needs = [],
        public array $parts = [],
    ) {}

    /** Which arithmetic it came from, for whoever wants to know later why the same days say something else. */
    public static function engine(): string
    {
        return MetricRegistry::version();
    }

    /** What it was when something was concluded from it. */
    public function digest(): string
    {
        return hash('sha256', json_encode([
            $this->id, $this->metric->toKept(), $this->days->key(), $this->companyIds,
            array_map(static fn (array $one): array => [$one['company_id'], $one['metric']->toKept()], $this->parts),
        ], JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'metric' => $this->metric, 'days' => $this->days, 'parts' => $this->parts];
    }
}
