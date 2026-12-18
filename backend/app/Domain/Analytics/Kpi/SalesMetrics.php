<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\Company;
use App\Models\SalesOrder;
use App\Models\Scopes\CompanyScope;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;

/**
 * Order-side figures: what customers have committed to buy.
 *
 * These are operational measures, not revenue. An order and the invoice raised against it
 * describe the same money at two different stages, so the two are never added together —
 * see FinanceMetrics for the accounting view.
 */
class SalesMetrics
{
    public function __construct(private readonly MoneyAggregator $aggregator) {}

    /** The value of orders confirmed in the period, excluding tax. */
    public function confirmedOrderValue(MetricContext $context): Metric
    {
        if (! $context->hasCompanies()) {
            return Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE);
        }

        if (! $context->can(Permissions::SALES_VIEW)) {
            return Metric::unavailable(Unavailable::NOT_PERMITTED);
        }

        return $this->aggregator->sum(
            $this->baseQuery($context),
            $context->includeTax ? 'amount_total' : 'amount_untaxed',
            'currency_code',
            BusinessTime::local('date_order'),
            $context->reportingCurrency,
        );
    }

    /**
     * Tax-exclusive and tax-inclusive side by side.
     *
     * Reported as two figures rather than one, because which of them a person means by
     * "sales" differs, and a dashboard that silently picks one invites the owner to compare
     * it against a number that meant the other.
     *
     * @return array{excluding_tax: Metric, including_tax: Metric, tax: Metric}
     */
    public function confirmedOrderValueBoth(MetricContext $context): array
    {
        if (! $context->hasCompanies()) {
            $unavailable = Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE);

            return ['excluding_tax' => $unavailable, 'including_tax' => $unavailable, 'tax' => $unavailable];
        }

        if (! $context->can(Permissions::SALES_VIEW)) {
            $unavailable = Metric::unavailable(Unavailable::NOT_PERMITTED);

            return ['excluding_tax' => $unavailable, 'including_tax' => $unavailable, 'tax' => $unavailable];
        }

        return [
            'excluding_tax' => $this->aggregator->sum($this->baseQuery($context), 'amount_untaxed', 'currency_code', BusinessTime::local('date_order'), $context->reportingCurrency),
            'including_tax' => $this->aggregator->sum($this->baseQuery($context), 'amount_total', 'currency_code', BusinessTime::local('date_order'), $context->reportingCurrency),
            'tax' => $this->aggregator->sum($this->baseQuery($context), 'amount_tax', 'currency_code', BusinessTime::local('date_order'), $context->reportingCurrency),
        ];
    }

    public function confirmedOrderCount(MetricContext $context): Metric
    {
        if (! $context->hasCompanies()) {
            return Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE);
        }

        if (! $context->can(Permissions::SALES_VIEW)) {
            return Metric::unavailable(Unavailable::NOT_PERMITTED);
        }

        return Metric::ok($this->baseQuery($context)->count());
    }

    /**
     * Average order value = confirmed order value ÷ confirmed order count.
     *
     * With no orders the answer is not zero — zero would read as "our average order is
     * worth nothing". It is unavailable, reason no_orders.
     */
    public function averageOrderValue(MetricContext $context): Metric
    {
        $count = $this->confirmedOrderCount($context);

        if (! $count->isAvailable()) {
            return $count;
        }

        if ($count->value === 0) {
            return Metric::unavailable(Unavailable::NO_ORDERS);
        }

        $value = $this->confirmedOrderValue($context);

        if (! $value->isAvailable()) {
            return $value;
        }

        $money = $value->money();

        if ($money === null) {
            return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        }

        return Metric::ok(
            $money->dividedBy((string) $count->value),
            ['order_count' => $count->value],
        );
    }

    /** Quotations still open: pipeline, clearly separated from confirmed business. */
    public function openQuotationValue(MetricContext $context): Metric
    {
        if (! $context->hasCompanies()) {
            return Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE);
        }

        if (! $context->can(Permissions::SALES_VIEW)) {
            return Metric::unavailable(Unavailable::NOT_PERMITTED);
        }

        $query = SalesOrder::query()
            ->whereIn('company_id', $context->companyIds)
            ->whereIn('state', ['draft', 'sent'])
            // Half-open, like baseQuery(): whereBetween is inclusive at both ends, which on an
            // exclusive upper bound counts the first instant of the day after the range.
            ->where('date_order', '>=', $context->range->utcStart())
            ->where('date_order', '<', $context->range->utcEndExclusive());

        return $this->aggregator->sum($query, 'amount_untaxed', 'currency_code', BusinessTime::local('date_order'), $context->reportingCurrency);
    }

    /**
     * The order-value series for the trend chart.
     *
     * Buckets with no orders are returned as explicit zeros so the chart has a continuous
     * x-axis: a gap in a line chart reads as missing data, and here the data is not missing,
     * the business simply had no orders that day.
     *
     * @return array{points: list<array{bucket: string, value: ?string, count: int, state: string}>, total: Metric}
     */
    public function trend(MetricContext $context): array
    {
        if (! $context->hasCompanies() || ! $context->can(Permissions::SALES_VIEW)) {
            return [
                'points' => [],
                'total' => Metric::unavailable(
                    $context->hasCompanies() ? Unavailable::NOT_PERMITTED : Unavailable::NO_COMPANY_IN_SCOPE,
                ),
            ];
        }

        // Every rung the ladder can return, named. Letting quarter and year fall to `default`
        // bucketed a three-year range into a thousand daily points.
        $granularity = $context->range->granularity();
        $truncation = match ($granularity) {
            'hour' => 'hour',
            'week' => 'week',
            'month' => 'month',
            'quarter' => 'quarter',
            'year' => 'year',
            default => 'day',
        };

        $rows = $this->baseQuery($context)
            ->selectRaw('date_trunc(?, '.BusinessTime::local('date_order').') as bucket, currency_code as agg_currency, '.BusinessTime::localDate('date_order').' as agg_date, company_id as agg_company, SUM('.($context->includeTax ? 'amount_total' : 'amount_untaxed').') as agg_amount, COUNT(*) as agg_count', [$truncation])
            ->groupBy('bucket', 'agg_currency', 'agg_date', 'agg_company')
            ->orderBy('bucket')
            ->get();

        /** @var array<string, list<object>> $byBucket */
        $byBucket = [];

        foreach ($rows as $row) {
            $key = (string) $row->bucket;
            $byBucket[$key][] = $row;
        }

        $points = [];
        $allRows = [];

        foreach ($this->buckets($context, $truncation) as $bucket) {
            $groups = $byBucket[$bucket] ?? [];
            $metric = $this->aggregator->fold($groups, $context->reportingCurrency);
            $allRows = [...$allRows, ...$groups];

            $points[] = [
                'bucket' => $bucket,
                'value' => $metric->decimal() ?? ($groups === [] ? '0' : null),
                'count' => array_sum(array_map(static fn ($g) => (int) $g->agg_count, $groups)),
                'state' => $groups === [] ? Metric::OK : $metric->state,
            ];
        }

        return [
            'points' => $points,
            'total' => $this->aggregator->fold($allRows, $context->reportingCurrency),
            'granularity' => $granularity,
        ];
    }

    /**
     * Every bucket label the range covers, including empty ones.
     *
     * @return list<string>
     */
    private function buckets(MetricContext $context, string $truncation): array
    {
        $buckets = [];
        $cursor = match ($truncation) {
            'hour' => $context->range->start,
            'week' => $context->range->start->startOfWeek(),
            'month' => $context->range->start->startOfMonth(),
            'quarter' => $context->range->start->startOfQuarter(),
            'year' => $context->range->start->startOfYear(),
            default => $context->range->start,
        };

        $end = $context->range->end->endOfDay();

        while ($cursor->lessThanOrEqualTo($end)) {
            // Matches PostgreSQL's date_trunc output format for a timestamp column.
            $buckets[] = $cursor->format('Y-m-d H:i:s');

            $cursor = match ($truncation) {
                'hour' => $cursor->addHour(),
                'week' => $cursor->addWeek(),
                'month' => $cursor->addMonthNoOverflow(),
                'quarter' => $cursor->addQuarterNoOverflow(),
                'year' => $cursor->addYearNoOverflow(),
                default => $cursor->addDay(),
            };

            if (count($buckets) > 2000) {
                break; // A range nobody asked for; the API caps the range before this.
            }
        }

        return $buckets;
    }

    /**
     * Orders that are confirmed, in scope, and dated inside the range.
     *
     * The global CompanyScope is removed and the scope applied explicitly, so the company
     * filter here is visible at the call site rather than implied.
     *
     * @return Builder<SalesOrder>
     */
    private function baseQuery(MetricContext $context): Builder
    {
        return SalesOrder::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $context->companyIds)
            ->whereIn('state', SalesOrder::ELIGIBLE_STATES)
            ->where('date_order', '>=', $context->range->utcStart())
            ->where('date_order', '<', $context->range->utcEndExclusive());
    }

    /**
     * Share of order value, by a denormalised dimension on the order itself.
     *
     * @return list<array{key: string, label: string, value: ?string, count: int, state: string}>
     */
    public function breakdown(MetricContext $context, string $dimension, int $limit = 10): array
    {
        $column = match ($dimension) {
            'salesperson' => 'salesperson_name',
            'customer' => 'partner_name',
            'company' => 'company_id',
            default => throw new \InvalidArgumentException("Unknown sales dimension '{$dimension}'."),
        };

        if (! $context->hasCompanies() || ! $context->can(Permissions::SALES_VIEW)) {
            return [];
        }

        if ($dimension === 'customer' && ! $context->can(Permissions::SALES_VIEW_CUSTOMERS)) {
            return [];
        }

        $rows = $this->baseQuery($context)
            ->selectRaw("COALESCE({$column}::text, '—') as dim_key, currency_code as agg_currency, ".BusinessTime::localDate('date_order').' as agg_date, company_id as agg_company, SUM('.($context->includeTax ? 'amount_total' : 'amount_untaxed').') as agg_amount, COUNT(*) as agg_count')
            ->groupBy('dim_key', 'agg_currency', 'agg_date', 'agg_company')
            ->get()
            ->groupBy('dim_key');

        // The company dimension groups by id, which is meaningless to a reader. Resolve the
        // ids to their display names once, here, rather than asking every client to hold a
        // company lookup table just to label a bar chart.
        $labels = $dimension === 'company'
            ? Company::query()->whereKey($context->companyIds)->get()
                ->mapWithKeys(static fn (Company $c): array => [(string) $c->id => $c->displayName()])
                ->all()
            : [];

        $result = [];

        foreach ($rows as $key => $groups) {
            $metric = $this->aggregator->fold($groups, $context->reportingCurrency);

            $result[] = [
                'key' => (string) $key,
                'label' => $labels[(string) $key] ?? (string) $key,
                'value' => $metric->decimal(),
                'count' => (int) $groups->sum(static fn ($g) => (int) $g->agg_count),
                'state' => $metric->state,
            ];
        }

        usort($result, static fn (array $a, array $b) => BigDecimal::of($b['value'] ?? '0')
            ->compareTo(BigDecimal::of($a['value'] ?? '0')));

        return array_slice($result, 0, $limit);
    }
}
