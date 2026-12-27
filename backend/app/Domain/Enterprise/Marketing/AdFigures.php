<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Legal\EntityBooks;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * The one way the pages of marketing ask for a figure: the engine and its registry, for the companies in view and in one
 * currency. What a page shows beside it is taken together by {@see Pooled} and by nothing else.
 */
final readonly class AdFigures
{
    private function __construct(private MetricContext $context, private ?User $reader) {}

    public static function for(Ask $ask, ?string $currency = null): self
    {
        return new self(MetricContext::from(app(CompanyContext::class), $ask->days, $currency ?? self::currencyOf($ask)), $ask->reader);
    }

    /** For a guardian, which asks as nobody or in the name of a reader. */
    public static function within(MetricContext $context, ?User $reader): self
    {
        return new self($context, $context->answersOnNobodysBehalf() ? null : $reader);
    }

    /** The one that was asked for; else that of the accounts where all have the same; else that of the first company. */
    public static function currencyOf(Ask $ask): string
    {
        if ($ask->currency !== null) {
            return $ask->currency;
        }

        $told = ConnectSource::query()->whereIn('legal_entity_id', $ask->companies)->where('state', ConnectSource::GIVEN)->whereIn('kind', ['ad_account', 'store', 'marketplace'])->whereNotNull('currency')->distinct()->pluck('currency');

        if ($told->count() === 1) {
            return trim((string) $told->first());
        }

        $company = LegalEntity::query()->whereKey($ask->companies)->orderBy('id')->first();

        return ($company === null ? null : EntityBooks::currencyFor($company, EntityBooks::verifiedCompanies($company))) ?? (string) config('premier.default_reporting_currency', 'KWD');
    }

    public function currency(): string
    {
        return $this->context->reportingCurrency;
    }

    public function days(): DateRange
    {
        return $this->context->range;
    }

    /** For what no figure of the registry tells, read with the same companies, days and currency. */
    public function context(): MetricContext
    {
        return $this->context;
    }

    /** @return list<int> */
    public function companies(): array
    {
        return $this->context->entityIds;
    }

    public function during(DateRange|string $days, ?string $to = null): self
    {
        return new self($this->context->withRange($days instanceof DateRange ? $days : DateRange::of($days, (string) $to)), $this->reader);
    }

    /**
     * @param  list<string>  $metrics
     * @param  array<string, list<scalar>>  $filters
     * @return array<string, Metric>
     */
    public function totals(array $metrics, array $filters = []): array
    {
        $totals = $this->ask($metrics, ['filters' => $filters])->totals;

        return array_combine($metrics, array_map(static fn (string $one): Metric => $totals[$one] ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE), $metrics));
    }

    /**
     * @param  list<string>  $metrics
     * @param  list<string>  $by
     * @param  array<string, list<scalar>>  $filters
     * @return list<ResultRow> the largest of the first figure first
     */
    public function rows(array $metrics, array $by, array $filters = [], int $most = AnalyticsQuery::MAX_LIMIT): array
    {
        return $this->ask($metrics, ['dimensions' => $by, 'filters' => $filters, 'limit' => $most])->rows;
    }

    /**
     * @param  list<string>  $metrics
     * @param  array<string, list<scalar>>  $filters
     * @return array<string, array<string, Metric>> by the first day of each step; a step of which nothing was told is not in it
     */
    public function course(array $metrics, string $grain = 'day', array $filters = []): array
    {
        $found = [];

        foreach ($this->ask($metrics, ['grain' => $grain, 'filters' => $filters, 'limit' => AnalyticsQuery::MAX_LIMIT])->rows as $row) {
            if ($row->bucket !== null) {
                $found[substr($row->bucket, 0, 10)] = $row->metrics;
            }
        }

        ksort($found);

        return $found;
    }

    /**
     * @param  list<string>  $metrics
     * @param  array<string, mixed>  $more
     */
    private function ask(array $metrics, array $more): QueryResult
    {
        return app(QueryEngine::class)->run(AnalyticsQuery::asked(['metrics' => $metrics, ...array_filter($more)], $this->reader, $this->context), $this->context);
    }
}
