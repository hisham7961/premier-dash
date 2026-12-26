<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Metrics;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\Told\Telling;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * One answer with everything it takes to believe it or not: the figure and the version of its rule, the amount or why
 * there is none, the days, the side of tax, who is believed and since which decision, how far each source is read, what
 * it was in its own currencies and at which rates, and where the facts behind it are.
 */
final readonly class MetricResult
{
    public function __construct(private QueryEngine $engine) {}

    /** @return array<string, mixed> */
    public function of(Figure $figure, MetricContext $context, User $reader): array
    {
        $metric = MetricRegistry::get($figure->id);
        $parts = array_values(array_filter([$metric->ratio['numerator'] ?? null, $metric->ratio['denominator'] ?? null, $metric->difference['minuend'] ?? null, $metric->difference['subtrahend'] ?? null]));
        $found = $this->engine->run(AnalyticsQuery::fromArray(['metrics' => [$figure->id, ...$parts]], $reader, $context->range), $context);
        $result = $found->totals[$figure->id];
        $told = array_values(array_filter($figure->restsOn, FactSource::isTold(...)));
        $tellings = array_combine($told, array_map(static fn (string $one): array => Telling::of($one, $context)->told(), $told));

        return [
            'figure' => $figure, 'version' => $figure->version, 'result' => $result,
            'currency' => $metric->isMoney() ? $context->reportingCurrency : null,
            'period' => ['start' => $context->range->startDate(), 'end' => $context->range->endDate(), 'is_standing' => FactSource::isSnapshot($metric->source)],
            'basis' => ['date' => FactSource::dateBasis($metric->source), 'tax' => $metric->taxBasis],
            'filters' => ['companies' => $context->entityIds],
            'authority' => array_map(static fn (array $one): array => ['fact' => $one['fact'], 'stands' => $one['authority'], 'version' => $one['authority_version'], 'sources' => array_column(array_filter($one['sources'], static fn (array $source): bool => $source['counts']), 'id')], $tellings),
            'freshness' => $told === [] ? ['books' => HistoricalCoverage::for($context)['freshness']] : array_map(static fn (array $one): array => ['read_to' => $one['known_to']], $tellings),
            'coverage' => array_map(static fn (array $one): array => ['known_from' => $one['known_from'], 'known_to' => $one['known_to'], 'companies_without' => $one['companies_without'], 'sources' => $one['sources']], $tellings),
            'limits' => ['about' => $figure->jsonSerialize()['about'], 'says' => ['en' => $result->basisIn('en'), 'ar' => $result->basisIn('ar')]],
            'parts' => array_intersect_key($found->totals, array_flip($parts)),
            'originally' => $result->isAvailable() && $metric->isMoney() && $metric->expression !== '' ? $this->originally($metric, $context) : [],
            'origin' => $told === [] ? null : ['facts' => route('api.v1.enterprise.views.metrics.facts', ['figure' => $figure->id, 'companies' => implode(',', $context->entityIds), 'start' => $context->range->startDate(), 'end' => $context->range->endDate()], false)],
            'answered_at' => CarbonImmutable::now()->toIso8601String(),
        ];
    }

    /**
     * What it was before it was turned over, by currency, with the rate of the last of these days for each. Every amount
     * was turned over at the rate of its own day, so the two need not multiply to the figure.
     *
     * @return list<array{amount: Metric, rate: ?array{of: string, in: string, rates: list<array<string, mixed>>, on: string, company: ?int}}>
     */
    private function originally(MetricDefinition $metric, MetricContext $context): array
    {
        $currency = FactSource::currencyColumn($metric->source);
        $sums = FactSource::query($metric->source, $context, $metric->joins)->selectRaw("{$currency} as currency, ({$metric->expression}) as amount")->groupByRaw($currency)->orderByRaw($currency)->get()
            ->filter(static fn (object $one): bool => $one->currency !== null && $one->amount !== null);
        $on = min(CarbonImmutable::now(), $context->range->end);
        [$company, $account] = $this->whoseRates($context);

        return $sums->map(static function (object $one) use ($context, $on, $company, $account): array {
            $legs = trim((string) $one->currency) === $context->reportingCurrency ? null : CurrencyConverter::make()->legs(trim((string) $one->currency), $context->reportingCurrency, $on, $company, connectionId: $account);

            return [
                'amount' => Metric::ok(Money::fromDatabase($one->amount, trim((string) $one->currency))),
                'rate' => $legs === null ? null : ['of' => trim((string) $one->currency), 'in' => $context->reportingCurrency, 'rates' => $legs, 'on' => $on->toDateString(), 'company' => $company, 'account' => $account === null ? null : (string) DB::table('odoo_connections')->where('id', $account)->value('name')],
            ];
        })->values()->all();
    }

    /** @return array{0: ?int, 1: ?int} the first book of the first company that has one, and the account it is of */
    private function whoseRates(MetricContext $context): array
    {
        $books = $context->hasEntities() ? array_merge(...array_map(CompanyAuthority::companiesBehind(...), $context->entityIds)) : $context->companyIds;
        $book = $books === [] ? null : min($books);

        return [$book, $book === null ? CurrencyConverter::make()->soleAccount() : (int) DB::table('companies')->where('id', $book)->value('odoo_connection_id')];
    }
}
