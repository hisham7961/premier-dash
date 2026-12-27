<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Intelligence\MetricRegistry;

/** Figures of the registry for a ground, each with the rights it rests on. One the reader may not see is told as withheld. */
final readonly class FiguresOfTheGround
{
    public AdFigures $figures;

    public function __construct(private Asked $ask)
    {
        $this->figures = AdFigures::within(MetricContext::from(app(CompanyContext::class), $ask->days, $ask->currency), $ask->reader);
    }

    /** The same for one of the companies in view. */
    public function ofCompany(int $company): AdFigures
    {
        return $this->figures->ofCompanies([$company]);
    }

    /**
     * @param  list<string>  $metrics
     * @param  array<string, list<scalar>>  $filters
     * @return array<string, Metric>
     */
    public function totals(array $metrics, array $filters = [], ?AdFigures $of = null): array
    {
        $open = MetricRegistry::readableBy($this->ask->reader, $metrics);

        return [...array_fill_keys($metrics, Metric::unavailable(Unavailable::NOT_PERMITTED)), ...($open === [] ? [] : ($of ?? $this->figures)->totals($open, $filters))];
    }

    /** @return list<string> */
    public static function needsOf(string ...$metrics): array
    {
        $needs = [];

        foreach ($metrics as $metric) {
            foreach ([$metric, ...MetricRegistry::componentsOf($metric)] as $one) {
                $needs = [...$needs, ...MetricRegistry::get($one)->needs()];
            }
        }

        return array_values(array_unique($needs));
    }

    public function present(Metric $figure, string $unit, string ...$metrics): Present
    {
        return Present::of($figure, $unit, $this->ask->days, ...self::needsOf(...$metrics));
    }
}
