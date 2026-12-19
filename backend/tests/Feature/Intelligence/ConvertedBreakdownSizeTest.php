<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\SqlMoneyFold;
use App\Domain\Money\RateCalendar;
use App\Models\Product;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The size of an answer, and the size of the work behind it, are two different numbers.
 *
 * Converting money cannot happen in the database, because a rate belongs to a currency, a date
 * and a company. So where a scope holds more than one currency the engine groups by those three
 * on top of whatever was asked for and folds the pieces back together in PHP. The fold is always
 * finer than the answer, and how much finer has nothing to do with how big the answer is.
 *
 * One check used to be asked both questions. It counted the fold and compared it with
 * MAX_GROUPS, which is the number of rows a result may have, so a breakdown of 700 customers --
 * fifty to a page, nothing a client would struggle with -- came back as `result_too_large` with
 * no rows at all, purely because fifteen days in two currencies had fanned it out to 21,000
 * pieces behind the scenes. In a single company the same question answered fine. That is the
 * defect these tests were written for: the refusal was real, the reason was not, and the person
 * asking had no way to see the difference.
 *
 * The fixture below is that exact shape, and it is deliberately the largest thing in this
 * suite: the defect cannot be reproduced under the threshold, and a threshold test that moves
 * the threshold proves nothing about the threshold. Three questions are asked of it, so the
 * 21,000 rows are seeded once.
 *
 *   700 customers x 15 days x 2 companies = 21,000 fact rows
 *     grouped by customer                 ->    700 groups, 21,000 folded
 *     grouped by customer and day         -> 10,500 groups, 21,000 folded
 *     grouped by customer, company, day   -> 21,000 groups, 21,000 folded
 *
 * Each customer buys 10.000 KWD from the Kuwaiti company and 10.00 AED from the Emirati one on
 * each of the fifteen days, at 12.25 dirhams to the dinar. Money carries six decimal places and
 * rounds to the currency's own at the edge, so each day's dirhams become 10 / 12.25 =
 * 0.816327 KWD and a customer's revenue is 150.000000 + 15 x 0.816327 = 162.244905, shown as
 * 162.245. The period total is folded from the same thirty pieces one size up: 7,000.00 AED a
 * day is 571.428571 KWD, fifteen of those plus 105,000.000000 is 113,571.428565, shown as
 * 113,571.429. That is five thousandths of a dinar away from 700 x 162.244905, which is what
 * rounding at two different group sizes costs and is the reason the working scale is six
 * places rather than three: at three the gap would be 700 x 0.000905, nearly two thirds of a
 * dinar.
 */
final class ConvertedBreakdownSizeTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMERS = 700;

    private const DAYS = 15;

    private int $kuwait;

    private int $emirates;

    private User $user;

    private QueryEngine $engine;

    private MetricContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->kuwait = $first->id;
        $this->emirates = $second->id;

        $product = Product::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 701,
            'company_id' => null,
            'name' => 'Shared Product',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '1.000',
            'standard_price' => '0.500',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);

        $now = now()->toDateTimeString();
        $orders = [];
        $items = [];
        $odooId = 9000;

        foreach ([[$this->kuwait, 'KWD'], [$this->emirates, 'AED']] as [$companyId, $currency]) {
            for ($customer = 1; $customer <= self::CUSTOMERS; $customer++) {
                for ($day = 1; $day <= self::DAYS; $day++) {
                    $date = sprintf('2026-06-%02d', $day);
                    $odooId++;

                    $orders[] = [
                        'odoo_connection_id' => $connection->id,
                        'odoo_id' => $odooId,
                        'company_id' => $companyId,
                        'name' => 'SO/'.$odooId,
                        'partner_odoo_id' => 500 + $customer,
                        'commercial_partner_odoo_id' => 500 + $customer,
                        'partner_name' => 'Customer '.$customer,
                        'date_order' => $date.' 10:00:00',
                        'state' => 'sale',
                        'invoice_status' => 'to invoice',
                        'delivery_status' => 'full',
                        'currency_code' => $currency,
                        'company_currency_code' => $currency,
                        'amount_untaxed' => '10.000',
                        'amount_tax' => '0',
                        'amount_total' => '10.000',
                        'synced_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    $items[] = [
                        'odoo_connection_id' => $connection->id,
                        'odoo_id' => $odooId * 10,
                        'order_odoo_id' => $odooId,
                        'company_id' => $companyId,
                        'product_id' => $product->id,
                        'product_odoo_id' => 701,
                        'name' => 'Shared Product',
                        'product_uom_qty' => '1',
                        'qty_delivered' => '1',
                        'qty_invoiced' => '0',
                        'price_unit' => '10.000',
                        'discount' => '0',
                        'price_subtotal' => '10.000',
                        'price_tax' => '0',
                        'price_total' => '10.000',
                        'currency_code' => $currency,
                        'sequence' => 10,
                        'order_date' => $date.' 10:00:00',
                        'synced_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        foreach (array_chunk($orders, 2000) as $chunk) {
            DB::table('sales_orders')->insert($chunk);
        }

        $orderIds = DB::table('sales_orders')->pluck('id', 'odoo_id')->all();

        foreach ($items as $index => $item) {
            $items[$index]['sales_order_id'] = $orderIds[$item['order_odoo_id']];
        }

        foreach (array_chunk($items, 2000) as $chunk) {
            DB::table('sales_order_items')->insert($chunk);
        }

        $this->seedRates($connection->id);

        $this->user = $this->userWithEverything([$this->kuwait, $this->emirates]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
        $this->context = MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->kuwait, $this->emirates]),
            $this->range(),
            'KWD',
        );
    }

    #[Test]
    public function a_breakdown_the_client_could_page_is_no_longer_refused_for_the_fold_behind_it(): void
    {
        $result = $this->ask(['customer'], limit: 50);

        self::assertTrue(
            $result->totals['revenue']->isAvailable(),
            'A 700-row answer is not too large; only the conversion behind it was.',
        );
        self::assertSame(self::CUSTOMERS, $result->totalGroups);
        self::assertCount(50, $result->rows, 'The page asked for, out of the whole filtered set.');
        self::assertSame('113571.429', $result->totals['revenue']->money()->toResponseString());

        foreach ($result->rows as $row) {
            self::assertSame(
                '162.245',
                $row->metrics['revenue']->money()->toResponseString(),
                'Fifteen days of 10.000 KWD and fifteen of 10.00 AED at 12.25 to the dinar.',
            );
        }

        // The same question with a time axis: 700 x 15 = 10,500 groups, still inside the
        // result ceiling, still folded from the same 21,000 pieces.
        $daily = $this->ask(['customer'], grain: Grain::DAY, limit: 20);

        self::assertTrue($daily->totals['revenue']->isAvailable());
        self::assertSame(self::CUSTOMERS * self::DAYS, $daily->totalGroups);
        self::assertSame(
            '10.816',
            $daily->rows[0]->metrics['revenue']->money()->toResponseString(),
            'One day of one customer: 10.000 KWD plus 10.00 AED, which is 0.816327 KWD.',
        );
    }

    #[Test]
    public function an_answer_with_more_rows_than_the_engine_returns_is_still_refused(): void
    {
        // 700 x 2 companies x 15 days = 21,000 result rows, past MAX_GROUPS. This is the
        // refusal the old check was reaching for, and it still arrives.
        $result = $this->ask(['customer', 'company'], grain: Grain::DAY, limit: 50);

        self::assertFalse($result->totals['revenue']->isAvailable());
        self::assertSame('result_too_large', $result->totals['revenue']->reason);
        self::assertSame([], $result->rows);
    }

    #[Test]
    public function a_fold_past_what_the_engine_will_do_in_one_request_is_refused(): void
    {
        // The ceiling rather than the fixture is moved, because reaching the real one needs a
        // hundred thousand facts and the thing under test is the comparison, not the number.
        // `foldCeiling()` reads the configured value at query time for exactly this reason.
        //
        // Three days of the fixture rather than fifteen, so that the fold is 700 x 3 x 2 =
        // 4,200 rows: under MAX_GROUPS, which means the old single check would have answered
        // this question and only the new fold ceiling can refuse it.
        config(['premier.analytics.max_fold_rows' => 100]);

        $threeDays = DateRange::of('2026-06-01', '2026-06-03');
        $result = $this->over($threeDays, [$this->kuwait, $this->emirates]);

        self::assertFalse(
            $result->totals['revenue']->isAvailable(),
            '4,200 pieces to fold, against a ceiling of 100.',
        );
        self::assertSame('result_too_large', $result->totals['revenue']->reason);

        // The same ceiling, the same three days, one company: dinars reported in dinars are
        // summed in the database, so there is no fold for the ceiling to apply to.
        $oneCompany = $this->over($threeDays, [$this->kuwait]);

        self::assertTrue($oneCompany->totals['revenue']->isAvailable());
        self::assertSame(self::CUSTOMERS, $oneCompany->totalGroups);
        self::assertSame(
            '21000.000',
            $oneCompany->totals['revenue']->money()->toResponseString(),
            '700 customers x 3 days x 10.000 KWD.',
        );
    }

    #[Test]
    public function the_ceiling_does_not_apply_where_the_database_does_the_converting(): void
    {
        // Every other case in this file runs the PHP path, because nothing builds the rate
        // calendar and `SqlMoneyFold::available()` reads `RateCalendar::isFresh()`. That made the
        // refusal above a statement about the slower of the two paths only — and the refusal
        // exists precisely because folding in PHP is bounded work, which folding in SQL is not.
        //
        // With the calendar built, the same question at the same ceiling must answer. If this
        // ever starts refusing, the ceiling has been applied to a path that has no fold to bound.
        RateCalendar::make()->rebuild();
        self::assertTrue(SqlMoneyFold::make()->available(), 'the calendar must be fresh, or this proves nothing');

        config(['premier.analytics.max_fold_rows' => 100]);

        $threeDays = DateRange::of('2026-06-01', '2026-06-03');
        $result = $this->over($threeDays, [$this->kuwait, $this->emirates]);

        self::assertTrue(
            $result->totals['revenue']->isAvailable(),
            '4,200 pieces against a ceiling of 100, but the database folds them, so there is nothing to bound.',
        );

        // And the figure is the one the PHP path gives for the same three days: 700 customers
        // buying 10.000 KWD and 10.00 AED a day, the dirhams at 12.25 to the dinar, so
        // 3 x (7,000.000000 + 571.428571) = 22,714.285713, shown as 22,714.286.
        self::assertSame('22714.286', $result->totals['revenue']->money()->toResponseString());
        self::assertSame(self::CUSTOMERS, $result->totalGroups);
    }

    #[Test]
    public function the_answer_ceiling_still_applies_on_both_paths(): void
    {
        // The fold ceiling and the row ceiling are different numbers, and only the first of them
        // is about how the conversion happens. A result of 21,000 rows is too large to return
        // whichever path computed it, so this one refuses on both.
        RateCalendar::make()->rebuild();

        $result = $this->ask(['customer', 'company'], grain: Grain::DAY, limit: 50);

        self::assertFalse($result->totals['revenue']->isAvailable());
        self::assertSame('result_too_large', $result->totals['revenue']->reason);
    }

    /**
     * The customer breakdown over a chosen range and company scope.
     *
     * @param  list<int>  $companyIds
     */
    private function over(DateRange $range, array $companyIds): QueryResult
    {
        return $this->engine->run(
            AnalyticsQuery::fromArray(
                ['metrics' => ['revenue'], 'dimensions' => ['customer'], 'limit' => 50],
                $this->user,
                $range,
            ),
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, $companyIds),
                $range,
                'KWD',
            ),
        );
    }

    // ------------------------------------------------------------------ helpers

    /** @param list<string> $dimensions */
    private function ask(array $dimensions, ?string $grain = null, int $limit = 50): QueryResult
    {
        $payload = [
            'metrics' => ['revenue'],
            'dimensions' => $dimensions,
            'limit' => $limit,
        ];

        if ($grain !== null) {
            $payload['grain'] = $grain;
        }

        return $this->engine->run(
            AnalyticsQuery::fromArray($payload, $this->user, $this->range()),
            $this->context,
        );
    }

    private function range(): DateRange
    {
        return DateRange::of('2026-06-01', '2026-06-30');
    }

    /**
     * Odoo keeps rates relative to each company's own functional currency, so both directions
     * are recorded, on every day the fixture trades on.
     */
    private function seedRates(int $connectionId): void
    {
        $rows = [];
        $now = now()->toDateTimeString();

        for ($day = 1; $day <= self::DAYS; $day++) {
            foreach ([['AED', 'KWD', '12.25'], ['KWD', 'AED', '0.081632653061']] as [$currency, $base, $rate]) {
                $rows[] = [
                    'odoo_connection_id' => $connectionId,
                    'currency_code' => $currency,
                    'base_currency_code' => $base,
                    'rate_date' => sprintf('2026-06-%02d', $day),
                    'rate' => $rate,
                    'inverse_rate' => (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp),
                    'source' => 'test',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('currency_rates')->insert($rows);
    }
}
