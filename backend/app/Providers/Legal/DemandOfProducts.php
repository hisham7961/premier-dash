<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Freshness;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Abc\AbcEngine;
use App\Domain\Intelligence\Abc\AbcEntry;
use App\Domain\Intelligence\Abc\AbcThresholds;
use App\Domain\Intelligence\Abc\KeptRanking;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Domain\Legal\Products\ProductOutlook;
use App\Domain\Legal\Products\ProductSales;
use App\Domain\Legal\Products\ProductsInDemand;
use App\Models\Company;
use App\Models\InventoryBalance;
use App\Models\SalesOrder;
use Illuminate\Database\Eloquent\Model;

/**
 * The engines' own answers about a product, for the legal centre: its place in the ranking by sales,
 * the demand projected for it and the order suggested. Each is written as the engine writes it, and is
 * asked for whoever is reading, so somebody who may not open its own page is told so here as well.
 */
final readonly class DemandOfProducts implements ProductsInDemand
{
    /** The value of confirmed orders, which demand is projected from as well. */
    private const SALES = 'revenue';

    /** Lines read off the list of what runs low. A ranking holds no more either, and with a part of them nothing is said. */
    private const MOST = AnalyticsQuery::MAX_GROUPS;

    public function __construct(
        private CompanyContext $scope,
        private AbcEngine $ranking,
        private KeptRanking $kept,
        private InventoryMetrics $stock,
        private ReorderEngine $purchases,
    ) {}

    public function sold(array $companies): ProductSales
    {
        $year = DateRange::preset('last_365_days');
        $withheld = $this->lacking([Permissions::SALES_VIEW], 'sales_withheld');

        if ($withheld !== null) {
            return new ProductSales($year->startDate(), $year->endDate(), withheld: $withheld);
        }

        $context = $this->about($companies, $year, self::currencyOf($companies));

        // Why it cannot be said may be over in a moment, and is not kept.
        return new ProductSales(...$this->kept->remember('products sold', $context, $this->scope->user(), function () use ($companies, $year, $context): array {
            $sold = $this->ranked($companies, $year, $context);

            return [get_object_vars($sold), $sold->withheld === null];
        }));
    }

    /** @param  list<int>  $companies */
    private function ranked(array $companies, DateRange $year, MetricContext $context): ProductSales
    {
        try {
            $query = AnalyticsQuery::fromArray([
                'metrics' => [self::SALES], 'dimensions' => ['product'], 'sort' => self::SALES, 'direction' => 'desc', 'totals' => true,
            ], $this->scope->user(), $year);
            ['ranking' => $ranking, 'result' => $result] = $this->ranking->run($query, $context, AbcThresholds::default());
        } catch (InvalidAnalyticsQuery $refused) {
            // @redaction-exempt — the engine's own sentence about the question asked above, which holds nobody's words.
            return new ProductSales($year->startDate(), $year->endDate(), withheld: self::notRanked($refused->getMessage(), $refused->arabic));
        }

        // Nothing sold is an answer. A total that cannot be given is not, and then the engine says why.
        $total = $result->totals[self::SALES] ?? null;
        $nothingSold = $ranking->totalEntities === 0 && $total?->isAvailable() === true;

        if ($total?->reason === Unavailable::NEVER_SYNCED || ($nothingSold && self::neverRead('sales_orders', SalesOrder::class, $companies))) {
            return new ProductSales($year->startDate(), $year->endDate(), withheld: self::inBoth('sales_never_read'));
        }

        if (! $ranking->available && ! $nothingSold) {
            return new ProductSales($year->startDate(), $year->endDate(), withheld: self::notRanked((string) $ranking->reason, $ranking->reasonAr));
        }

        // A line of an order can name no product, and then it is a sale of none of them.
        $places = collect($ranking->entries)
            ->filter(static fn (AbcEntry $entry): bool => ($entry->keys['product'] ?? null) !== null)
            ->mapWithKeys(static fn (AbcEntry $entry): array => [
                (int) $entry->keys['product'] => ['rank' => $entry->rank, 'share' => $entry->jsonSerialize()['share']],
            ]);

        $readFrom = HistoricalCoverage::importedFrom($query->sources(), $context)?->toDateString();

        return new ProductSales(
            from: $year->startDate(),
            to: $year->endDate(),
            places: $places->all(),
            ranked: $ranking->rankedEntities,
            readFrom: $readFrom !== null && $readFrom > $year->startDate() ? $readFrom : null,
        );
    }

    public function runningLow(array $companies): array
    {
        // How much to order rests on what sells, so without the sales there is no suggestion to pass on.
        $withheld = $this->lacking([Permissions::INVENTORY_VIEW, Permissions::SALES_VIEW], 'purchases_withheld');
        $low = $withheld === null ? $this->stock->lowStock($this->about($companies), self::MOST + 1) : [];

        if (count($low) > self::MOST) {
            [$low, $withheld] = [[], self::inBoth('low_too_many', ['count' => number_format(self::MOST)])];
        }

        if ($withheld === null && $low === [] && self::neverRead('quants', InventoryBalance::class, $companies)) {
            $withheld = self::inBoth('stock_never_read');
        }

        return ['products' => array_values(array_unique(array_column($low, 'product_id'))), 'withheld' => $withheld];
    }

    public function outlook(array $companies, array $products): array
    {
        $lines = [];

        foreach ($this->purchases->recommend($products, $this->about($companies)) as $company => $suggested) {
            foreach ($suggested as $product => $advice) {
                $said = $advice->jsonSerialize();
                $line = new ProductOutlook(
                    company: (int) $company,
                    perDay: $said['demand_per_day'],
                    unit: $said['unit'],
                    order: $said['actionable'] ? $said['suggested_quantity'] : null,
                    orderBy: $said['recommended_order_date'],
                    runsOut: $said['depletion_date'],
                );

                if ($line->saysSomething()) {
                    $lines[(int) $product][] = $line;
                }
            }
        }

        return $lines;
    }

    /**
     * Whether nobody has read these books yet, so that finding nothing in them says nothing.
     *
     * @param  class-string<Model>  $held
     * @param  list<int>  $companies
     */
    private static function neverRead(string $step, string $held, array $companies): bool
    {
        return ! Freshness::hasEverSynced([$step], $companies) && ! $held::query()->whereIn('company_id', $companies)->exists();
    }

    /** @param  list<int>  $companies */
    private function about(array $companies, ?DateRange $when = null, ?string $currency = null): MetricContext
    {
        // Narrowed by an empty list, a question is about every company in view. Nobody asked that.
        return MetricContext::from($this->scope, $when ?? DateRange::preset('last_365_days'), $currency)->withCompanies($companies === [] ? [0] : $companies);
    }

    /**
     * The one currency these books are kept in, or null for the reader's own. A place among the sales and
     * a share of them are the same in any currency, so a missing rate need not take them away.
     *
     * @param  list<int>  $companies
     */
    private static function currencyOf(array $companies): ?string
    {
        $kept = Company::query()->whereIn('id', $companies)->distinct()->pluck('currency_code')->filter();

        return $kept->count() === 1 ? (string) $kept->first() : null;
    }

    /** @return array{en: string, ar: string} */
    private static function notRanked(string $english, ?string $arabic): array
    {
        $said = self::inBoth('not_ranked');

        return ['en' => $said['en'].' '.$english, 'ar' => trim($said['ar'].' '.$arabic)];
    }

    /**
     * @param  array<string, string>  $with
     * @return array{en: string, ar: string}
     */
    private static function inBoth(string $sentence, array $with = []): array
    {
        return [
            'en' => (string) __('legal_products.first.'.$sentence, $with, 'en'),
            'ar' => (string) __('legal_products.first.'.$sentence, $with, 'ar'),
        ];
    }

    /**
     * What this reader lacks for these figures, in both languages, or null.
     *
     * @param  list<string>  $needed
     * @return array{en: string, ar: string}|null
     */
    private function lacking(array $needed, string $about): ?array
    {
        $reader = $this->scope->user();

        foreach ($needed as $permission) {
            $lacks = $reader === null ? $permission : $reader->missingForFiguresOf($permission);

            if ($lacks !== null) {
                return MissingPermission::of($lacks, $reader, 'legal_products.first.'.$about)->inBoth();
            }
        }

        return null;
    }
}
