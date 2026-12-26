<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Legal\EntityBooks;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Models\LegalEntity;

/** What figures of one company come to now, worked out by the one engine. Who may see them is asked where they are shown. */
final readonly class FigureNow
{
    public function __construct(private QueryEngine $engine) {}

    /** What a company reckons in where nobody asked for another. */
    public static function currencyOf(LegalEntity $company): string
    {
        return EntityBooks::currencyFor($company, EntityBooks::verifiedCompanies($company)) ?? (string) config('premier.default_reporting_currency', 'KWD');
    }

    /**
     * @param  non-empty-list<string>  $figures
     * @return array<string, Metric>
     */
    public function of(int $company, array $figures, string $from, string $to, string $currency): array
    {
        return $this->run($company, ['metrics' => $figures], $from, $to, $currency)->totals;
    }

    /** @param  array<string, mixed>  $query */
    public function run(int $company, array $query, string $from, string $to, string $currency): QueryResult
    {
        $days = DateRange::of($from, $to, 'custom');

        // On nobody's behalf: whoever is shown a figure is asked for their rights where it is shown.
        return app(InsideOneCompany::class)->run($company, function () use ($query, $days, $currency): QueryResult {
            $context = MetricContext::from(app(CompanyContext::class), $days, $currency);

            return $this->engine->run(AnalyticsQuery::asked($query, null, $context), $context);
        });
    }
}
