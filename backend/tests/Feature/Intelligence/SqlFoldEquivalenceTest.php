<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Money\RateCalendar;
use App\Models\CurrencyRate;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The two folds, asked the same questions, compared answer by answer.
 *
 * `SqlMoneyFold` exists because converting a hundred thousand cells in PHP is the reason three
 * functions could not be answered at production volume. It is allowed to exist only while it
 * returns the same digits as the fold it replaces, and "the same digits" is not a thing a design
 * document can establish. So both paths run here, over the same fixture, and every figure, every
 * unavailability, every reason and every record count is compared.
 *
 * The fixture is built to make them disagree if they are going to: two companies keeping books in
 * different currencies, four currencies in play, amounts on days either side of a rate change,
 * a credit-note-shaped negative, a value that lands exactly on a rounding boundary, and a day
 * whose rate is missing so the refusal path is compared too.
 *
 * The PHP path is reached by deleting the calendar's state row, which is what `isFresh()` reads.
 * That is not a contrivance for the test: it is the same condition a database that has never
 * synced is in, and the engine has to be right in both.
 */
final class SqlFoldEquivalenceTest extends TestCase
{
    use RefreshDatabase;

    private int $kuwait;

    private int $emirates;

    private int $connectionId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->kuwait = $first->id;      // books in KWD
        $this->emirates = $second->id;   // books in AED

        $widget = $this->product(701, 'Widget');
        $gadget = $this->product(702, 'Gadget');

        // Rates for the dinar-based company. The riyal steps up mid-month, so a figure that
        // spans the step has to use both.
        foreach (['2026-06-01' => '12.000000000000', '2026-06-10' => '12.500000000000'] as $date => $rate) {
            $this->rateRow('SAR', 'KWD', $rate, $date);
        }

        foreach (['2026-06-01' => '3.250000000000'] as $date => $rate) {
            $this->rateRow('USD', 'KWD', $rate, $date);
        }

        $this->rateRow('AED', 'KWD', '12.000000000000', '2026-06-01');

        // And for the dirham-based company, expressed against the dirham.
        $this->rateRow('KWD', 'AED', '0.083333333333', '2026-06-01', $this->emirates);
        $this->rateRow('SAR', 'AED', '1.020000000000', '2026-06-01', $this->emirates);
        $this->rateRow('USD', 'AED', '0.272300000000', '2026-06-01', $this->emirates);

        // Trade. Amounts chosen so several of them are awkward on purpose.
        $this->sell($this->kuwait, 7101, 'KWD', '100.000', $widget, '2026-06-03');
        $this->sell($this->kuwait, 7102, 'SAR', '1200.00', $widget, '2026-06-05');   // before the step
        $this->sell($this->kuwait, 7103, 'SAR', '1200.00', $widget, '2026-06-15');   // after it
        $this->sell($this->kuwait, 7104, 'USD', '100.00', $gadget, '2026-06-05');    // 100/3.25, repeating
        $this->sell($this->kuwait, 7105, 'KWD', '0.151515', $gadget, '2026-06-06');  // a sixth-decimal tie
        $this->sell($this->kuwait, 7106, 'SAR', '-300.00', $widget, '2026-06-05');   // a refund
        $this->sell($this->emirates, 7201, 'AED', '1000.00', $widget, '2026-06-03');
        $this->sell($this->emirates, 7202, 'SAR', '1200.00', $gadget, '2026-06-05');
        $this->sell($this->emirates, 7203, 'KWD', '50.000', $widget, '2026-06-07');

        $this->user = $this->userWithEverything([$this->kuwait, $this->emirates]);
        $this->actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[Test]
    #[DataProvider('questions')]
    public function both_folds_answer_the_same(string $name, array $input, string $reporting): void
    {
        $viaSql = $this->askWithCalendar($input, $reporting);
        $viaPhp = $this->askWithoutCalendar($input, $reporting);

        $this->assertSameAnswer($viaPhp, $viaSql, $name);
    }

    /**
     * The comparison is worthless if the database never actually converted anything, so this
     * asserts the fast path was taken rather than silently skipped.
     */
    #[Test]
    public function the_fast_path_is_the_one_being_compared(): void
    {
        RateCalendar::make()->rebuild();
        $this->app->forgetScopedInstances();

        DB::enableQueryLog();
        $this->ask(['metrics' => ['revenue'], 'dimensions' => ['product']], 'KWD');
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $joined = implode(' ', array_column($log, 'query'));

        self::assertStringContainsString(RateCalendar::TABLE, $joined,
            'the calendar was fresh and the engine still folded in PHP, so this suite is comparing one path with itself');
        self::assertStringContainsString('premier_convert_money', $joined,
            'the rate was joined but the conversion did not happen in the database');
    }

    /**
     * A missing rate must be reported, not worked around, by both.
     */
    #[Test]
    public function a_day_with_no_rate_is_refused_by_both_folds(): void
    {
        // The riyal rates go away entirely. Every riyal amount in scope now has no rate at all.
        CurrencyRate::query()->where('currency_code', 'SAR')->delete();

        $input = ['metrics' => ['revenue'], 'dimensions' => ['product']];

        $viaSql = $this->askWithCalendar($input, 'KWD');
        $viaPhp = $this->askWithoutCalendar($input, 'KWD');

        $this->assertSameAnswer($viaPhp, $viaSql, 'riyal rates deleted');

        $reasons = array_map(
            static fn ($row): ?string => $row->metrics['revenue']->reason,
            $viaSql->rows,
        );

        self::assertContains('missing_exchange_rate', $reasons,
            'with no riyal rate at all, at least one product must report the figure as unavailable');
    }

    /**
     * And when the deferral then runs into the PHP fold's ceiling, the reader is told about the
     * rate, not about the size.
     */
    #[Test]
    public function a_missing_rate_is_still_the_reason_when_the_fold_is_also_too_large(): void
    {
        CurrencyRate::query()->where('currency_code', 'SAR')->delete();

        // One row of fold is all that is allowed, so the deferral lands past the ceiling.
        config(['premier.analytics.max_fold_rows' => 1]);

        $result = $this->askWithCalendar(['metrics' => ['revenue'], 'dimensions' => ['product']], 'KWD');

        self::assertFalse($result->totals['revenue']->isAvailable());

        // `result_too_large` was what this said before, and it sent the reader to narrow a period
        // or drop a dimension — neither of which brings a missing rate back. The size is real,
        // but it is a consequence: the database would have folded this in one pass had it been
        // able to price every cell, and it will again as soon as the rate is there.
        self::assertSame(
            'missing_exchange_rate',
            $result->totals['revenue']->reason,
            'the question reached the bounded fold only because the database could not price a cell',
        );
    }

    /**
     * A stale calendar must send the question back to PHP rather than answer it from a rate table
     * that has moved on.
     */
    #[Test]
    public function a_stale_calendar_is_not_used(): void
    {
        RateCalendar::make()->rebuild();

        // A rate arrives after the calendar was built — the shape a sync leaves behind.
        $this->rateRow('SAR', 'KWD', '14.000000000000', '2026-06-20');
        $this->app->forgetScopedInstances();

        DB::enableQueryLog();
        $result = $this->ask(['metrics' => ['revenue'], 'dimensions' => ['product']], 'KWD');
        $log = implode(' ', array_column(DB::getQueryLog(), 'query'));
        DB::disableQueryLog();

        self::assertStringNotContainsString('premier_convert_money', $log,
            'the database converted using a calendar that no longer describes the rate table');

        // And the figure is the one the new rate implies, which only the live converter knows.
        $this->app->forgetScopedInstances();
        $fresh = $this->askWithoutCalendar(['metrics' => ['revenue'], 'dimensions' => ['product']], 'KWD');

        $this->assertSameAnswer($fresh, $result, 'stale calendar');
    }

    /** @return iterable<string, array{0: string, 1: array<string, mixed>, 2: string}> */
    public static function questions(): iterable
    {
        $cases = [
            'one total, no dimensions' => [['metrics' => ['revenue']], 'KWD'],
            'by product' => [['metrics' => ['revenue'], 'dimensions' => ['product']], 'KWD'],
            'by company' => [['metrics' => ['revenue'], 'dimensions' => ['company']], 'KWD'],
            'by product and company' => [['metrics' => ['revenue'], 'dimensions' => ['product', 'company']], 'KWD'],
            'by day' => [['metrics' => ['revenue'], 'grain' => 'day', 'limit' => 60], 'KWD'],
            'by product and day' => [['metrics' => ['revenue'], 'dimensions' => ['product'], 'grain' => 'day', 'limit' => 200], 'KWD'],
            'reported in dirhams' => [['metrics' => ['revenue'], 'dimensions' => ['product']], 'AED'],
            'reported in riyals' => [['metrics' => ['revenue'], 'dimensions' => ['product']], 'SAR'],
            'reported in dollars' => [['metrics' => ['revenue'], 'dimensions' => ['company']], 'USD'],
            'money beside a count' => [['metrics' => ['revenue', 'order_count'], 'dimensions' => ['product']], 'KWD'],
            'two money metrics at once' => [['metrics' => ['revenue', 'gross_sales', 'discount_amount'], 'dimensions' => ['company']], 'KWD'],
            'a derived money metric' => [['metrics' => ['revenue', 'order_count', 'average_order_value'], 'dimensions' => ['company']], 'KWD'],
            'a distinct count beside money' => [['metrics' => ['revenue', 'customer_count'], 'dimensions' => ['product']], 'KWD'],
            // No order line in the fixture carries a cost, so this is the branch where a metric
            // declares its measure nullable and none of the rows in scope has one. Both folds have
            // to call that an absence rather than a zero, and say so in the same words.
            'a nullable measure nobody recorded' => [['metrics' => ['gross_profit'], 'dimensions' => ['product']], 'KWD'],
            'cost and revenue together' => [['metrics' => ['revenue', 'cost_of_sales', 'gross_profit'], 'dimensions' => ['company']], 'KWD'],
            'a ratio over converted parts' => [['metrics' => ['revenue', 'gross_sales', 'discount_rate'], 'dimensions' => ['product']], 'KWD'],
            'sorted by the converted figure' => [['metrics' => ['revenue'], 'dimensions' => ['product'], 'sort' => 'revenue', 'direction' => 'desc'], 'KWD'],
            'quantities, which are not money at all' => [['metrics' => ['qty_ordered', 'qty_delivered', 'revenue'], 'dimensions' => ['product']], 'KWD'],
        ];

        foreach ($cases as $name => [$input, $reporting]) {
            yield $name => [$name, $input, $reporting];
        }
    }

    // ------------------------------------------------------------------ helpers

    /** @param array<string, mixed> $input */
    private function askWithCalendar(array $input, string $reporting): QueryResult
    {
        RateCalendar::make()->rebuild();
        $this->app->forgetScopedInstances();

        return $this->ask($input, $reporting);
    }

    /** @param array<string, mixed> $input */
    private function askWithoutCalendar(array $input, string $reporting): QueryResult
    {
        DB::table(RateCalendar::STATE_TABLE)->delete();
        $this->app->forgetScopedInstances();

        return $this->ask($input, $reporting);
    }

    /** @param array<string, mixed> $input */
    private function ask(array $input, string $reporting): QueryResult
    {
        $range = DateRange::of('2026-06-01', '2026-06-30');

        return app(QueryEngine::class)->run(
            AnalyticsQuery::fromArray($input, $this->user, $range),
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->kuwait, $this->emirates]),
                $range,
                $reporting,
            ),
        );
    }

    private function assertSameAnswer(QueryResult $php, QueryResult $sql, string $name): void
    {
        self::assertSame(
            $this->describe($php),
            $this->describe($sql),
            "{$name}: the database's answer differs from the authoritative fold's",
        );
    }

    /**
     * Everything about an answer that a reader could notice, flattened so a difference anywhere
     * shows up as a difference in one string.
     *
     * @return array<string, mixed>
     */
    private function describe(QueryResult $result): array
    {
        $described = ['totals' => $this->describeMetrics($result->totals), 'rows' => []];

        foreach ($result->rows as $row) {
            $described['rows'][] = [
                'keys' => $row->keys,
                'labels' => $row->labels,
                'bucket' => $row->bucket,
                'metrics' => $this->describeMetrics($row->metrics),
            ];
        }

        return $described;
    }

    /**
     * @param  array<string, Metric>  $metrics
     * @return array<string, mixed>
     */
    private function describeMetrics(array $metrics): array
    {
        $described = [];

        foreach ($metrics as $id => $metric) {
            $money = $metric->isAvailable() ? $metric->money() : null;

            $described[$id] = [
                'available' => $metric->isAvailable(),
                'reason' => $metric->reason,
                'detail' => $metric->detail,
                // The exact decimal, not the presented figure: a difference in the sixth place is
                // exactly the kind this suite exists to catch, and rounding to three would hide it.
                'value' => $money !== null ? $money->toDecimalString() : (
                    $metric->isAvailable() ? (string) ($metric->decimal() ?? '') : null
                ),
                'currency' => $money?->currency,
                'records' => $metric->meta['records'] ?? null,
                'currencies' => isset($metric->meta['currencies'])
                    ? $this->sorted($metric->meta['currencies'])
                    : null,
            ];
        }

        return $described;
    }

    /**
     * The currency list is a set, and the two folds build it in different orders — the PHP one in
     * the order rows arrived, the database one sorted. Order carries no meaning here, so it is
     * normalised rather than asserted; everything else is compared as it comes.
     *
     * @return list<string>
     */
    private function sorted(mixed $codes): array
    {
        $list = is_array($codes) ? array_values(array_map('strval', $codes)) : [];
        sort($list);

        return $list;
    }

    private function product(int $odooId, string $name): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => null,
            'name' => $name,
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '1.000',
            'standard_price' => '0.500',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function rateRow(string $currency, string $base, string $rate, string $date, ?int $companyId = null): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'currency_code' => $currency,
            'company_id' => $companyId,
            'base_currency_code' => $base,
            'rate_date' => $date,
            'rate' => $rate,
            'inverse_rate' => (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp),
            'source' => 'test',
        ]);
    }

    private function sell(int $companyId, int $odooId, string $currency, string $amount, Product $product, string $date): void
    {
        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => 'SO/'.$odooId,
            'partner_odoo_id' => 500 + $companyId,
            'commercial_partner_odoo_id' => 500 + $companyId,
            'partner_name' => 'Customer '.$companyId,
            'date_order' => $date.' 10:00:00',
            'state' => 'sale',
            'invoice_status' => 'to invoice',
            'delivery_status' => 'full',
            'currency_code' => $currency,
            'company_currency_code' => $currency,
            'amount_untaxed' => $amount,
            'amount_tax' => '0',
            'amount_total' => $amount,
            'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId * 10,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'name' => $product->name,
            'product_uom_qty' => '1',
            'qty_delivered' => '1',
            'qty_invoiced' => '0',
            'price_unit' => $amount,
            'discount' => '0',
            'price_subtotal' => $amount,
            'price_total' => $amount,
            'price_tax' => '0',
            'purchase_price' => null,
            'currency_code' => $currency,
            'sequence' => 10,
            'order_date' => CarbonImmutable::parse($date.' 10:00:00'),
            'synced_at' => now(),
        ]);
    }
}
