<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\TaxPresentation;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\UnitOfMeasure;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The engine's arithmetic, checked against a ledger small enough to add up by hand.
 *
 * Everything below is in KWD, the company's own currency, so no conversion is involved and any
 * discrepancy belongs to the engine. Five order lines across three orders, two customers, three
 * products and two brands:
 *
 *   SO1  2 Jun  C1   P1  10 Units  @ 5.000            net  50.000  tax 2.500  cost 3.000/u
 *   SO1  2 Jun  C1   P2   2 Units  @ 20.000  -10%     net  36.000  tax 1.800  cost 14.000/u
 *   SO2 10 Jun  C2   P1   5 Units  @ 5.000            net  25.000  tax 1.250  cost 3.000/u
 *   SO2 10 Jun  C2   P3   3 Cartons @ 12.000          net  36.000  tax 1.800  cost NOT RECORDED
 *   SO3 20 Jun  C1   P2   1 Unit   @ 20.000           net  20.000  tax 1.000  cost 14.000/u
 *
 *   Revenue net            50 + 36 + 25 + 36 + 20   = 167.000
 *   Recorded tax          2.5 + 1.8 + 1.25 + 1.8 + 1 =   8.350
 *   Revenue including tax                            = 175.350
 *   List value before discount  50 + 40 + 25 + 36 + 20 = 171.000
 *   Discount                                         =   4.000
 *   Cost of the four costed lines  30 + 28 + 15 + 14  =  87.000
 *   Revenue of those four lines    50 + 36 + 25 + 20  = 131.000
 *   Gross profit                                     =  44.000
 *   Gross margin           44 / 131                   =  33.59%
 *   Ordered quantity       10 + 2 + 5 + 3 + 1         =  21  (two unit categories: not a total)
 *   Distinct orders                                   =   3
 *   Distinct customers                                =   2
 */
final class QueryEngineTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $brandOil;

    private int $brandDates;

    private UnitOfMeasure $unitPiece;

    private UnitOfMeasure $unitDozen;

    private UnitOfMeasure $unitCarton;

    private SalesOrder $lastOrder;

    private Product $oilBottle;

    private Product $oilFiveLitre;

    private User $user;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->companyId = $first->id;

        $this->brandOil = ProductBrand::query()->create(['name' => 'Olive House', 'name_ar' => 'بيت الزيتون', 'slug' => 'olive-house', 'is_active' => true, 'sort_order' => 1])->id;
        $this->brandDates = ProductBrand::query()->create(['name' => 'Date Garden', 'name_ar' => 'بستان التمر', 'slug' => 'date-garden', 'is_active' => true, 'sort_order' => 2])->id;

        // Odoo's own unit table, two categories deep: pieces convert into each other, a carton
        // of dates does not convert into a bottle of oil, and nothing here guesses that it does.
        $this->unitPiece = $this->unit($connection->id, 1, 'Units', 1, 'Unit', '1', '1', 'reference');
        $this->unitDozen = $this->unit($connection->id, 2, 'Dozens', 1, 'Unit', '0.083333333333', '12', 'bigger');
        $this->unitCarton = $this->unit($connection->id, 9, 'Cartons', 4, 'Carton', '1', '1', 'reference');

        $this->oilBottle = $p1 = $this->product($connection->id, 901, 'Olive Oil 1L', 'Units', $this->brandOil, $this->unitPiece);
        $this->oilFiveLitre = $p2 = $this->product($connection->id, 902, 'Olive Oil 5L', 'Units', $this->brandOil, $this->unitPiece);
        $p3 = $this->product($connection->id, 903, 'Dates Carton', 'Cartons', $this->brandDates, $this->unitCarton);

        $so1 = $this->order($connection->id, 5001, 'SO/2026/0001', '2026-06-02', 101, 'Gulf Trading');
        $so2 = $this->order($connection->id, 5002, 'SO/2026/0002', '2026-06-10', 102, 'Desert Markets');
        $this->lastOrder = $so3 = $this->order($connection->id, 5003, 'SO/2026/0003', '2026-06-20', 101, 'Gulf Trading');

        $this->line($so1, $p1, qty: '10', delivered: '10', price: '5.000', discount: '0', net: '50.000', tax: '2.500', cost: '3.000', uom: $this->unitPiece);
        $this->line($so1, $p2, qty: '2', delivered: '2', price: '20.000', discount: '10', net: '36.000', tax: '1.800', cost: '14.000', uom: $this->unitPiece);
        $this->line($so2, $p1, qty: '5', delivered: '5', price: '5.000', discount: '0', net: '25.000', tax: '1.250', cost: '3.000', uom: $this->unitPiece);
        $this->line($so2, $p3, qty: '3', delivered: '0', price: '12.000', discount: '0', net: '36.000', tax: '1.800', cost: null, uom: $this->unitCarton);
        $this->line($so3, $p2, qty: '1', delivered: '0', price: '20.000', discount: '0', net: '20.000', tax: '1.000', cost: '14.000', uom: $this->unitPiece);

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    // ---------------------------------------------------------------- totals

    #[Test]
    public function the_headline_figures_are_the_ones_added_up_by_hand(): void
    {
        $result = $this->ask(['revenue', 'sales_tax', 'revenue_incl_tax', 'gross_sales', 'discount_amount', 'line_count', 'order_count', 'customer_count']);

        self::assertSame('167.000', $this->money($result->totals['revenue']));
        self::assertSame('8.350', $this->money($result->totals['sales_tax']));
        self::assertSame('175.350', $this->money($result->totals['revenue_incl_tax']));
        self::assertSame('171.000', $this->money($result->totals['gross_sales']));
        self::assertSame('4.000', $this->money($result->totals['discount_amount']));
        self::assertSame(5, $result->totals['line_count']->value);
        self::assertSame(3, $result->totals['order_count']->value);
        self::assertSame(2, $result->totals['customer_count']->value);
    }

    #[Test]
    public function net_plus_recorded_tax_equals_the_gross_figure(): void
    {
        $result = $this->ask(['revenue', 'sales_tax', 'revenue_incl_tax']);

        $net = $result->totals['revenue']->money();
        $tax = $result->totals['sales_tax']->money();

        self::assertSame(
            $result->totals['revenue_incl_tax']->money()->toResponseString(),
            $net->plus($tax)->toResponseString(),
            'Gross must be the net and the recorded tax, not a rate applied to the net.',
        );
    }

    // ------------------------------------------------------------ cost basis

    #[Test]
    public function profit_excludes_the_line_with_no_recorded_cost_and_says_so(): void
    {
        $result = $this->ask(['gross_profit', 'cost_of_sales', 'revenue_with_cost']);

        $profit = $result->totals['gross_profit'];

        self::assertSame(Metric::ESTIMATED, $profit->state, 'One of five lines carries no cost, so the figure is an estimate.');
        self::assertSame('44.000', $this->money($profit));
        self::assertSame('87.000', $this->money($result->totals['cost_of_sales']));
        self::assertSame('131.000', $this->money($result->totals['revenue_with_cost']));
        self::assertSame(4, $profit->meta['lines_with_cost']);
        self::assertSame(1, $profit->meta['lines_without_cost']);
        self::assertSame(80, $profit->meta['cost_coverage_percent']);
    }

    #[Test]
    public function the_uncosted_line_is_not_treated_as_pure_profit(): void
    {
        $result = $this->ask(['gross_profit', 'revenue']);

        // Were the uncosted line's 36.000 of revenue counted at zero cost, profit would read 80.000.
        self::assertNotSame('80.000', $this->money($result->totals['gross_profit']));
        self::assertSame('44.000', $this->money($result->totals['gross_profit']));
    }

    #[Test]
    public function margin_divides_profit_by_the_revenue_it_was_earned_on(): void
    {
        $result = $this->ask(['margin_percent']);

        // 44.000 / 131.000 = 33.587...%, not 44.000 / 167.000 = 26.35%.
        self::assertSame('33.59', (string) $result->totals['margin_percent']->value);
    }

    #[Test]
    public function a_group_with_no_recorded_cost_at_all_cannot_report_a_margin(): void
    {
        $result = $this->ask(['gross_profit', 'margin_percent'], dimensions: ['brand']);

        $dates = $this->rowByLabel($result, 'brand', 'Date Garden');

        self::assertFalse($dates->metrics['gross_profit']->isAvailable());
        self::assertSame('no_cost_basis', $dates->metrics['gross_profit']->reason);
        self::assertFalse($dates->metrics['margin_percent']->isAvailable());
    }

    // --------------------------------------------------------- aggregation classes

    #[Test]
    public function a_distinct_count_is_recounted_for_the_total_rather_than_summed(): void
    {
        $result = $this->ask(['customer_count'], dimensions: ['brand']);

        $oil = $this->rowByLabel($result, 'brand', 'Olive House');
        $dates = $this->rowByLabel($result, 'brand', 'Date Garden');

        self::assertSame(2, $oil->metrics['customer_count']->value);
        self::assertSame(1, $dates->metrics['customer_count']->value);

        // The rows add to three. The truth is two: one customer bought from both brands.
        self::assertSame(2, $result->totals['customer_count']->value);
    }

    #[Test]
    public function a_margin_total_is_not_the_average_of_the_rows(): void
    {
        $result = $this->ask(['margin_percent'], dimensions: ['customer']);

        $values = [];

        foreach ($result->rows as $row) {
            if ($row->metrics['margin_percent']->isAvailable()) {
                $values[] = (float) (string) $row->metrics['margin_percent']->value;
            }
        }

        self::assertNotEmpty($values);
        $average = array_sum($values) / count($values);

        self::assertNotEqualsWithDelta(
            $average,
            (float) (string) $result->totals['margin_percent']->value,
            0.001,
            'A ratio must be recomputed from the totals, not averaged across the rows.',
        );
    }

    #[Test]
    public function a_balance_cannot_be_plotted_over_time(): void
    {
        $this->expectException(InvalidAnalyticsQuery::class);
        $this->expectExceptionMessageMatches('/balance, not a flow/');

        $this->analyticsQuery(['stock_quantity'], grain: Grain::MONTH);
    }

    // ------------------------------------------------------------ units of measure

    #[Test]
    public function pieces_and_cartons_do_not_add_up_to_a_quantity(): void
    {
        $quantity = $this->ask(['qty_ordered'])->totals['qty_ordered'];

        // 18 pieces and 3 cartons is not 21 of anything, and the figure Odoo itself refuses to
        // produce is not one this engine produces either.
        self::assertFalse($quantity->isAvailable());
        self::assertSame(Unavailable::UNITS_DO_NOT_CONVERT, $quantity->reason);
        self::assertStringContainsString('Cartons', (string) $quantity->detail);
        self::assertStringContainsString('Units', (string) $quantity->detail);
        self::assertSame(2, $quantity->meta['unit_categories']);
    }

    #[Test]
    public function a_single_unit_group_is_a_plain_number(): void
    {
        $result = $this->ask(['qty_ordered'], dimensions: ['brand']);

        $oil = $this->rowByLabel($result, 'brand', 'Olive House');

        self::assertSame(Metric::OK, $oil->metrics['qty_ordered']->state);
        self::assertSame('18', (string) $oil->metrics['qty_ordered']->value);
        self::assertSame(['Units'], $oil->metrics['qty_ordered']->meta['units']);
    }

    #[Test]
    public function two_units_of_one_category_are_converted_with_odoos_own_factor(): void
    {
        // One more oil line, in dozens. 18 pieces + 2 dozen = 42 pieces, not 20 of anything.
        $this->line(
            $this->lastOrder,
            $this->oilBottle,
            qty: '2', delivered: '0', price: '60.000', discount: '0', net: '120.000', tax: '6.000',
            cost: '36.000', uom: $this->unitDozen,
        );

        $oil = $this->rowByLabel($this->ask(['qty_ordered'], dimensions: ['brand']), 'brand', 'Olive House');
        $quantity = $oil->metrics['qty_ordered'];

        self::assertSame(Metric::OK, $quantity->state);
        self::assertSame(0, BigDecimal::of((string) $quantity->value)->compareTo(BigDecimal::of('42')), 'Got '.$quantity->value);
        self::assertSame('Units', $quantity->meta['converted_to']);
        self::assertEqualsCanonicalizing(['Units', 'Dozens'], $quantity->meta['converted_from']);
    }

    #[Test]
    public function a_line_whose_unit_the_mirror_cannot_place_downgrades_the_total(): void
    {
        // A line that arrived before `uom.uom` had synced: the unit is simply not known.
        $this->line(
            $this->lastOrder,
            $this->oilBottle,
            qty: '4', delivered: '0', price: '5.000', discount: '0', net: '20.000', tax: '1.000',
            cost: '12.000', uom: null,
        );

        $oil = $this->rowByLabel($this->ask(['qty_ordered'], dimensions: ['brand']), 'brand', 'Olive House');
        $quantity = $oil->metrics['qty_ordered'];

        self::assertSame(Metric::ESTIMATED, $quantity->state);
        self::assertSame('22', (string) $quantity->value);
        self::assertSame(1, $quantity->meta['lines_without_unit']);
        self::assertStringContainsString('carry no unit', (string) $quantity->basis);
    }

    #[Test]
    public function a_ranking_by_quantity_is_ordered_by_the_converted_figure_not_the_raw_sum(): void
    {
        // Two dozen of the 5L bottle, on top of the 3 single bottles already ordered. Raw that is
        // 5 against the 1L bottle's 15 and the 5L bottle comes last; converted it is 27 and it
        // comes first. A ranking sorted on the raw sum would print one order and show figures
        // that contradict it.
        $this->line(
            $this->lastOrder,
            $this->oilFiveLitre,
            qty: '2', delivered: '0', price: '240.000', discount: '0', net: '480.000', tax: '24.000',
            cost: '168.000', uom: $this->unitDozen,
        );

        $result = $this->ask(['qty_ordered'], dimensions: ['product'], sort: 'qty_ordered');
        $order = [];

        foreach ($result->rows as $row) {
            if ($row->metrics['qty_ordered']->isAvailable()) {
                $order[(string) ($row->labels['product'] ?? '?')] = (string) $row->metrics['qty_ordered']->value;
            }
        }

        // 27 pieces, 15 pieces, 3 cartons. Each product is one unit category, so each row keeps
        // its own unit; the ranking is by the figure each row actually shows.
        self::assertSame(['Olive Oil 5L', 'Olive Oil 1L', 'Dates Carton'], array_keys($order));
        self::assertSame(0, BigDecimal::of($order['Olive Oil 5L'])->compareTo(BigDecimal::of('27')));
        self::assertSame('15', $order['Olive Oil 1L']);
        self::assertSame('3', $order['Dates Carton']);
    }

    #[Test]
    public function a_mirror_that_knows_no_units_at_all_says_so_rather_than_claiming_pieces(): void
    {
        SalesOrderItem::query()->update(['uom_id' => null, 'uom_odoo_id' => null]);
        Product::query()->update(['uom_id' => null, 'uom_odoo_id' => null]);
        UnitOfMeasure::query()->delete();

        $quantity = $this->ask(['qty_ordered'])->totals['qty_ordered'];

        // The pre-V2.1 answer, kept deliberately: the sum of the recorded numbers, with nothing
        // asserted about what it counts. This is what an Odoo that does not expose `uom.uom`
        // looks like, and it must not read as a verified piece count.
        self::assertSame(Metric::OK, $quantity->state);
        self::assertSame('21', (string) $quantity->value);
        self::assertTrue($quantity->meta['units_unknown']);
        self::assertArrayNotHasKey('units', $quantity->meta);
    }

    // ------------------------------------------------------------------ cuts

    #[Test]
    public function revenue_by_customer_adds_back_to_the_total(): void
    {
        $result = $this->ask(['revenue', 'order_count'], dimensions: ['customer']);

        self::assertSame('106.000', $this->money($this->rowByLabel($result, 'customer', 'Gulf Trading')->metrics['revenue']));
        self::assertSame('61.000', $this->money($this->rowByLabel($result, 'customer', 'Desert Markets')->metrics['revenue']));
        self::assertSame(2, $this->rowByLabel($result, 'customer', 'Gulf Trading')->metrics['order_count']->value);
        self::assertSame('167.000', $this->money($result->totals['revenue']));
    }

    #[Test]
    public function a_daily_series_fills_the_days_nothing_was_sold(): void
    {
        $result = $this->ask(['revenue'], grain: Grain::DAY, limit: 40);

        self::assertCount(30, $result->rows, 'June has thirty days and every one of them is a point.');

        $byDay = [];

        foreach ($result->rows as $row) {
            $byDay[substr((string) $row->bucket, 0, 10)] = $this->money($row->metrics['revenue']);
        }

        self::assertSame('86.000', $byDay['2026-06-02']);
        self::assertSame('61.000', $byDay['2026-06-10']);
        self::assertSame('20.000', $byDay['2026-06-20']);
        self::assertSame('0.000', $byDay['2026-06-03'], 'A day with no orders earned zero, which is a true answer.');
    }

    #[Test]
    public function a_weekly_series_carries_the_same_money_as_the_period_it_covers(): void
    {
        /*
         * PostgreSQL's date_trunc('week', …) always floors to Monday and offers no choice.
         * The business week starts on Saturday here, so the SQL has to be shifted to land on
         * the same days as the axis PHP builds. When the two disagreed, every weekly bucket
         * read zero while the total read correctly — a trading month drawn as a flat line.
         */
        $result = $this->ask(['revenue', 'order_count'], grain: Grain::WEEK, limit: 40);

        $summed = BigDecimal::zero();
        $orders = 0;

        foreach ($result->rows as $row) {
            $summed = $summed->plus(BigDecimal::of($this->money($row->metrics['revenue'])));
            $orders += (int) $row->metrics['order_count']->value;
        }

        self::assertSame('167.000', (string) $summed->toScale(3), 'The weeks have to add up to the month.');
        self::assertSame(3, $orders, 'And so do the orders.');
    }

    #[Test]
    public function every_weekly_bucket_starts_on_the_business_week_start(): void
    {
        $result = $this->ask(['revenue'], grain: Grain::WEEK, limit: 40);

        self::assertNotEmpty($result->rows);

        foreach ($result->rows as $row) {
            self::assertSame(
                BusinessTime::weekStartsOn(),
                CarbonImmutable::parse((string) $row->bucket)->dayOfWeek,
                "The week labelled {$row->bucket} does not begin on the business week start.",
            );
        }
    }

    #[Test]
    public function switching_the_metric_reorders_the_ranking(): void
    {
        $byRevenue = $this->ask(['revenue'], dimensions: ['product'], sort: 'revenue');
        $byQuantity = $this->ask(['qty_ordered'], dimensions: ['product'], sort: 'qty_ordered');

        // By money: Oil 1L 75.000, Oil 5L 56.000, Dates 36.000.
        self::assertSame(
            ['Olive Oil 1L', 'Olive Oil 5L', 'Dates Carton'],
            array_map(static fn ($r) => $r->labels['product'], $byRevenue->rows),
        );

        // By units: Oil 1L 15, then Oil 5L and Dates on 3 apiece — the second and third places swap
        // hands depending on which measure the owner is looking at.
        self::assertSame('Olive Oil 1L', $byQuantity->rows[0]->labels['product']);
        self::assertSame('15', (string) $byQuantity->rows[0]->metrics['qty_ordered']->value);
        self::assertSame('3', (string) $byQuantity->rows[1]->metrics['qty_ordered']->value);
        self::assertSame('3', (string) $byQuantity->rows[2]->metrics['qty_ordered']->value);
        self::assertNotSame(
            $byRevenue->rows[1]->labels['product'],
            $byQuantity->rows[1]->labels['product'],
            'Second place by revenue is not second place by units.',
        );
    }

    #[Test]
    public function two_groups_with_the_same_figure_come_back_in_the_same_order_every_time(): void
    {
        // Oil 5L and Dates both sold 3. Without a tie-break the database's row order decides, and a
        // second page of a ranking can repeat or skip a row the first page already showed.
        $first = $this->ask(['qty_ordered'], dimensions: ['product'], sort: 'qty_ordered');
        $second = $this->ask(['qty_ordered'], dimensions: ['product'], sort: 'qty_ordered');

        $order = static fn ($result): array => array_map(static fn ($r) => $r->labels['product'], $result->rows);

        self::assertSame($order($first), $order($second));
        self::assertSame(['Olive Oil 1L', 'Dates Carton', 'Olive Oil 5L'], $order($first));
    }

    #[Test]
    public function paging_a_ranking_never_repeats_or_skips_a_row(): void
    {
        $page1 = $this->ask(['qty_ordered'], dimensions: ['product'], sort: 'qty_ordered', limit: 2);
        $page2 = $this->engine->run(
            AnalyticsQuery::fromArray([
                'metrics' => ['qty_ordered'], 'dimensions' => ['product'],
                'sort' => 'qty_ordered', 'direction' => 'desc', 'limit' => 2, 'offset' => 2,
            ], $this->user, $this->range()),
            MetricContext::from(app(CompanyContext::class)->resolve($this->user, [$this->companyId]), $this->range(), 'KWD'),
        );

        $labels = [
            ...array_map(static fn ($r) => $r->labels['product'], $page1->rows),
            ...array_map(static fn ($r) => $r->labels['product'], $page2->rows),
        ];

        self::assertCount(3, $labels);
        self::assertSame($labels, array_values(array_unique($labels)));
        self::assertSame(3, $page1->totalGroups);
    }

    #[Test]
    public function the_ranking_is_over_every_group_not_just_the_page(): void
    {
        $result = $this->ask(['revenue'], dimensions: ['product'], sort: 'revenue', limit: 1);

        self::assertCount(1, $result->rows);
        self::assertSame(3, $result->totalGroups, 'Three products were ranked; one was returned.');
        self::assertSame('Olive Oil 1L', $result->rows[0]->labels['product']);
        self::assertSame('167.000', $this->money($result->totals['revenue']), 'The total covers all three, not the page.');
    }

    #[Test]
    public function sorting_ascending_returns_the_other_end_of_the_same_ranking(): void
    {
        $result = $this->ask(['revenue'], dimensions: ['product'], sort: 'revenue', direction: 'asc', limit: 1);

        self::assertSame('Dates Carton', $result->rows[0]->labels['product'], '36.000, the smallest of the three.');
    }

    // ------------------------------------------------------------------- tax switch

    #[Test]
    public function the_tax_switch_changes_which_column_comes_back_and_what_it_is_called(): void
    {
        $excluding = $this->ask(['revenue'], tax: TaxPresentation::EXCLUDING);
        $including = $this->ask(['revenue'], tax: TaxPresentation::INCLUDING);
        $taxOnly = $this->ask(['revenue'], tax: TaxPresentation::TAX_ONLY);
        $breakdown = $this->ask(['revenue'], tax: TaxPresentation::BREAKDOWN);

        self::assertSame(['revenue'], $excluding->metrics);
        self::assertSame(['revenue_incl_tax'], $including->metrics);
        self::assertSame(['sales_tax'], $taxOnly->metrics);
        self::assertSame(['revenue', 'revenue_incl_tax', 'sales_tax'], $breakdown->metrics);

        self::assertSame('167.000', $this->money($excluding->totals['revenue']));
        self::assertSame('175.350', $this->money($including->totals['revenue_incl_tax']));
        self::assertSame('8.350', $this->money($taxOnly->totals['sales_tax']));
    }

    #[Test]
    public function a_ranking_sorted_by_revenue_follows_the_tax_switch(): void
    {
        $result = $this->ask(['revenue'], dimensions: ['product'], sort: 'revenue', tax: TaxPresentation::INCLUDING, limit: 1);

        self::assertSame(['revenue_incl_tax'], $result->metrics);
        self::assertArrayHasKey('revenue_incl_tax', $result->rows[0]->metrics);
        self::assertSame('Olive Oil 1L', $result->rows[0]->labels['product']);
    }

    #[Test]
    public function every_column_the_tax_switch_shows_can_be_ranked_by_and_no_other(): void
    {
        foreach ([TaxPresentation::INCLUDING => ['revenue_incl_tax'], TaxPresentation::TAX_ONLY => ['sales_tax'], TaxPresentation::BREAKDOWN => ['revenue', 'revenue_incl_tax', 'sales_tax']] as $tax => $shown) {
            foreach ($shown as $column) {
                $rows = $this->ask(['revenue'], dimensions: ['product'], sort: $column, direction: 'asc', tax: $tax)->rows;
                $figures = array_map(static fn (ResultRow $row): float => (float) ($row->metrics[$column]->money()?->toResponseString() ?? '0'), $rows);
                $ranked = $figures;
                sort($ranked);

                self::assertGreaterThan(1, count($rows));
                self::assertSame($ranked, $figures, "{$column} under {$tax}");
            }
        }

        // Without the switch there is no such column, and what nobody sees nobody ranks by.
        $this->expectException(InvalidAnalyticsQuery::class);
        $this->ask(['revenue'], dimensions: ['product'], sort: 'sales_tax');
    }

    #[Test]
    public function the_tax_switch_does_not_touch_a_metric_that_has_no_tax_meaning(): void
    {
        $excluding = $this->ask(['order_count', 'qty_ordered'], tax: TaxPresentation::EXCLUDING);
        $including = $this->ask(['order_count', 'qty_ordered'], tax: TaxPresentation::INCLUDING);

        self::assertSame($excluding->metrics, $including->metrics);
        self::assertSame($excluding->totals['order_count']->value, $including->totals['order_count']->value);
    }

    #[Test]
    public function a_money_figure_with_no_gross_basis_stays_net_and_declares_that_it_did(): void
    {
        // The third class, and the one the audit found. `order_count` above is a count, so a
        // reader never wonders which side of tax it is on. An average order value is money,
        // computed from a net column, and has no gross sibling recorded anywhere in Odoo — so
        // under "including tax" it sits beside a gross revenue, unchanged, reading as the same
        // basis. The engine is right to leave it alone; what was missing is that it said so.
        $net = $this->ask(['revenue', 'average_order_value', 'margin_percent'], tax: TaxPresentation::EXCLUDING);
        $gross = $this->ask(['revenue', 'average_order_value', 'margin_percent'], tax: TaxPresentation::INCLUDING);

        self::assertSame(['revenue', 'average_order_value', 'margin_percent'], $net->metrics);
        self::assertSame(['revenue_incl_tax', 'average_order_value', 'margin_percent'], $gross->metrics);

        // Revenue moved; the other two did not, by a figure rather than by assertion of intent.
        self::assertSame('167.000', $this->money($net->totals['revenue']));
        self::assertSame('175.350', $this->money($gross->totals['revenue_incl_tax']));

        self::assertSame(
            $this->money($net->totals['average_order_value']),
            $this->money($gross->totals['average_order_value']),
            'An average order value has no gross basis and must not appear to have followed the switch.',
        );

        self::assertSame(
            $net->totals['margin_percent']->decimal(),
            $gross->totals['margin_percent']->decimal(),
            'A margin computed on net revenue and net cost cannot be restated gross.',
        );

        // And the declaration a reader is shown it by. Without these the figures are correct
        // and the table is still misleading, which is the whole of finding TAX-07.
        foreach (['average_order_value', 'margin_percent'] as $unmoved) {
            $definition = MetricRegistry::get($unmoved);

            self::assertFalse($definition->respondsToTaxSwitch);
            self::assertSame('net', $definition->taxBasis);
        }

        self::assertTrue(MetricRegistry::get('revenue')->respondsToTaxSwitch);
    }

    // ------------------------------------------------------------------ refusals

    #[Test]
    public function an_unknown_metric_is_refused_by_name(): void
    {
        $this->expectException(InvalidAnalyticsQuery::class);
        $this->expectExceptionMessage("Unknown metric 'profit_margin_v2'.");

        $this->analyticsQuery(['profit_margin_v2']);
    }

    #[Test]
    public function a_dimension_the_mirror_cannot_support_is_refused_with_a_reason(): void
    {
        try {
            $this->analyticsQuery(['revenue'], dimensions: ['warehouse']);
            self::fail('Expected the warehouse grouping to be refused for a sales metric.');
        } catch (InvalidAnalyticsQuery $e) {
            self::assertStringContainsString('cannot be cut by', $e->getMessage());
            self::assertStringContainsString('only recorded on: inventory', $e->getMessage());
            self::assertSame('dimensions', $e->field);
        }
    }

    #[Test]
    public function a_metric_the_reader_may_not_see_is_refused_with_403(): void
    {
        $reader = $this->userWith(['dashboard.view', 'sales.view'], [$this->companyId]);

        try {
            AnalyticsQuery::fromArray(['metrics' => ['gross_profit']], $reader, $this->range());
            self::fail('Expected the profit metric to be refused.');
        } catch (InvalidAnalyticsQuery $e) {
            self::assertSame(403, $e->status);
            self::assertStringContainsString('gross_profit', $e->getMessage());
        }
    }

    #[Test]
    public function a_ratio_is_refused_when_the_reader_cannot_see_the_profit_it_is_built_from(): void
    {
        $reader = $this->userWith(['dashboard.view', 'sales.view'], [$this->companyId]);

        try {
            AnalyticsQuery::fromArray(['metrics' => ['margin_percent']], $reader, $this->range());
            self::fail('Expected the margin to be refused for a reader who cannot see profit.');
        } catch (InvalidAnalyticsQuery $e) {
            self::assertSame(403, $e->status);
            self::assertStringContainsString('margin_percent', $e->getMessage());
        }
    }

    #[Test]
    public function every_member_of_a_tax_family_needs_the_same_permission(): void
    {
        // The tax switch swaps one metric for another behind the scenes. If the gross or the tax
        // form needed a permission the net form does not, flipping the switch would quietly widen
        // what a reader can see.
        foreach (MetricRegistry::ids() as $id) {
            $family = MetricRegistry::taxFamily($id);

            if ($family['gross'] === null) {
                continue;
            }

            $net = MetricRegistry::get($family['net'])->permission;

            foreach (array_filter([$family['gross'], $family['tax']]) as $relative) {
                self::assertSame(
                    $net,
                    MetricRegistry::get($relative)->permission,
                    "The tax family of '{$id}' does not share one permission.",
                );
            }
        }
    }

    /**
     * A metric that says it follows the tax switch has to have somewhere to switch to.
     *
     * `purchase_cost` declared `respondsToTaxSwitch: true` with no entry in `taxFamily()`, so
     * `underTax()` returned the net metric under every presentation — a reader who asked for
     * purchasing cost INCLUDING tax was served the net figure, and the three "stays net"
     * disclosures are keyed on the same flag, so every one of them said the switch had been
     * applied. `purchase_cost_incl_tax` existed the whole time and nothing pointed at it.
     *
     * Asserted over the whole registry rather than on that one id, because the defect was a flag
     * and a table disagreeing and the next metric to be added can disagree the same way.
     */
    #[Test]
    public function a_metric_that_responds_to_the_tax_switch_has_a_gross_form_to_switch_to(): void
    {
        foreach (MetricRegistry::all() as $metric) {
            if (! $metric->respondsToTaxSwitch) {
                continue;
            }

            $family = MetricRegistry::taxFamily($metric->id);

            self::assertNotNull(
                $family['gross'],
                "'{$metric->id}' declares respondsToTaxSwitch and taxFamily() gives it no gross "
                .'form, so the switch silently does nothing while the disclosures say it did.',
            );
            self::assertTrue(
                MetricRegistry::has((string) $family['gross']),
                "The gross form named for '{$metric->id}' is not a metric.",
            );

            // And the switch actually resolves to it, which is the behaviour the flag promises.
            self::assertSame(
                [$family['gross']],
                MetricRegistry::underTax($metric->id, TaxPresentation::INCLUDING),
                "Asking for '{$metric->id}' including tax did not reach its gross form.",
            );

            /*
             * A family with no tax member answers "tax alone" with its net figure, not with the
             * empty metric id. `purchase_cost` is the case: the tax figures are read from
             * `invoice_taxes`, a different fact source answering a different question, so there
             * is no purchase-tax metric to point at. `(string) null` would have resolved to
             * nothing at all.
             */
            self::assertNotSame(
                [''],
                MetricRegistry::underTax($metric->id, TaxPresentation::TAX_ONLY),
                "Asking for '{$metric->id}' as tax alone resolved to the empty metric id.",
            );

            foreach (MetricRegistry::underTax($metric->id, TaxPresentation::TAX_ONLY) as $resolved) {
                self::assertTrue(MetricRegistry::has($resolved));
            }
        }
    }

    #[Test]
    public function no_company_in_scope_yields_unavailable_rather_than_zero(): void
    {
        $stranger = $this->userWithEverything([]);
        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($stranger, []),
            $this->range(),
            'KWD',
        );

        $result = $this->engine->run($this->analyticsQuery(['revenue'], user: $stranger), $context);

        self::assertFalse($result->totals['revenue']->isAvailable());
        self::assertSame('no_company_in_scope', $result->totals['revenue']->reason);
        self::assertSame([], $result->rows);
    }

    // -------------------------------------------------------------------- meta

    #[Test]
    public function every_answer_states_the_conditions_that_produced_it(): void
    {
        $result = $this->ask(['revenue'], grain: Grain::MONTH);

        self::assertSame('KWD', $result->meta['currency']);
        self::assertSame(3, $result->meta['currency_decimals']);
        self::assertSame(Grain::MONTH, $result->meta['grain']);
        self::assertSame(TaxPresentation::EXCLUDING, $result->meta['tax']);
        self::assertSame([$this->companyId], $result->meta['companies']);
        self::assertArrayHasKey('sales_lines', $result->meta['sources']);
        self::assertStringContainsString('order date', $result->meta['sources']['sales_lines']['en']);
    }

    // ------------------------------------------------------------------ helpers

    /** @param list<string> $metrics @param list<string> $dimensions */
    private function ask(
        array $metrics,
        array $dimensions = [],
        ?string $grain = null,
        ?string $sort = null,
        string $direction = 'desc',
        int $limit = 20,
        string $tax = TaxPresentation::EXCLUDING,
    ): QueryResult {
        return $this->engine->run(
            $this->analyticsQuery($metrics, $dimensions, $grain, $sort, $direction, $limit, $tax),
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
                $this->range(),
                'KWD',
            ),
        );
    }

    /** @param list<string> $metrics @param list<string> $dimensions */
    private function analyticsQuery(
        array $metrics,
        array $dimensions = [],
        ?string $grain = null,
        ?string $sort = null,
        string $direction = 'desc',
        int $limit = 20,
        string $tax = TaxPresentation::EXCLUDING,
        ?User $user = null,
    ): AnalyticsQuery {
        return AnalyticsQuery::fromArray([
            'metrics' => $metrics,
            'dimensions' => $dimensions,
            'grain' => $grain,
            'sort' => $sort,
            'direction' => $direction,
            'limit' => $limit,
            'tax' => $tax,
        ], $user ?? $this->user, $this->range());
    }

    private function range(): DateRange
    {
        return DateRange::of('2026-06-01', '2026-06-30');
    }

    private function money(Metric $metric): string
    {
        self::assertNotNull($metric->money(), 'Expected a money figure, got '.$metric->state.'.');

        return $metric->money()->toResponseString();
    }

    private function rowByLabel(QueryResult $result, string $dimension, string $label): ResultRow
    {
        foreach ($result->rows as $row) {
            if (($row->labels[$dimension] ?? null) === $label) {
                return $row;
            }
        }

        self::fail("No row labelled '{$label}' for dimension '{$dimension}'.");
    }

    private function unit(
        int $connectionId,
        int $odooId,
        string $name,
        int $categoryOdooId,
        string $categoryName,
        string $factor,
        string $factorInv,
        string $type,
    ): UnitOfMeasure {
        return UnitOfMeasure::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $odooId,
            'name' => $name,
            'category_odoo_id' => $categoryOdooId,
            'category_name' => $categoryName,
            'factor' => $factor,
            'factor_inv' => $factorInv,
            'rounding' => '0.010000',
            'uom_type' => $type,
            // What the post-sync pass would fill in; set here because these tests exercise the
            // engine, not the sync.
            'reference_name' => $categoryOdooId === 1 ? 'Units' : $name,
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function product(int $connectionId, int $odooId, string $name, string $uom, int $brandId, ?UnitOfMeasure $unit = null): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $odooId,
            'uom_id' => $unit?->id,
            'uom_odoo_id' => $unit?->odoo_id,
            'company_id' => null,
            'name' => $name,
            'default_code' => 'SKU-'.$odooId,
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => $uom,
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
            'invoice_status' => 'to invoice',
            'delivery_status' => 'partially',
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

    private function line(
        SalesOrder $order,
        Product $product,
        string $qty,
        string $delivered,
        string $price,
        string $discount,
        string $net,
        string $tax,
        ?string $cost,
        ?UnitOfMeasure $uom = null,
    ): SalesOrderItem {
        static $odooId = 60000;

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
            'uom_id' => $uom?->id,
            'uom_odoo_id' => $uom?->odoo_id,
            'product_uom_qty' => $qty,
            'qty_delivered' => $delivered,
            'qty_invoiced' => '0',
            'price_unit' => $price,
            'discount' => $discount,
            'price_subtotal' => $net,
            'price_total' => (string) BigDecimal::of($net)->plus(BigDecimal::of($tax)),
            'price_tax' => $tax,
            'purchase_price' => $cost,
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }
}
