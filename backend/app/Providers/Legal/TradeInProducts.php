<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Freshness;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Legal\Products\ProductTrade;
use App\Domain\Legal\Products\SoldByCountry;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The quantities of the reports, for the legal centre: what was invoiced of a product, and what of it is
 * in stock. They are asked of the engine as every other page asks for them, so they are the same figures,
 * and each is as sure as the engine says it is.
 */
final readonly class TradeInProducts implements ProductTrade
{
    private const SOLD = 'invoiced_qty';

    private const HELD = 'stock_quantity';

    /** The values the engine takes in one filter. */
    private const IN_ONE_QUESTION = 200;

    public function __construct(private CompanyContext $scope, private QueryEngine $engine) {}

    public function sold(array $companies, array $products, CarbonImmutable $upTo): SoldByCountry
    {
        $year = self::yearTo($upTo);
        $withheld = $this->lacking(Permissions::FINANCE_VIEW, 'sales_withheld');

        if ($withheld !== null) {
            return new SoldByCountry($year->startDate(), $year->endDate(), withheld: $withheld);
        }

        $read = self::everRead($companies, FactSource::INVOICE_LINES);
        $rows = [];

        foreach ($read === [] ? [] : array_chunk($products, self::IN_ONE_QUESTION) as $some) {
            $answer = $this->ask(self::SOLD, ['product', 'company', 'country'], ['product' => $some], $this->about($read, $year));

            if ($answer instanceof Metric) {
                return new SoldByCountry($year->startDate(), $year->endDate(), withheld: $answer->explained());
            }

            foreach ($answer as $row) {
                $rows[] = [
                    'product' => (int) $row->keys['product'],
                    'company' => (int) $row->keys['company'],
                    'country' => $row->keys['country'] === null ? null : strtoupper((string) $row->keys['country']),
                    'name' => $row->labels['country'],
                    'quantity' => $row->metrics[self::SOLD],
                ];
            }
        }

        $readFrom = HistoricalCoverage::readBackTo(FactSource::syncSteps(FactSource::INVOICE_LINES), $read)?->toDateString();

        return new SoldByCountry(
            from: $year->startDate(),
            to: $year->endDate(),
            rows: $rows,
            unread: array_values(array_diff($companies, $read)),
            readFrom: $readFrom !== null && $readFrom > $year->startDate() ? $readFrom : null,
        );
    }

    public function soldAcross(int $company, int $product, array $countries, CarbonImmutable $upTo): Metric
    {
        if (self::everRead([$company], FactSource::INVOICE_LINES) === []) {
            return Metric::unavailable(Unavailable::NEVER_SYNCED);
        }

        $answer = $this->ask(self::SOLD, [], ['product' => [$product], 'country' => $countries], $this->about([$company], self::yearTo($upTo)));

        return $answer instanceof Metric ? $answer : ($answer[0] ?? null)?->metrics[self::SOLD] ?? Metric::ok(BigDecimal::zero());
    }

    public function held(array $companies, int $product, array $warehouses = []): array
    {
        $withheld = $this->lacking(Permissions::INVENTORY_VIEW, 'stock_withheld');
        $read = $withheld === null ? self::everRead($companies, FactSource::INVENTORY) : [];

        return [
            'companies' => $withheld !== null ? [] : $this->heldBy('company', $read, $product, $read)
                + array_fill_keys($companies, Metric::unavailable(Unavailable::NEVER_SYNCED)),
            'warehouses' => $read === [] ? [] : $this->heldBy('warehouse', $warehouses, $product, $read),
            'withheld' => $withheld,
        ];
    }

    /**
     * What each of these has of a product. One that was read and shows nothing of it has none.
     *
     * @param  string  $grouping  what they are: `company` or `warehouse`
     * @param  list<int>  $which
     * @param  list<int>  $companies
     * @return array<int, Metric>
     */
    private function heldBy(string $grouping, array $which, int $product, array $companies): array
    {
        if ($which === []) {
            return [];
        }

        $answer = $this->ask(self::HELD, [$grouping], ['product' => [$product], $grouping => $which], $this->about($companies));
        $held = array_fill_keys($which, $answer instanceof Metric ? $answer : Metric::ok(BigDecimal::zero()));

        foreach ($answer instanceof Metric ? [] : $answer as $row) {
            $held[(int) $row->keys[$grouping]] = $row->metrics[self::HELD];
        }

        return $held;
    }

    /**
     * The groups of an answer, or the figure that says why there is none.
     *
     * @param  list<string>  $by
     * @param  array<string, list<int|string>>  $about
     * @return list<ResultRow>|Metric
     */
    private function ask(string $metric, array $by, array $about, MetricContext $context): array|Metric
    {
        $question = AnalyticsQuery::fromArray(
            ['metrics' => [$metric], 'dimensions' => $by, 'filters' => $about, 'totals' => false],
            $this->scope->user(),
            $context->range,
        )->page(AnalyticsQuery::MAX_GROUPS, 0);

        $answer = $this->engine->run($question, $context);

        return isset($answer->meta['unavailable']) ? $answer->totals[$metric] : $answer->rows;
    }

    /** @param  list<int>  $companies */
    private function about(array $companies, ?DateRange $when = null): MetricContext
    {
        // Narrowed by an empty list, a question is about every company in view. Nobody asked that.
        return MetricContext::from($this->scope, $when ?? self::yearTo())->withCompanies($companies === [] ? [0] : $companies);
    }

    private static function yearTo(?CarbonImmutable $day = null): DateRange
    {
        $day ??= BusinessTime::today();

        return DateRange::of($day->subDays(self::DAYS - 1)->toDateString(), $day->toDateString());
    }

    /**
     * Those of these companies whose records of this kind were ever read. Of the others nothing is known,
     * and that is not nought.
     *
     * @param  list<int>  $companies
     * @return list<int>
     */
    private static function everRead(array $companies, string $source): array
    {
        return array_values(array_filter($companies, static fn (int $company): bool => array_all(
            FactSource::syncSteps($source),
            static fn (string $step): bool => Freshness::hasEverSynced([$step], [$company]),
        )));
    }

    /**
     * What this reader lacks for these figures, in both languages, or null.
     *
     * @return array{en: string, ar: string}|null
     */
    private function lacking(string $permission, string $about): ?array
    {
        $reader = $this->scope->user();
        $lacks = $reader === null ? $permission : $reader->missingForFiguresOf($permission);

        return $lacks === null ? null : MissingPermission::of($lacks, $reader, 'legal_products.trade.'.$about)->inBoth();
    }
}
