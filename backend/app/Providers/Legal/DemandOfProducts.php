<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Abc\AbcEngine;
use App\Domain\Intelligence\Abc\AbcEntry;
use App\Domain\Intelligence\Abc\AbcThresholds;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Domain\Legal\Products\ProductOutlook;
use App\Domain\Legal\Products\ProductSales;
use App\Domain\Legal\Products\ProductsInDemand;
use Brick\Math\RoundingMode;

/**
 * The engines' own answers about a product, for the legal centre: its place in the ranking by sales,
 * the demand projected for it and the order suggested. Each is the figure its own page shows, asked for
 * the same reader, so somebody who may not open that page is told so here as well.
 */
final readonly class DemandOfProducts implements ProductsInDemand
{
    /** The value of confirmed orders, which demand is projected from as well. */
    private const SALES = 'revenue';

    /** Each figure is as fine as the page it comes from shows it. */
    private const SHARE_DECIMALS = 4;

    private const DEMAND_DECIMALS = 3;

    /** How many products are read off the list of what runs low. */
    private const RUNNING_LOW = 1000;

    public function __construct(
        private CompanyContext $scope,
        private AbcEngine $ranking,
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

        $context = $this->about($companies, $year);

        try {
            $query = AnalyticsQuery::fromArray([
                'metrics' => [self::SALES], 'dimensions' => ['product'], 'sort' => self::SALES, 'direction' => 'desc', 'totals' => true,
            ], $this->scope->user(), $year);
            ['ranking' => $ranking, 'result' => $result] = $this->ranking->run($query, $context, AbcThresholds::default());
        } catch (InvalidAnalyticsQuery $refused) {
            return new ProductSales($year->startDate(), $year->endDate(), withheld: self::notRanked($refused->getMessage(), $refused->arabic));
        }

        // Nothing sold is an answer. A total that cannot be given is not, and then the engine says why.
        $nothingSold = $ranking->totalEntities === 0 && ($result->totals[self::SALES] ?? null)?->isAvailable() === true;

        if (! $ranking->available && ! $nothingSold) {
            return new ProductSales($year->startDate(), $year->endDate(), withheld: self::notRanked((string) $ranking->reason, $ranking->reasonAr));
        }

        // A line of an order can name no product, and then it is a sale of none of them.
        $places = collect($ranking->entries)
            ->filter(static fn (AbcEntry $entry): bool => ($entry->keys['product'] ?? null) !== null)
            ->mapWithKeys(static fn (AbcEntry $entry): array => [(int) $entry->keys['product'] => [
                'rank' => $entry->rank,
                'share' => $entry->share === null ? null : (string) $entry->share->toScale(self::SHARE_DECIMALS, RoundingMode::HalfUp),
            ]]);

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

        return [
            'products' => $withheld !== null ? [] : array_values(array_unique(array_column(
                $this->stock->lowStock($this->about($companies), self::RUNNING_LOW),
                'product_id',
            ))),
            'withheld' => $withheld,
        ];
    }

    public function outlook(array $companies, array $products): array
    {
        $lines = [];

        foreach ($this->purchases->recommend($products, $this->about($companies)) as $company => $suggested) {
            foreach ($suggested as $product => $advice) {
                $line = new ProductOutlook(
                    company: (int) $company,
                    perDay: $advice->demand->available ? (string) $advice->demand->perDay()->toScale(self::DEMAND_DECIMALS, RoundingMode::HalfUp) : null,
                    unit: $advice->position->unit,
                    order: $advice->actionable() ? (string) $advice->suggestedQuantity : null,
                    orderBy: $advice->recommendedOrderDate,
                    runsOut: $advice->depletionDate,
                );

                if ($line->saysSomething()) {
                    $lines[(int) $product][] = $line;
                }
            }
        }

        return $lines;
    }

    /** @param  list<int>  $companies */
    private function about(array $companies, ?DateRange $when = null): MetricContext
    {
        // Narrowed by an empty list, a question is about every company in view. Nobody asked that.
        return MetricContext::from($this->scope, $when ?? DateRange::preset('last_365_days'))->withCompanies($companies === [] ? [0] : $companies);
    }

    /** @return array{en: string, ar: string} */
    private static function notRanked(string $english, ?string $arabic): array
    {
        return [
            'en' => __('legal_products.first.not_ranked', locale: 'en').' '.$english,
            'ar' => trim(__('legal_products.first.not_ranked', locale: 'ar').' '.$arabic),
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
