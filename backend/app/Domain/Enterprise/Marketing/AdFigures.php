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
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Legal\EntityBooks;
use App\Domain\Support\ReadOnce;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * The one way the pages of marketing ask for a figure: the engine and its registry, for the companies in view and in one
 * currency. What a page shows beside it is taken together by {@see Pooled} and by nothing else.
 */
final readonly class AdFigures
{
    /** What the pages tell of the shops for a whole span. */
    private const OF_ORDERS = ['store_sales', 'store_sales_net', 'store_order_count', 'store_new_customers', 'marketing_efficiency', 'ad_cost_per_new_customer'];

    /** And of the days of the accounts. */
    private const OF_ADS = ['ad_spend', 'ad_impressions', 'ad_clicks', 'ad_click_rate', 'ad_cost_per_click'];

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

    public function in(string $currency): self
    {
        return $currency === $this->context->reportingCurrency ? $this : new self($this->context->withCurrency($currency), $this->reader);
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
        $totals = [];
        $left = $metrics;

        // The parts of a page each ask for some of these. What was told of the days is gone through once for all of them.
        $these = $filters === [] ? [...self::OF_ORDERS, ...self::OF_ADS] : self::OF_ADS;
        $these = $this->reader === null ? $these : MetricRegistry::readableBy($this->reader, $these);

        if (array_intersect($left, $these) !== []) {
            $totals = $this->ask($these, ['filters' => $filters])->totals;
            $left = array_values(array_diff($left, array_keys($totals)));
        }

        $totals += $left === [] ? [] : $this->ask($left, ['filters' => $filters])->totals;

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
        return $this->ask($metrics, ['totals' => false, 'dimensions' => $by, 'filters' => $filters, 'limit' => $most])->rows;
    }

    /**
     * @param  list<string>  $metrics
     * @param  array<string, list<scalar>>  $filters
     * @return array<string, array<string, Metric>> by the first day of each step; a step of which nothing was told is not in it
     */
    public function course(array $metrics, string $grain = 'day', array $filters = []): array
    {
        $found = [];

        foreach ($this->ask($metrics, ['totals' => false, 'grain' => $grain, 'filters' => $filters, 'limit' => AnalyticsQuery::MAX_LIMIT])->rows as $row) {
            if ($row->bucket !== null) {
                $found[substr($row->bucket, 0, 10)] = $row->metrics;
            }
        }

        ksort($found);

        return $found;
    }

    /**
     * The days of several things at once, as {@see course} tells those of one.
     *
     * @param  list<string>  $metrics
     * @param  list<string>  $these  as the figures name them
     * @return array<string, array<string, array<string, Metric>>> by the thing and the day
     */
    public function courses(array $metrics, string $by, array $these): array
    {
        $found = [];

        // An answer has so many lines and no more, and no thing may lose its last days to that.
        foreach ($these === [] ? [] : array_chunk($these, max(1, intdiv(AnalyticsQuery::MAX_LIMIT, $this->context->range->days()))) as $some) {
            foreach ($this->ask($metrics, ['totals' => false, 'dimensions' => [$by], 'grain' => 'day', 'filters' => [$by => $some], 'limit' => AnalyticsQuery::MAX_LIMIT])->rows as $row) {
                if ($row->bucket !== null) {
                    $found[(string) $row->keys[$by]][substr($row->bucket, 0, 10)] = $row->metrics;
                }
            }
        }

        return array_map(static function (array $days): array {
            ksort($days);

            return $days;
        }, $found);
    }

    /**
     * @param  list<string>  $metrics
     * @param  array<string, mixed>  $more
     */
    private function ask(array $metrics, array $more): QueryResult
    {
        return ReadOnce::of('figures of advertising '.$this->context->fingerprint(json_encode([$metrics, $more], JSON_THROW_ON_ERROR)), fn (): QueryResult => app(QueryEngine::class)->run(AnalyticsQuery::asked(['metrics' => $metrics, ...array_filter($more, static fn (mixed $one): bool => $one !== [])], $this->reader, $this->context), $this->context));
    }
}
