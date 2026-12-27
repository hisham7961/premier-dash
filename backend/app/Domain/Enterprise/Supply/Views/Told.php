<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Views;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Supply\Rates;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Delta;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Strategy\Said;

/** Figures the register has already, shown on a page of supply by their own names, beside the days before. */
final readonly class Told
{
    private const UNITS = ['parcel_first_try_rate' => Unit::PERCENT, 'parcel_return_rate' => Unit::PERCENT, 'parcel_delivery_rate' => Unit::PERCENT, 'average_parcel_days' => Unit::DAYS];

    public function __construct(private QueryEngine $engine, private Rates $rates) {}

    /**
     * @param  list<string>  $figures  those the reader may not see are left out
     * @param  array<string, list<scalar>>  $filters
     * @return list<Tile>
     */
    public function tiles(Ask $ask, array $figures, array $filters = []): array
    {
        $figures = array_values(MetricRegistry::readableBy($ask->reader, $figures));

        if ($figures === []) {
            return [];
        }

        $now = $this->totals($ask, $figures, $filters, $ask->days);
        $was = $ask->against === null ? null : $this->totals($ask, $figures, $filters, $ask->against);

        return array_map(static function (string $one) use ($now, $was): Tile {
            $its = MetricRegistry::get($one);
            [$is, $before] = [$now[$one] ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE), $was[$one] ?? null];
            $isPercent = (self::UNITS[$one] ?? null) === Unit::PERCENT;
            $delta = $before === null ? null : Delta::between($is, $before, $its);
            $by = $isPercent ? $delta?->points : $delta?->percent;

            return new Tile($one, Said::of('enterprise_supply.as_told', ['words' => ['en' => $its->label, 'ar' => $its->labelAr]]), self::shown($one, $is), $before === null ? null : self::shown($one, $before),
                $by === null || ! $by->isAvailable() ? $by : Unit::on($by, $isPercent ? Unit::POINTS : Unit::PERCENT), $its->higherIsBetter);
        }, $figures);
    }

    private static function shown(string $figure, Metric $value): Metric
    {
        return isset(self::UNITS[$figure]) && $value->isAvailable() ? Unit::on($value, self::UNITS[$figure]) : $value;
    }

    /**
     * @param  list<string>  $figures
     * @param  array<string, list<scalar>>  $filters
     * @return array<string, Metric>
     */
    private function totals(Ask $ask, array $figures, array $filters, DateRange $days): array
    {
        $context = MetricContext::from(app(CompanyContext::class), $days, $ask->currency ?? $this->rates->ownOf($ask->companies[0]));

        return $this->engine->run(AnalyticsQuery::asked(['metrics' => $figures, ...($filters === [] ? [] : ['filters' => $filters])], $ask->reader, $context), $context)->totals;
    }
}
