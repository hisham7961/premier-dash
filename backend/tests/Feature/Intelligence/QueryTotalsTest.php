<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Models\Company;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The totals row says what the whole period came to, and is worked out once.
 *
 * A totals row is the same question asked without the grouping. When the question had no
 * grouping to begin with there is nothing to re-ask, so the engine reuses the row it already
 * computed instead of running an identical aggregation a second time. On the benchmark dataset
 * that second aggregation cost 211 ms, and the insights screen paid it for every ungrouped
 * figure its detectors asked for.
 *
 * Reusing a row is only safe if the row really is the total, so the two halves are pinned
 * separately: that the statement count stops doubling, and — the half that matters — that a
 * total is still the whole period when the answer is grouped, paged, or cut to a time axis.
 * A totals row that quietly became "the first group" or "this page" would be a wrong figure on
 * every screen that shows one.
 */
final class QueryTotalsTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private Company $company;

    private Product $product;

    private User $user;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->company = $first;

        $this->product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 771,
            'company_id' => null,
            'name' => 'Olive Oil 1L',
            'default_code' => 'SKU-771',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '5.000',
            'standard_price' => '1.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);

        // Two customers across two months, so a grouped answer, a paged answer and a monthly
        // axis all have more than one row to add up.
        $this->order('2026-06-05', '100.000', 'Gulf Trading', 501);
        $this->order('2026-06-18', '40.000', 'Desert Markets', 502);
        $this->order('2026-07-09', '7.000', 'Gulf Trading', 501);

        $this->user = $this->userWithEverything([$this->company->id]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    #[Test]
    public function an_ungrouped_total_is_the_row_the_engine_already_worked_out(): void
    {
        $result = $this->ask(['totals' => true]);

        self::assertCount(1, $result->rows);
        self::assertSame(
            $this->revenue($result->rows[0]->metrics),
            $this->revenue($result->totals),
            'The totals row and the only row are answers to the same question.',
        );
        self::assertSame('147.000', $this->revenue($result->totals));
    }

    #[Test]
    public function an_ungrouped_total_is_not_aggregated_twice(): void
    {
        self::assertSame(
            1,
            $this->aggregations(fn (): QueryResult => $this->ask(['totals' => true])),
            'One question with no grouping is one aggregation, not one for the row and another '
            .'for the total.',
        );
    }

    #[Test]
    public function a_grouped_total_is_the_whole_period_and_not_the_biggest_group(): void
    {
        $result = $this->ask([
            'dimensions' => ['customer'], 'sort' => 'revenue', 'direction' => 'desc', 'totals' => true,
        ]);

        self::assertCount(2, $result->rows);
        self::assertSame('107.000', $this->revenue($result->rows[0]->metrics));
        self::assertSame('147.000', $this->revenue($result->totals));
    }

    #[Test]
    public function a_paged_total_is_the_whole_period_and_not_the_page(): void
    {
        $result = $this->ask([
            'dimensions' => ['customer'], 'sort' => 'revenue', 'direction' => 'desc',
            'limit' => 1, 'totals' => true,
        ]);

        self::assertCount(1, $result->rows, 'One row on the page.');
        self::assertSame(2, $result->totalGroups, 'Two groups behind it.');
        self::assertSame('147.000', $this->revenue($result->totals));
    }

    #[Test]
    public function a_total_across_a_time_axis_is_the_whole_period_and_not_one_bucket(): void
    {
        $result = $this->ask(['grain' => 'month', 'totals' => true]);

        self::assertCount(2, $result->rows, 'June and July.');
        self::assertSame('147.000', $this->revenue($result->totals));
    }

    #[Test]
    public function a_caller_that_asks_for_no_total_is_not_charged_for_one(): void
    {
        $withTotals = $this->aggregations(fn (): QueryResult => $this->ask([
            'dimensions' => ['customer'], 'totals' => true,
        ]));
        $without = $this->aggregations(fn (): QueryResult => $this->ask([
            'dimensions' => ['customer'], 'totals' => false,
        ]));

        self::assertSame(2, $withTotals, 'The grouped rows, then the period without the grouping.');
        self::assertSame(1, $without, 'The grouped rows alone.');
    }

    #[Test]
    public function a_period_with_nothing_in_it_still_answers_with_a_total(): void
    {
        $result = $this->engine->run(
            AnalyticsQuery::fromArray(['metrics' => ['revenue'], 'totals' => true], $this->user, DateRange::of('2026-09-01', '2026-09-30')),
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->company->id]),
                DateRange::of('2026-09-01', '2026-09-30'),
                'KWD',
            ),
        );

        self::assertArrayHasKey('revenue', $result->totals);
        self::assertSame('0.000', $this->revenue($result->totals));
    }

    /**
     * How many times the fact table was aggregated for revenue while the callback ran.
     *
     * Counted from the statements themselves rather than from a flag on the engine, so the test
     * fails if the engine goes back to asking twice however it comes to do so.
     */
    private function aggregations(callable $run): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $run();
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        return count(array_filter(
            $log,
            static fn (array $q): bool => str_contains($q['query'], 'as m_revenue'),
        ));
    }

    /** @param array<string, mixed> $overrides */
    private function ask(array $overrides): QueryResult
    {
        $range = DateRange::of('2026-06-01', '2026-07-31');

        return $this->engine->run(
            AnalyticsQuery::fromArray(['metrics' => ['revenue'], ...$overrides], $this->user, $range),
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->company->id]),
                $range,
                'KWD',
            ),
        );
    }

    /** @param array<string, mixed> $metrics */
    private function revenue(array $metrics): string
    {
        $metric = $metrics['revenue'] ?? null;
        self::assertNotNull($metric, 'Expected a revenue figure.');
        self::assertNotNull($metric->money(), 'Expected revenue to be available, got '.$metric->state.'.');

        return $metric->money()->toResponseString();
    }

    private function order(string $date, string $net, string $customer, int $partnerOdooId): void
    {
        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7700 + $partnerOdooId + (int) str_replace('-', '', substr($date, 5, 5)),
            'company_id' => $this->company->id,
            'name' => 'SO/'.$date.'/'.$partnerOdooId,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId,
            'partner_name' => $customer,
            'date_order' => $date.' 09:00:00',
            'state' => 'sale',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => $net,
            'amount_tax' => '0.000',
            'amount_total' => $net,
            'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $order->odoo_id,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'name' => 'Olive Oil 1L',
            'product_uom_qty' => '1',
            'qty_delivered' => '1',
            'qty_invoiced' => '1',
            'price_unit' => $net,
            'discount' => '0',
            'price_subtotal' => $net,
            'price_total' => $net,
            'purchase_price' => '1.000',
            'currency_code' => 'KWD',
            'sequence' => 1,
            'order_date' => $date.' 09:00:00',
            'synced_at' => now(),
        ]);
    }
}
