<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\TaxPresentation;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A ranking set beside the period before it, over a ledger small enough to rank by hand.
 *
 * Three customers, one product, two months, all in KWD so no conversion is involved:
 *
 *                  May 2026      June 2026     change        change %
 *   Aseel            1.000         100.000      +99.000      +9,900.0
 *   Badr            90.000          80.000      −10.000         −11.11
 *   Carmel          50.000          60.000      +10.000         +20.00
 *
 * By June's revenue the order is Aseel, Badr, Carmel. By May's it is Badr, Carmel, Aseel —
 * which is the point of the fixture: ask for the top two of June and the two periods disagree
 * about which customers those are. A comparison that pages each period separately then pairs
 * what is left pairs Aseel with nothing and reports a customer who bought in May as new, and
 * carries Carmel in as a customer who stopped buying when Carmel grew by a fifth.
 */
final class ComparisonRankingTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private User $user;

    private ComparisonEngine $comparisons;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->companyId = $first->id;

        $brand = ProductBrand::query()->create([
            'name' => 'Nordmed', 'name_ar' => 'نوردميد', 'slug' => 'nordmed',
            'is_active' => true, 'sort_order' => 1,
        ])->id;

        $product = $this->product($connection->id, 911, 'Saline 500ml', $brand);

        $ledger = [
            ['2026-05-10', 201, 'Aseel Pharmacies', '1.000'],
            ['2026-05-12', 202, 'Badr Medical', '90.000'],
            ['2026-05-15', 203, 'Carmel Clinics', '50.000'],
            ['2026-06-10', 201, 'Aseel Pharmacies', '100.000'],
            ['2026-06-12', 202, 'Badr Medical', '80.000'],
            ['2026-06-15', 203, 'Carmel Clinics', '60.000'],
        ];

        $odooId = 7000;

        foreach ($ledger as [$date, $partner, $name, $net]) {
            $order = $this->order($connection->id, ++$odooId, 'SO/'.$odooId, $date, $partner, $name);
            $this->line($order, $product, $net);
        }

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->comparisons = app(ComparisonEngine::class);
    }

    // --------------------------------------------------------------- pairing

    #[Test]
    public function a_customer_outside_the_earlier_period_s_own_page_is_not_reported_as_new(): void
    {
        $rows = $this->rank(limit: 2)['rows'];

        self::assertCount(2, $rows, 'Two were asked for; two should come back.');

        $aseel = $this->row($rows, 'Aseel Pharmacies');

        self::assertSame('both', $aseel['present_in'], 'Aseel bought 1.000 in May. It is not a new customer.');
        self::assertSame('1.000', $this->figure($aseel, 'comparison'));
        self::assertSame('99.000', $this->figure($aseel, 'absolute'));
    }

    #[Test]
    public function a_customer_below_the_cut_is_not_carried_in_as_one_who_stopped_buying(): void
    {
        $rows = $this->rank(limit: 2)['rows'];

        foreach ($rows as $row) {
            self::assertNotSame(
                'Carmel Clinics',
                $row['labels']['customer'] ?? null,
                'Carmel is third by June revenue and grew by a fifth; it belongs on neither page nor in the lost column.',
            );
        }
    }

    #[Test]
    public function the_count_of_groups_covers_both_periods(): void
    {
        $answer = $this->rank(limit: 2);

        self::assertSame(3, $answer['total_groups'], 'Three customers traded across the two periods.');
    }

    #[Test]
    public function the_page_is_the_top_of_the_whole_ranking_and_not_of_a_page(): void
    {
        $rows = $this->rank(limit: 2)['rows'];

        self::assertSame('Aseel Pharmacies', $rows[0]['labels']['customer']);
        self::assertSame('Badr Medical', $rows[1]['labels']['customer']);
    }

    // -------------------------------------------------------- ranking by change

    #[Test]
    public function a_ranking_by_movement_is_ordered_by_the_movement_itself(): void
    {
        $rows = $this->rank(limit: 2, sort: 'change:revenue')['rows'];

        self::assertSame('Aseel Pharmacies', $rows[0]['labels']['customer'], '+99.000 is the largest rise.');
        self::assertSame('Carmel Clinics', $rows[1]['labels']['customer'], '+10.000 is the next.');
    }

    #[Test]
    public function the_steepest_fall_is_the_bottom_of_the_same_ranking(): void
    {
        $rows = $this->rank(limit: 1, sort: 'change:revenue', direction: 'asc')['rows'];

        self::assertSame('Badr Medical', $rows[0]['labels']['customer']);
        self::assertSame('-10.000', $this->figure($rows[0], 'absolute'));
    }

    #[Test]
    public function a_ranking_by_percentage_is_not_the_same_ranking_as_by_amount(): void
    {
        $byAmount = $this->rank(limit: 3, sort: 'change:revenue')['rows'];
        $byPercent = $this->rank(limit: 3, sort: 'change_percent:revenue')['rows'];

        // Aseel leads both. Below it the two orders agree here, but the figures must not:
        // Carmel rose by 10.000, which is a fifth; Badr fell by 10.000, which is a ninth.
        self::assertSame('Aseel Pharmacies', $byAmount[0]['labels']['customer']);
        self::assertSame('Aseel Pharmacies', $byPercent[0]['labels']['customer']);
        self::assertSame('9900.00', $this->figure($byPercent[0], 'percent'));
        self::assertSame('20.00', $this->figure($this->row($byPercent, 'Carmel Clinics'), 'percent'));
    }

    // ------------------------------------------------------------- refusals

    #[Test]
    public function a_movement_cannot_be_ranked_on_without_a_period_to_compare_against(): void
    {
        $this->expectException(InvalidAnalyticsQuery::class);

        $this->comparisons->run(
            $this->ask(['revenue'], ['customer'], 'change:revenue', 'desc', 2),
            $this->context(),
            ComparisonMode::NONE,
        );
    }

    #[Test]
    public function the_engine_that_knows_one_period_refuses_to_rank_by_movement(): void
    {
        $this->expectException(InvalidAnalyticsQuery::class);

        app(QueryEngine::class)->run(
            $this->ask(['revenue'], ['customer'], 'change:revenue', 'desc', 2),
            $this->context(),
        );
    }

    #[Test]
    public function a_movement_of_a_metric_that_was_not_asked_for_is_refused(): void
    {
        $this->expectException(InvalidAnalyticsQuery::class);

        $this->ask(['revenue'], ['customer'], 'change:gross_profit', 'desc', 2);
    }

    #[Test]
    public function a_movement_of_something_that_is_not_a_metric_is_refused(): void
    {
        $this->expectException(InvalidAnalyticsQuery::class);

        $this->ask(['revenue'], ['customer'], 'change:revenue; drop table', 'desc', 2);
    }

    // -------------------------------------------------------------- plumbing

    /** @return array<string, mixed> */
    private function rank(int $limit, string $sort = 'revenue', string $direction = 'desc'): array
    {
        return $this->comparisons->run(
            $this->ask(['revenue'], ['customer'], $sort, $direction, $limit),
            $this->context(),
            ComparisonMode::PREVIOUS,
        );
    }

    /**
     * The share of the overall movement a group accounts for, and the figures it cannot be.
     *
     * `ComparisonEngine::shareOfChange()` says in its own docblock that the figure is *"only
     * meaningful for an additive measure: the parts of a margin do not add up to the change in
     * the margin, so the share is withheld rather than invented"* — and then computed it for
     * every metric whose delta happened to be available, the aggregation class sitting unused
     * in a variable two lines above the call.
     *
     * An average order value is a ratio. Aseel's rose from 1.000 to 100.000 while the company
     * average barely moved, and dividing the one change by the other produced a percentage of
     * a quantity that does not decompose: averages of parts do not add to the average of the
     * whole, so there is no whole for a part to be a share of. Revenue does decompose, so the
     * share is real there and is asserted here too — a withheld-everything fix would pass a
     * one-sided test.
     */
    #[Test]
    public function a_share_of_the_movement_is_only_offered_where_the_parts_add_up(): void
    {
        $paired = $this->comparisons->run(
            $this->ask(['revenue', 'average_order_value'], ['customer'], 'revenue', 'desc', 10),
            $this->context(),
            ComparisonMode::PREVIOUS,
        );

        $aseel = $this->row($paired['rows'], 'Aseel Pharmacies');

        // Revenue: +99.000 of a company-wide +99.000 movement, so the share is the whole of it.
        self::assertNotNull(
            $aseel['metrics']['revenue']['share_of_change'] ?? null,
            'revenue is additive, so a share of the change is a real figure',
        );

        self::assertNull(
            $aseel['metrics']['average_order_value']['share_of_change'] ?? null,
            'an average is not a part of a larger average, so it has no share of the change',
        );
    }

    /** One side of a paired row's revenue, as the string it was measured to. */
    private function figure(array $row, string $side): ?string
    {
        $metric = $row['metrics']['revenue'][$side] ?? null;

        if (! $metric instanceof Metric || ! $metric->isAvailable()) {
            return null;
        }

        return $metric->money()?->toResponseString() ?? (string) $metric->value;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function row(array $rows, string $label): array
    {
        foreach ($rows as $row) {
            if (($row['labels']['customer'] ?? null) === $label) {
                return $row;
            }
        }

        self::fail("No row for '{$label}'. Rows: ".implode(', ', array_map(
            static fn (array $r): string => (string) ($r['labels']['customer'] ?? '?'),
            $rows,
        )));
    }

    /** @param list<string> $metrics @param list<string> $dimensions */
    private function ask(array $metrics, array $dimensions, ?string $sort, string $direction, int $limit): AnalyticsQuery
    {
        return AnalyticsQuery::fromArray([
            'metrics' => $metrics,
            'dimensions' => $dimensions,
            'tax' => TaxPresentation::EXCLUDING,
            'sort' => $sort,
            'direction' => $direction,
            'limit' => $limit,
            'totals' => true,
        ], $this->user, $this->range());
    }

    private function context(): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
            $this->range(),
            'KWD',
        );
    }

    private function range(): DateRange
    {
        return DateRange::of('2026-06-01', '2026-06-30');
    }

    private function product(int $connectionId, int $odooId, string $name, int $brandId): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $odooId,
            'company_id' => null,
            'name' => $name,
            'default_code' => 'SKU-'.$odooId,
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'product_brand_id' => $brandId,
            'list_price' => '5.000',
            'standard_price' => '3.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function order(int $connectionId, int $odooId, string $name, string $date, int $partnerOdooId, string $partnerName): SalesOrder
    {
        return SalesOrder::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId,
            'partner_name' => $partnerName,
            'date_order' => $date.' 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '0',
            'amount_tax' => '0',
            'amount_total' => '0',
            'salesperson_odoo_id' => 7,
            'salesperson_name' => 'Noura',
            'synced_at' => now(),
        ]);
    }

    private function line(SalesOrder $order, Product $product, string $net): SalesOrderItem
    {
        static $odooId = 80000;

        return SalesOrderItem::query()->create([
            'odoo_connection_id' => $order->odoo_connection_id,
            'odoo_id' => ++$odooId,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'product_brand_id' => $product->product_brand_id,
            'name' => $product->name,
            'product_uom_qty' => '1',
            'qty_delivered' => '1',
            'qty_invoiced' => '1',
            'price_unit' => $net,
            'discount' => '0',
            'price_subtotal' => $net,
            'price_tax' => '0',
            'price_total' => $net,
            'purchase_price' => '1.000',
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }
}
