<?php

declare(strict_types=1);

namespace App\Domain\Analytics;

use App\Domain\Analytics\Kpi\CustomerMetrics;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\GrowthCalculator;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\ProductMetrics;
use App\Domain\Analytics\Kpi\SalesMetrics;
use App\Domain\Analytics\Kpi\TargetMetrics;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Money\CurrencyPrecision;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * The single place every KPI is produced.
 *
 * The web dashboard, the mobile app and every export call this and render what it returns.
 * None of them recompute anything, which is what keeps the figure on a phone identical to
 * the figure in a PDF.
 *
 * Caching is short and keyed by the resolved company scope, so a cached answer can never
 * cross a permission boundary, and a figure is never served for longer than the sync
 * interval that feeds it.
 */
class KpiService
{
    public function __construct(
        private readonly SalesMetrics $sales,
        private readonly FinanceMetrics $finance,
        private readonly InventoryMetrics $inventory,
        private readonly CustomerMetrics $customers,
        private readonly ProductMetrics $products,
        private readonly TargetMetrics $targets,
        private readonly GrowthCalculator $growth,
        private readonly ProvenanceLine $provenance,
    ) {}

    /**
     * The movement in one headline figure, named so the metric registry can speak for it.
     *
     * Four of the eight dashboard headlines — `order_count`, `average_order_value`,
     * `gross_profit`, `collections` — are registry metrics, and handing their definition to the
     * comparison primitive is what lets the registry decide, in one place, whether the movement
     * belongs in per cent or in points and whether a rise is good news. The other four
     * (`confirmed_orders`, `net_invoiced_sales`, `net_profit`, `active_customers`) are ids this
     * service alone publishes; they fall through to the primitive's defaults, which are right for
     * all four because none of them is a percentage and for every one of them a rise is welcome.
     * `KpiGrowthPrimitiveTest` pins both halves of that sentence, so a percentage-typed figure
     * cannot be added to this list without the suite saying so.
     *
     * @return array<string, mixed>
     */
    private function change(string $metricId, Metric $current, Metric $previous): array
    {
        return $this->growth->compare(
            $current,
            $previous,
            MetricRegistry::has($metricId) ? MetricRegistry::get($metricId) : null,
        );
    }

    /**
     * The executive summary the dashboard opens on.
     *
     * Every headline comes with its previous period and the change between them, so the
     * figure and its comparison are produced together from the same scope and never drift
     * apart.
     *
     * @return array<string, mixed>
     */
    public function dashboard(MetricContext $context): array
    {
        return $this->remember($context, 'dashboard', function () use ($context): array {
            $previous = $context->previousPeriod();

            $headline = [
                'confirmed_orders' => $this->change(
                    'confirmed_orders',
                    $this->sales->confirmedOrderValue($context),
                    $this->sales->confirmedOrderValue($previous),
                ),
                'order_count' => $this->change(
                    'order_count',
                    $this->sales->confirmedOrderCount($context),
                    $this->sales->confirmedOrderCount($previous),
                ),
                'average_order_value' => $this->change(
                    'average_order_value',
                    $this->sales->averageOrderValue($context),
                    $this->sales->averageOrderValue($previous),
                ),
                'net_invoiced_sales' => $this->change(
                    'net_invoiced_sales',
                    $this->finance->netInvoicedSales($context),
                    $this->finance->netInvoicedSales($previous),
                ),
                'gross_profit' => $this->change(
                    'gross_profit',
                    $this->finance->grossProfit($context),
                    $this->finance->grossProfit($previous),
                ),
                'net_profit' => $this->change(
                    'net_profit',
                    $this->finance->netProfit($context),
                    $this->finance->netProfit($previous),
                ),
                'collections' => $this->change(
                    'collections',
                    $this->finance->collections($context),
                    $this->finance->collections($previous),
                ),
                'active_customers' => $this->change(
                    'active_customers',
                    $this->customers->activeCustomerCount($context),
                    $this->customers->activeCustomerCount($previous),
                ),
            ];

            return [
                'headline' => $headline,
                'position' => [
                    'receivables' => $this->finance->receivablesAsOf($context),
                    'payables' => $this->finance->payablesAsOf($context),
                    'cash' => $this->finance->cashPosition($context),
                    'stock_value' => $this->inventory->stockValue($context),
                ],
                'margin' => [
                    'gross_margin_percent' => $this->finance->grossMarginPercent($context),
                ],
                'customers' => $this->customers->newVersusReturning($context),
                'trend' => $this->sales->trend($context),
                'target' => $this->targets->progress($context, 'month'),
                'meta' => $this->meta($context),
            ];
        });
    }

    /**
     * The sales view: order figures, trend, and the breakdowns.
     *
     * @return array<string, mixed>
     */
    public function sales(MetricContext $context): array
    {
        return $this->remember($context, 'sales', function () use ($context): array {
            $previous = $context->previousPeriod();
            $both = $this->sales->confirmedOrderValueBoth($context);

            return [
                'totals' => [
                    'excluding_tax' => $both['excluding_tax'],
                    'including_tax' => $both['including_tax'],
                    'tax' => $both['tax'],
                    'order_count' => $this->sales->confirmedOrderCount($context),
                    'average_order_value' => $this->sales->averageOrderValue($context),
                    'open_quotations' => $this->sales->openQuotationValue($context),
                    'units_sold' => $this->products->unitsSold($context),
                ],
                'comparison' => [
                    'confirmed_orders' => $this->change(
                        'confirmed_orders',
                        $both['excluding_tax'],
                        $this->sales->confirmedOrderValue($previous),
                    ),
                ],
                'trend' => $this->sales->trend($context),
                'by_salesperson' => $this->sales->breakdown($context, 'salesperson'),
                'by_company' => $this->sales->breakdown($context, 'company'),
                'top_customers' => $this->customers->topCustomers($context),
                'top_products' => $this->products->topProducts($context),
                'top_brands' => $this->products->topBrands($context),
                'meta' => $this->meta($context),
            ];
        });
    }

    /**
     * The finance view.
     *
     * @return array<string, mixed>
     */
    public function finance(MetricContext $context): array
    {
        return $this->remember($context, 'finance', function () use ($context): array {
            $previous = $context->previousPeriod();

            return [
                'revenue' => [
                    'net_invoiced_sales' => $this->finance->netInvoicedSales($context),
                    'credit_notes' => $this->finance->creditNotes($context),
                    'ledger_revenue' => $this->finance->ledgerRevenue($context),
                ],
                'profitability' => [
                    'cost_of_sales' => $this->finance->costOfSales($context),
                    'gross_profit' => $this->finance->grossProfit($context),
                    'gross_margin_percent' => $this->finance->grossMarginPercent($context),
                    'operating_expenses' => $this->finance->operatingExpenses($context),
                    'operating_profit' => $this->finance->operatingProfit($context),
                    'unclassified_expenses' => $this->finance->unclassifiedExpenses($context),
                    'net_profit' => $this->finance->netProfit($context),
                ],
                'cash' => [
                    'collections' => $this->finance->collections($context),
                    'cash_position' => $this->finance->cashPosition($context),
                ],
                'working_capital' => [
                    'receivables' => $this->finance->receivablesAsOf($context),
                    'payables' => $this->finance->payablesAsOf($context),
                    'receivables_ageing' => $this->finance->receivablesAgeing($context),
                ],
                'comparison' => [
                    'net_invoiced_sales' => $this->change(
                        'net_invoiced_sales',
                        $this->finance->netInvoicedSales($context),
                        $this->finance->netInvoicedSales($previous),
                    ),
                    'net_profit' => $this->change(
                        'net_profit',
                        $this->finance->netProfit($context),
                        $this->finance->netProfit($previous),
                    ),
                ],
                'meta' => $this->meta($context),
            ];
        });
    }

    /**
     * The inventory view.
     *
     * @return array<string, mixed>
     */
    public function inventory(MetricContext $context): array
    {
        return $this->remember($context, 'inventory', fn (): array => [
            'position' => [
                'quantity_on_hand' => $this->inventory->quantityOnHand($context),
                'stock_value' => $this->inventory->stockValue($context),
                'estimated_stock_value' => $this->inventory->estimatedStockValue($context),
                'products_in_stock' => $this->inventory->productsInStock($context),
            ],
            'attention' => [
                'low_stock' => $this->inventory->lowStock($context),
                'expiring_lots' => $this->inventory->expiringLots($context),
                // Products with stock that no rule covers. Reported, not alerted: the platform
                // is saying "I have no basis to judge these", which is different from "these
                // are fine". Without it, an empty low-stock list reads as reassurance it has
                // not earned.
                'thresholds_not_set' => $this->inventory->unconfiguredThresholds($context),
            ],
            'meta' => $this->meta($context),
        ]);
    }

    /**
     * Freshness, scope and demo status — attached to every analytics response.
     *
     * @return array<string, mixed>
     */
    public function meta(MetricContext $context): array
    {
        return [
            'range' => $context->range,
            'companies' => $context->companyIds,
            'reporting_currency' => $context->reportingCurrency,
            // Its precision beside it, so a client charting figures stated in this currency
            // stops assuming the home currency's three places.
            'reporting_currency_decimals' => CurrencyPrecision::for($context->reportingCurrency),
            'tax_basis' => $context->includeTax ? 'including_tax' : 'excluding_tax',
            /*
             * Several companies in one reading is management aggregation, not consolidation.
             * `docs/v3/DATA_ISOLATION_ARCHITECTURE.md` has said so since V3 and no payload said
             * it, so an owner reading receivables grossed up by their own transfer was told only
             * in a document. False rather than absent for one company, so a client can tell
             * "nothing to eliminate" from "this payload predates the disclosure".
             *
             * Still true after the owner's decision of 2026-12-19, and deliberately so. What
             * that decision eliminates is one movement — a cash transfer between two companies
             * in the reading, matched leg to leg by `IntercompanyTransfers` — not intercompany
             * trading: an invoice one company raises on another, a management fee and stock sold
             * between them are all still counted on both sides. The key beneath it is what says
             * the transfer went, because a reader told only "not eliminated" would not know.
             */
            'intercompany_not_eliminated' => count($context->companyIds) > 1,
            // Cash transfers between the companies in scope, matched and removed from
            // collections, receivables, payables and the ageing. See `IntercompanyTransfers`.
            'intercompany_transfers_eliminated' => count($context->companyIds) > 1,
            // Of the accounts these companies belong to. The first active one may hold none of them.
            'freshness' => $this->provenance->freshness($context->companyIds),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Cache for a fraction of the fastest sync interval.
     *
     * Long enough that a dashboard refresh does not re-run every aggregate, short enough
     * that nothing is served as current when a sync has already replaced it.
     *
     * The payload is reduced to plain arrays BEFORE it is cached. Caching the live Metric
     * and Money objects would mean a cached response and a freshly computed one travel
     * different code paths on the way out, and a class that moves or changes shape turns
     * every cached entry into an unserialisable husk. Normalising here makes the two
     * identical by construction.
     *
     * The key carries the company scope AND the caller's permission set, so two users with
     * different access can never be served each other's answer.
     *
     * @param  callable(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    private function remember(MetricContext $context, string $view, callable $callback): array
    {
        $intervals = (array) config('odoo.intervals', []);
        $ttl = max(15, (int) ($intervals['sale.order'] ?? 60));

        $key = $this->cacheKey($context, $view);

        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        return $this->build($key, $ttl, $callback);
    }

    /**
     * What a cached figure is addressed by.
     *
     * Everything that decided the figure is in here, because a cache of money is only safe while
     * its key names all of it. The version moves when the owner changes a target or a stock rule,
     * and when a reading of one of these accounts changed a record, so a figure never outlives the
     * arrival of the rows behind it, or of a corrected exchange rate, which arrives the same way. The registry
     * fingerprint moves when a release changes what a metric means. `fingerprint()` carries the
     * company scope, the date range, the reporting currency and the tax basis. And the hash of
     * the reader's own permissions means two people with different access can never be served
     * each other's answer, and that losing an access stops reaching what it used to open.
     *
     * `Tests\Feature\Analytics\KpiCacheKeyTest` changes each of those one at a time and
     * requires the key to move.
     */
    private function cacheKey(MetricContext $context, string $view): string
    {
        // The grant as stored, deliberately, and not `grantedPermissionKeys()`: this is a cache
        // key, not a gate. The stored set determines the effective one, so two readers who
        // share it share every answer, and a narrower key never shares a bucket with a wider.
        $permissions = $context->user?->authorityOnRecord() ?? [];
        sort($permissions);

        return 'kpi:v'.KpiCacheVersion::ofCompanies($context->companyIds).':m'.MetricRegistry::version().':'.$view.':'
            .$context->fingerprint(substr(hash('sha256', implode(',', $permissions)), 0, 12));
    }

    /**
     * Compute a view once, however many requests arrive while it is being computed.
     *
     * Every client polls on the same interval and every cached view expires on the same TTL,
     * so expiry arrives for all of them at once: without a lock, each request that misses
     * recomputes the whole view, and the cold cost — 230 ms and some fifty queries for the
     * dashboard — is paid once per concurrent reader rather than once.
     *
     * A request never waits indefinitely and never fails because of the lock. If the builder
     * ahead of it takes too long, this request computes the answer itself: duplicated work
     * is the thing being avoided, not a correctness requirement.
     *
     * @param  callable(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    private function build(string $key, int $ttl, callable $callback): array
    {
        $store = Cache::getStore();

        if (! $store instanceof LockProvider) {
            $payload = $this->normalise($callback());
            Cache::put($key, $payload, $ttl);

            return $payload;
        }

        // The lock lasts longer than the slowest view takes to build, so a holder that is
        // still working is not overtaken; a holder that died releases it this long afterwards
        // at worst, and waiters fall through to building it themselves in the meantime.
        $lock = Cache::lock($key.':build', (int) config('premier.kpi_build_lock_seconds', 30));

        try {
            $lock->block((int) config('premier.kpi_build_wait_seconds', 5));
        } catch (LockTimeoutException) {
            // The build ahead of this one is taking too long, or its holder died. Either way
            // this request answers rather than waits — but if a value appeared while it was
            // waiting, that value is the answer.
            $cached = Cache::get($key);

            return is_array($cached) ? $cached : $this->normalise($callback());
        }

        try {
            // The holder we waited for has filled the cache by now; this is the point of
            // having waited.
            $cached = Cache::get($key);

            if (is_array($cached)) {
                return $cached;
            }

            $payload = $this->normalise($callback());
            Cache::put($key, $payload, $ttl);

            return $payload;
        } finally {
            $lock->release();
        }
    }

    /**
     * Turn the object graph into the exact arrays the API serves.
     *
     * JsonSerializable is honoured, so Metric, Money, DateRange and Freshness each produce
     * their documented shape and nothing leaks its internals.
     *
     * @return array<string, mixed>
     */
    private function normalise(array $payload): array
    {
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode(
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        return $decoded;
    }
}
