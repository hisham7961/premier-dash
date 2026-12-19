<?php

declare(strict_types=1);

namespace Tests\Unit\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MoneyAggregator;
use App\Domain\Analytics\Support\Metric;
use App\Models\Company;
use App\Models\SalesOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The aggregator works a sum out once, and works a different sum out separately.
 *
 * Nine KPI classes fold money through one aggregator and a screen made of KPIs asks overlapping
 * questions of the same ledger: the dashboard's finance block ran one identical statement four
 * times and another three times. Cold, on the benchmark mirror of three million rows, removing
 * those repeats took the dashboard's p95 from 1,464.7 ms to 159.4 ms for a month and from
 * 4,321.7 ms to 1,006.1 ms for all history, and its statement count from 48 to 22.
 *
 * A memo over money is only safe if the key is the whole question. These tests pin that: the
 * repeat is served from the memo, and a different filter, a different grouping and a different
 * reporting currency are each a different question. The lifetime half — that a figure cannot
 * outlive the request it was computed for — is pinned by the scoped binding and asserted below.
 *
 * `setUp()` resolves a company scope, and that is load-bearing rather than ceremony. The
 * aggregator compiles the model's global scopes into its SQL, so a reading taken with no resolved
 * scope correctly returns nothing: `CompanyContext::ids()` is empty and `CompanyScope` fails
 * closed on `1 = 0`. These tests are about memoisation, not about scoping, so they need the
 * reader every real caller already has — a KPI class is only ever reached from a request or a job
 * that resolved one. Before the aggregator was corrected it unwrapped the builder with
 * `getQuery()` and dropped the security scope along with everything else, which is why these five
 * once passed without a reader at all.
 */
final class MoneyAggregatorMemoTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private Company $alpha;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->alpha = $first;

        $reader = $this->userWithEverything([$first->id]);
        $this->actingAs($reader);
        app(CompanyContext::class)->resolve($reader, [$first->id]);

        $this->order('2026-03-04', '100.000');
        $this->order('2026-04-04', '40.000');
    }

    #[Test]
    public function the_same_sum_asked_for_twice_is_worked_out_once(): void
    {
        $aggregator = app(MoneyAggregator::class);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $first = $this->march($aggregator);
        $afterFirst = count(DB::getQueryLog());

        $second = $this->march($aggregator);
        $afterSecond = count(DB::getQueryLog());

        DB::disableQueryLog();

        self::assertSame('100.000', $first->decimal());
        self::assertSame('100.000', $second->decimal());
        self::assertGreaterThan(0, $afterFirst, 'the first sum has to actually ask the database');
        self::assertSame($afterFirst, $afterSecond, 'the repeat was answered from the memo, not the database');
    }

    #[Test]
    public function a_different_period_is_a_different_sum(): void
    {
        $aggregator = app(MoneyAggregator::class);

        self::assertSame('100.000', $this->march($aggregator)->decimal());
        self::assertSame('40.000', $this->april($aggregator)->decimal(), 'April was handed March');
    }

    #[Test]
    public function a_different_amount_expression_is_a_different_sum(): void
    {
        $aggregator = app(MoneyAggregator::class);

        $net = $aggregator->sum(
            $this->scope('2026-03-01', '2026-03-31'),
            'amount_untaxed',
            'currency_code',
            'date_order',
            'KWD',
        );

        $doubled = $aggregator->sum(
            $this->scope('2026-03-01', '2026-03-31'),
            'amount_untaxed * 2',
            'currency_code',
            'date_order',
            'KWD',
        );

        self::assertSame('100.000', $net->decimal());
        self::assertSame('200.000', $doubled->decimal(), 'the second expression was handed the first one answer');
    }

    #[Test]
    public function a_different_reporting_currency_is_a_different_sum(): void
    {
        $aggregator = app(MoneyAggregator::class);

        $kwd = $this->march($aggregator);
        $usd = $aggregator->sum(
            $this->scope('2026-03-01', '2026-03-31'),
            'amount_untaxed',
            'currency_code',
            'date_order',
            'USD',
        );

        self::assertSame('100.000', $kwd->decimal());
        self::assertSame('KWD', $kwd->money()?->currency);

        // No KWD→USD rate is on file, so there is no dollar figure to give. What is being pinned
        // is that the dollar reading is not the dinar figure wearing a dollar label, which is
        // what a memo keyed without the reporting currency would have returned.
        self::assertFalse($usd->isAvailable(), 'a dollar figure was produced with no rate to produce it from');
    }

    #[Test]
    public function a_sum_taken_before_a_write_is_not_given_to_a_caller_reading_after_it(): void
    {
        $aggregator = app(MoneyAggregator::class);

        self::assertSame('100.000', $this->march($aggregator)->decimal());

        // The case that makes a memo over money dangerous, and the reason every figure here is
        // keyed to a data version: something changes the rows between two identical readings.
        $this->order('2026-03-09', '25.000');

        self::assertSame('125.000', $this->march($aggregator)->decimal(), 'the reading did not notice the new order');
    }

    #[Test]
    public function one_aggregator_is_shared_across_a_request_and_not_across_two(): void
    {
        // Sharing is the point: the memo is worth nothing if each KPI class has its own.
        self::assertSame(app(MoneyAggregator::class), app(MoneyAggregator::class));

        $before = app(MoneyAggregator::class);

        // What Laravel does between one request and the next, and between one queued job and the
        // next. A money figure cannot be carried from one reader's request into another's.
        $this->app->forgetScopedInstances();

        self::assertNotSame($before, app(MoneyAggregator::class));
    }

    private function march(MoneyAggregator $aggregator): Metric
    {
        return $aggregator->sum(
            $this->scope('2026-03-01', '2026-03-31'),
            'amount_untaxed',
            'currency_code',
            'date_order',
            'KWD',
        );
    }

    private function april(MoneyAggregator $aggregator): Metric
    {
        return $aggregator->sum(
            $this->scope('2026-04-01', '2026-04-30'),
            'amount_untaxed',
            'currency_code',
            'date_order',
            'KWD',
        );
    }

    /** Orders of this company, in one month. */
    private function scope(string $start, string $end): Builder
    {
        return SalesOrder::query()
            ->where('company_id', $this->alpha->id)
            ->whereBetween('date_order', [$start.' 00:00:00', $end.' 23:59:59']);
    }

    private function order(string $date, string $net): void
    {
        static $n = 0;
        $n++;

        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9100 + $n,
            'company_id' => $this->alpha->id,
            'name' => 'SO/'.(9100 + $n),
            'partner_odoo_id' => 501,
            'commercial_partner_odoo_id' => 501,
            'partner_name' => 'Gulf Trading',
            'date_order' => $date.' 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => $net,
            'amount_tax' => '0',
            'amount_total' => $net,
            'synced_at' => now(),
        ]);
    }
}
