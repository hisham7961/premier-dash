<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Intelligence\Forecast\ForecastMethod;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SyncCheckpoint;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * `GET /api/v1/analytics/forecast` — a projection over the engine's own answer.
 *
 * The arithmetic is proved in `ForecastEngineTest` against hand-computed series. What is held
 * here is everything around it: that the history comes from the one engine rather than a
 * second query, that a reader without the permission is refused, that the companies the
 * reader may not see do not reach the projection, and that a question with too little
 * history says so instead of drawing a line.
 */
final class ForecastApiTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $otherCompanyId;

    private int $connectionId;

    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $this->productId = Product::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 901, 'company_id' => null,
            'name' => 'Dates 1kg', 'default_code' => 'DAT-1K', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '10.000',
            'standard_price' => '6.000', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ])->id;

        // Fourteen months rising by exactly 100 a month in the first company, so the right
        // answer is known before the engine is asked, and a flat 50 a month in the second so
        // that a reader who may not see it would get a visibly different line.
        for ($month = 0; $month < 14; $month++) {
            $date = sprintf('2025-%02d-15 10:00:00', ($month % 12) + 1);
            $year = 2025 + intdiv($month, 12);
            $date = sprintf('%04d-%02d-15 10:00:00', $year, ($month % 12) + 1);

            $this->order($this->companyId, 7000 + $month, (string) (1000 + $month * 100), $date);
            $this->order($this->otherCompanyId, 7500 + $month, '50.000', $date);
        }
    }

    private function order(
        int $companyId,
        int $odooId,
        string $amount,
        string $date,
        ?int $productId = null,
        ?int $productOdooId = null,
    ): void {
        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => $companyId,
            'name' => 'SO/'.$odooId, 'partner_odoo_id' => 900 + $companyId,
            'commercial_partner_odoo_id' => 900 + $companyId, 'partner_name' => 'Customer '.$companyId,
            'date_order' => $date, 'state' => 'sale', 'invoice_status' => 'to invoice',
            'delivery_status' => 'full', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => $amount, 'amount_tax' => '0', 'amount_total' => $amount, 'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId * 10,
            'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id, 'company_id' => $companyId,
            'product_id' => $productId ?? $this->productId,
            'product_odoo_id' => $productOdooId ?? 901, 'name' => 'Dates 1kg',
            'product_uom_qty' => '1', 'qty_delivered' => '1', 'qty_invoiced' => '0',
            'price_unit' => $amount, 'discount' => '0', 'price_subtotal' => $amount,
            'price_total' => $amount, 'price_tax' => '0', 'purchase_price' => '6.000',
            'currency_code' => 'KWD', 'sequence' => 10, 'order_date' => $date, 'synced_at' => now(),
        ]);
    }

    /**
     * A second product selling a flat 200 a month over the same fourteen months, on orders of
     * its own so that every order total still equals the lines under it.
     */
    private function secondProductSellingAFlatAmount(?int $companyId = null): int
    {
        $companyId ??= $this->companyId;

        $product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 902 + $companyId, 'company_id' => null,
            'name' => 'Cardamom 100g', 'default_code' => 'CAR-100', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '4.000',
            'standard_price' => '2.000', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ]);

        for ($month = 0; $month < 14; $month++) {
            $date = sprintf('%04d-%02d-15 11:00:00', 2025 + intdiv($month, 12), ($month % 12) + 1);
            $this->order($companyId, 8000 + $companyId * 100 + $month, '200.000', $date, $product->id, $product->odoo_id);
        }

        return $product->id;
    }

    /**
     * @param  list<array{value: string}>  $points
     * @return list<string>
     */
    private function values(array $points): array
    {
        return array_map(
            static fn (array $point): string => (string) BigDecimal::of($point['value'])->toScale(3, RoundingMode::HalfUp),
            $points,
        );
    }

    private function ask(array $extra = []): TestResponse
    {
        return $this->getJson('/api/v1/analytics/forecast?'.http_build_query([
            'metric' => 'revenue',
            'grain' => 'month',
            'horizon' => 3,
            'range' => 'custom',
            'start' => '2025-01-01',
            'end' => '2026-02-28',
            ...$extra,
        ]));
    }

    /**
     * More daily buckets than one page of the engine holds.
     *
     * `ForecastRequest::historyQuery()` asks for `AnalyticsQuery::MAX_LIMIT` buckets — 500 —
     * in ascending order, under a comment saying the engine's default page *"would silently
     * truncate a two-year monthly history"*. 500 is enough for two years of months and not for
     * two years of days, and ascending means the page that survives is the **oldest** 500: a
     * projection fitted on the first 500 days of a 600-day history, with the most recent 100
     * days — the ones a forecast is actually about — never read.
     *
     * 600 days, each one trading, rising by a dinar a day. If the history reaches the window's
     * last day the engine gave us the recent end; if it stops around day 500 it gave us the
     * ancient end and called it a forecast.
     */
    private function sixHundredDailyOrders(): void
    {
        $rows = [];
        $items = [];
        $day = CarbonImmutable::parse('2025-01-01');

        for ($i = 0; $i < 600; $i++) {
            $date = $day->addDays($i)->format('Y-m-d').' 10:00:00';
            $amount = (string) (100 + $i).'.000';
            $odooId = 20000 + $i;

            $rows[] = [
                'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
                'company_id' => $this->companyId, 'name' => 'SO/'.$odooId,
                'partner_odoo_id' => 900 + $this->companyId,
                'commercial_partner_odoo_id' => 900 + $this->companyId,
                'partner_name' => 'Customer '.$this->companyId,
                'date_order' => $date, 'state' => 'sale', 'invoice_status' => 'to invoice',
                'delivery_status' => 'full', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
                'amount_untaxed' => $amount, 'amount_tax' => '0', 'amount_total' => $amount,
                'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ];
        }

        DB::table('sales_orders')->insert($rows);

        foreach (DB::table('sales_orders')
            ->where('odoo_id', '>=', 20000)->get(['id', 'odoo_id', 'amount_total', 'date_order']) as $order) {
            $items[] = [
                'odoo_connection_id' => $this->connectionId, 'odoo_id' => (int) $order->odoo_id * 10,
                'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id,
                'company_id' => $this->companyId, 'product_id' => $this->productId,
                'product_odoo_id' => 901, 'name' => 'Dates 1kg',
                'product_uom_qty' => '1', 'qty_delivered' => '1', 'qty_invoiced' => '0',
                'price_unit' => $order->amount_total, 'discount' => '0',
                'price_subtotal' => $order->amount_total, 'price_total' => $order->amount_total,
                'price_tax' => '0', 'purchase_price' => '6.000', 'currency_code' => 'KWD',
                'sequence' => 10, 'order_date' => $order->date_order, 'synced_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ];
        }

        DB::table('sales_order_items')->insert($items);
    }

    #[Test]
    public function a_history_longer_than_one_page_keeps_its_recent_end(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $this->sixHundredDailyOrders();

        $response = $this->ask([
            'grain' => 'day',
            'start' => '2025-01-01',
            'end' => '2026-08-23',
        ])->assertOk();

        $history = $response->json('data.history');
        $last = (string) ($history[count($history) - 1]['bucket'] ?? '');

        // Day 600 is 2026-08-23. A forecast whose history stops 100 days before the window's
        // end is projecting from the past and saying nothing about it.
        self::assertStringStartsWith(
            '2026-08-23',
            $last,
            'the history stops at '.$last.', not at the end of the window the reader asked for',
        );

        // A page still has an edge, and the oldest 100 of 600 days fall off it. What changes is
        // which end falls off and whether the reader is told: the answer now says so, the way
        // it already says how many buckets could not be measured and how many are still
        // filling up. A chart that looks complete and is not is the thing being prevented.
        self::assertSame(100, $response->json('meta.buckets_dropped'));
        self::assertSame(500, count($history) + (int) $response->json('meta.buckets_incomplete'));

        // The projection is fitted on the end of the series it was given, so a method that
        // scored on the recent slope is the one that runs.
        self::assertTrue($response->json('data.projection.available'));
    }

    #[Test]
    public function a_rising_history_is_projected_by_the_method_that_scored_best_on_it(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->ask()->assertOk();
        $projection = $response->json('data.projection');

        self::assertTrue($projection['available']);
        self::assertSame(ForecastMethod::LINEAR_TREND, $projection['method']);
        self::assertCount(3, $projection['points']);

        // The history is 1,000 … 2,300 rising by 100; the next three months are 2,400, 2,500
        // and 2,600. Nothing approximate about it: the line through a line is the line.
        self::assertSame(
            ['2400.000', '2500.000', '2600.000'],
            array_map(
                static fn (array $point): string => (string) BigDecimal::of($point['value'])
                    ->toScale(3, RoundingMode::HalfUp),
                $projection['points'],
            ),
        );

        // Written the way the engine writes a measured bucket, so the two plot on one axis.
        self::assertSame(
            ['2026-03-01 00:00:00', '2026-04-01 00:00:00', '2026-05-01 00:00:00'],
            array_column($projection['points'], 'bucket'),
        );
        self::assertSame(14, $response->json('meta.observations'));
        self::assertSame(0, $response->json('meta.buckets_not_measured'));
    }

    #[Test]
    public function a_forecast_can_be_asked_of_one_product_rather_than_the_whole_company(): void
    {
        /*
         * §33 asks for forecasting "at product level", and nothing in this engine is product
         * specific: `ForecastRequest::historyQuery()` passes `filters` straight into the same
         * query the dashboard asks, and a filter keys on the dimension's own expression, so a
         * product forecast is the company forecast with one clause added. This holds that it
         * really is — that the projection moves with the filter instead of quietly answering the
         * company question each time, which is the failure a passthrough makes invisible.
         *
         * A second line is added selling a flat 200 a month beside the first's 1,000 rising by
         * 100. Three questions, three different right answers.
         */
        $flat = $this->secondProductSellingAFlatAmount();

        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $rising = $this->ask(['filters' => ['product' => [$this->productId]]])->assertOk();
        $steady = $this->ask(['filters' => ['product' => [$flat]]])->assertOk();
        $both = $this->ask()->assertOk();

        self::assertSame(ForecastMethod::LINEAR_TREND, $rising->json('data.projection.method'));
        self::assertSame(
            ['2400.000', '2500.000', '2600.000'],
            $this->values($rising->json('data.projection.points')),
            'The filtered projection is the first product line and not the company total.',
        );

        // Flat is flat: every method that can fit a constant projects the constant, and the one
        // chosen here is whichever scored best on a series with no error to tell them apart.
        self::assertSame(
            ['200.000', '200.000', '200.000'],
            $this->values($steady->json('data.projection.points')),
        );

        // And unfiltered is the two added together, which is the arithmetic that proves the
        // filter was doing something rather than being ignored in both directions.
        self::assertSame(
            ['2600.000', '2700.000', '2800.000'],
            $this->values($both->json('data.projection.points')),
        );

        self::assertSame(14, $rising->json('meta.observations'));
        self::assertSame(14, $steady->json('meta.observations'));
    }

    #[Test]
    public function a_product_outside_the_readers_companies_cannot_be_forecast_through_a_filter(): void
    {
        /*
         * The filter is a clause in a query that is already scoped, not a second way in. A reader
         * holding only the first company asks for a product whose every line belongs to the
         * second: the scope removes the lines before the filter is reached, so the answer is a
         * flat nought and not the other company's 200 a month.
         *
         * It answers rather than refusing, and that is right: fourteen of those buckets are
         * inside imported history, where a bucket with no line is a measured nought rather than
         * silence. What the reader is told is that this product sold nothing in the companies
         * they hold, which is true of the companies they hold.
         */
        $hidden = $this->secondProductSellingAFlatAmount($this->otherCompanyId);

        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->ask(['filters' => ['product' => [$hidden]]])->assertOk();

        self::assertSame(
            ['0.000', '0.000', '0.000'],
            $this->values($response->json('data.projection.points')),
            'A filter named a product outside the reader\'s companies and its figures came back.',
        );
        self::assertSame(14, $response->json('meta.observations'));

        // And the proof that the 200s exist to be leaked: the same product, asked by a reader who
        // holds the company it sells in, projects them.
        Sanctum::actingAs($this->userWithEverything([$this->otherCompanyId]));

        self::assertSame(
            ['200.000', '200.000', '200.000'],
            $this->values($this->ask(['filters' => ['product' => [$hidden]]])->assertOk()
                ->json('data.projection.points')),
        );
    }

    #[Test]
    public function the_history_is_the_one_the_dashboard_would_show(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $forecast = $this->ask()->assertOk();

        $query = $this->getJson('/api/v1/analytics/query?'.http_build_query([
            'metrics' => ['revenue'], 'grain' => 'month', 'direction' => 'asc', 'totals' => 0,
            'range' => 'custom', 'start' => '2025-01-01', 'end' => '2026-02-28', 'limit' => 500,
        ]))->assertOk();

        $fromQuery = array_map(
            static fn (array $row): array => ['bucket' => $row['bucket'], 'value' => $row['metrics']['revenue']['value']],
            $query->json('data.rows'),
        );

        // Not merely equal: the same figures, in the same order, to the last digit. A
        // forecasting module with its own SQL is a second definition of revenue.
        self::assertSame($fromQuery, $forecast->json('data.history'));
    }

    #[Test]
    public function a_company_the_reader_may_not_see_is_not_in_the_line(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));
        $mine = $this->ask(['companies' => 'all'])->json('data.history');

        Sanctum::actingAs($this->userWithEverything([$this->companyId, $this->otherCompanyId]));
        // `all` means "every company I may see", so the same request asks a different question
        // of each reader — which is the point being made. It is not a way to see more.
        $both = $this->ask(['companies' => 'all'])->json('data.history');

        self::assertSame('1000.000', $mine[0]['value']);
        self::assertSame('1050.000', $both[0]['value'], 'The second company adds its 50 a month.');
        self::assertNotSame($mine, $both);
    }

    #[Test]
    public function a_reader_without_the_dashboard_permission_is_refused(): void
    {
        Sanctum::actingAs($this->userWith(['sales.view'], [$this->companyId]));

        $this->ask()->assertForbidden();
    }

    #[Test]
    public function a_metric_the_reader_may_not_see_is_refused_by_the_engine(): void
    {
        Sanctum::actingAs($this->userWith(['dashboard.view'], [$this->companyId]));

        // `gross_profit` needs a permission this reader does not hold. The refusal comes from
        // the one engine, not from a check written again for forecasting.
        $this->ask(['metric' => 'gross_profit'])->assertStatus(403);
    }

    #[Test]
    public function too_short_a_window_states_what_it_would_need(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $projection = $this->ask(['start' => '2025-01-01', 'end' => '2025-03-31'])->assertOk()->json('data.projection');

        self::assertFalse($projection['available']);
        self::assertSame(4, $projection['observations_needed']);
        self::assertSame(3, $projection['observations_available']);
        self::assertNotNull($projection['reason_ar']);
    }

    #[Test]
    public function a_bucket_that_has_not_finished_is_kept_out_of_the_history(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        // The same question asked out to the middle of March. The engine still measures a
        // March bucket — it fills the window — but March is half a month, and half a month
        // fitted as a whole one reads the missing fortnight as a collapse.
        $response = $this->ask(['end' => '2026-03-15'])->assertOk();
        $history = $response->json('data.history');

        self::assertSame(1, $response->json('meta.buckets_incomplete'));
        self::assertSame(14, $response->json('meta.observations'));
        self::assertSame('2026-02-01 00:00:00', $history[array_key_last($history)]['bucket']);

        // And the projection picks up where the measured history stopped, not where the
        // window did: the first projected month is the one that was set aside.
        self::assertSame('2026-03-01 00:00:00', $response->json('data.projection.points.0.bucket'));
        self::assertSame(ForecastMethod::LINEAR_TREND, $response->json('data.projection.method'));
    }

    #[Test]
    public function a_month_the_metric_could_not_be_measured_in_still_gets_a_projection(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        // `delivery_rate` is delivered quantity over ordered quantity, and June 2025 is made
        // the one month whose order was for no quantity at all, so that ratio has no
        // denominator there. `QueryEngine` answers unavailable for the bucket rather than zero,
        // the controller drops it from the series and counts it in `buckets_not_measured`, and
        // what reaches the engine is a history with a hole in the middle of it. That hole is
        // the caller's own doing — one bucket of one metric — and it must not cost the other
        // thirteen months their projection, because the note the clients draw beside the chart
        // ("1 bucket could not be measured") is drawn beside the chart, not instead of it.
        // `withoutCompanyScope` because the scope resolves from the request, and no request has
        // been made yet: without it this update matches nothing and the fixture silently does
        // not arrange what the test is about.
        SalesOrderItem::query()
            ->withoutCompanyScope()
            ->where('order_odoo_id', 7005)
            ->update(['product_uom_qty' => '0', 'qty_delivered' => '0']);

        $response = $this->ask(['metric' => 'delivery_rate'])->assertOk();

        self::assertSame(1, $response->json('meta.buckets_not_measured'));
        self::assertSame(13, $response->json('meta.observations'));
        self::assertTrue($response->json('data.projection.available'));
        self::assertCount(3, $response->json('data.projection.points'));

        // The fit runs on the eight months that follow the hole, and the five before it are
        // named on the answer rather than quietly folded into the history.
        self::assertSame([
            '2025-01-01 00:00:00', '2025-02-01 00:00:00', '2025-03-01 00:00:00',
            '2025-04-01 00:00:00', '2025-05-01 00:00:00',
        ], $response->json('data.projection.buckets_excluded'));
        // The sentence names the hole as a month. The structured field above keeps the bucket
        // key the engine grouped by, because a client matches on it; the prose drops the time
        // of day, because midnight says nothing about which month could not be measured.
        $reason = (string) $response->json('data.projection.buckets_excluded_reason');
        self::assertStringContainsString('2025-06-01', $reason);
        self::assertStringNotContainsString('00:00:00', $reason);

        // And in Arabic the same name is isolated, or the bidirectional algorithm repaints
        // 2025-06-01 as 01-06-2025, which is a readable date and the wrong one.
        $reasonAr = (string) $response->json('data.projection.buckets_excluded_reason_ar');
        self::assertNotSame('', $reasonAr);
        self::assertStringContainsString("\u{2066}2025-06-01\u{2069}", $reasonAr);
    }

    #[Test]
    public function an_unusual_month_is_reported_beside_the_projection(): void
    {
        // One enormous month dropped into an otherwise regular history.
        $this->order($this->companyId, 7999, '90000.000', '2025-07-20 10:00:00');

        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $anomalies = $this->ask()->assertOk()->json('data.anomalies');

        self::assertCount(1, $anomalies);
        self::assertSame('2025-07-01 00:00:00', $anomalies[0]['bucket']);
        self::assertSame('unusually_high', $anomalies[0]['direction']);
        // The gap is stated; no field claims to know why, and none should.
        self::assertArrayNotHasKey('cause', $anomalies[0]);
    }

    #[Test]
    public function the_answer_offers_every_method_with_the_history_each_would_need(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $methods = $this->ask()->assertOk()->json('meta.methods');

        self::assertSame(ForecastMethod::ALL, array_column($methods, 'id'));
        // A monthly season is twelve, so the seasonal methods want two full years — which
        // this question does not have, and the interface can say so before asking.
        self::assertSame(24, $methods[1]['minimum_observations']);
        // Keyed on the method rather than on its position in the list, which moves whenever a
        // method is added: what this asserts is that the Arabic label travels, not where it sits.
        $arabic = array_column($methods, 'ar', 'id');
        self::assertSame('الاتجاه الخطي', $arabic[ForecastMethod::LINEAR_TREND]);
        self::assertSame('الطلب المتقطّع (كروستون)', $arabic[ForecastMethod::CROSTON]);
    }

    #[Test]
    public function a_horizon_beyond_the_limit_is_rejected_rather_than_clamped(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $this->ask(['horizon' => 60])->assertStatus(422);
        $this->ask(['method' => 'neural_net'])->assertStatus(422);
    }

    /**
     * A window that reaches back past the imported history.
     *
     * The mirror's own checkpoint says the backfill stopped at 2025-01-01 and has not finished.
     * Asked for a projection over a window opening a year earlier, the engine used to fill those
     * twelve months with `0.000 KWD` carrying every mark of a measurement, count them among the
     * observations, and report `buckets_not_measured` as 0. A method fitted on that reads a year
     * of no trade followed by a jump to a thousand a month, and calls the jump growth.
     *
     * Nothing was read for 2024. The honest history is the fourteen months that were.
     */
    #[Test]
    public function a_window_reaching_past_the_imported_history_is_not_read_as_no_trade(): void
    {
        $this->backfillReachedOnly('2025-01-01');

        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->ask(['start' => '2024-01-01', 'end' => '2026-02-28']);
        $response->assertOk();

        $history = $response->json('data.history');

        // Fourteen months were imported, and fourteen are what the fit may see.
        self::assertCount(14, $history);
        self::assertSame('2025-01-01 00:00:00', $history[0]['bucket']);
        self::assertSame('1000.000', $history[0]['value']);
        self::assertSame(14, $response->json('meta.observations'));

        // And the twelve that were never read are said out loud rather than dropped quietly.
        self::assertSame(12, $response->json('meta.buckets_not_measured'));

        foreach ($history as $row) {
            self::assertNotSame('0.000', $row['value'], "{$row['bucket']} came back as a zero");
        }
    }

    /**
     * The same window, once the backfill has finished.
     *
     * A completed backfill has walked as far back as Odoo goes, so an empty month inside it is a
     * month the business did not trade — a measurement, and one the owner is entitled to see. The
     * guard above must not swallow it: refusing a true zero is the same lie in the other
     * direction.
     */
    #[Test]
    public function a_finished_backfill_leaves_a_quiet_month_as_the_zero_it_is(): void
    {
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'sale.order',
            'step_key' => 'sales_orders',
            'last_success_at' => now(),
            'last_attempt_at' => now(),
            'consecutive_failures' => 0,
            'backfill_complete' => true,
            'backfill_oldest_date' => '2025-01-01',
        ]);

        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->ask(['start' => '2024-11-01', 'end' => '2026-02-28']);
        $response->assertOk();

        $history = $response->json('data.history');

        self::assertSame('2024-11-01 00:00:00', $history[0]['bucket']);
        self::assertSame('0.000', $history[0]['value']);
        self::assertSame('0.000', $history[1]['value']);
        self::assertSame('1000.000', $history[2]['value']);
        self::assertSame(0, $response->json('meta.buckets_not_measured'));
    }

    #[Test]
    public function a_window_that_mostly_did_not_trade_says_there_was_nothing_to_compare_against(): void
    {
        // The sparse window the forecasting notes left open: a year of nothing and then the two
        // months this fixture starts trading in, with the backfill finished so the empty months
        // are measured zeros rather than gaps. Twelve of fourteen buckets at nothing make the
        // median nothing, and no position of the year has the three observations a season needs,
        // so every bucket's baseline *is* that median: both trading months were ringed "against
        // a typical 0.0000" — the absence of a baseline wearing the shape of a measurement
        // (FOR-01). The rings are gone; the sentence that says why is what stops the chart
        // reading as a calm one.
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'sale.order',
            'step_key' => 'sales_orders',
            'last_success_at' => now(),
            'last_attempt_at' => now(),
            'consecutive_failures' => 0,
            'backfill_complete' => true,
            'backfill_oldest_date' => '2024-01-01',
        ]);

        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->ask(['start' => '2024-01-01', 'end' => '2025-02-28'])->assertOk();

        self::assertCount(14, $response->json('data.history'));

        self::assertSame(0, $response->json('meta.buckets_not_measured'));
        self::assertSame([], $response->json('data.anomalies'));
        self::assertSame('no_baseline', $response->json('meta.anomalies_unavailable.reason'));
        self::assertStringContainsString(
            'no typical month',
            (string) $response->json('meta.anomalies_unavailable.said.en'),
        );
        self::assertStringContainsString('شهر', (string) $response->json('meta.anomalies_unavailable.said.ar'));
    }

    #[Test]
    public function a_window_that_traded_throughout_says_nothing_of_the_kind(): void
    {
        // The field is null in the ordinary case, so a client can print it unconditionally.
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        self::assertNull($this->ask()->assertOk()->json('meta.anomalies_unavailable'));
    }

    #[Test]
    public function a_window_too_short_to_scan_is_not_told_it_has_no_baseline(): void
    {
        // Below the scan's floor the answer is "not enough history", which `observations` and
        // the projection's own sentence already give. Saying "no typical month" here would
        // answer a question nobody asked and hide the one that matters.
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->ask(['start' => '2025-01-01', 'end' => '2025-03-31'])->assertOk();

        self::assertSame(3, $response->json('meta.observations'));
        self::assertNull($response->json('meta.anomalies_unavailable'));
    }

    /** An unfinished backfill that has recorded how far back it reached. */
    private function backfillReachedOnly(string $oldest): void
    {
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'sale.order',
            'step_key' => 'sales_orders',
            'last_success_at' => now(),
            'last_attempt_at' => now(),
            'consecutive_failures' => 0,
            'backfill_complete' => false,
            'backfill_oldest_date' => $oldest,
        ]);
    }
}
