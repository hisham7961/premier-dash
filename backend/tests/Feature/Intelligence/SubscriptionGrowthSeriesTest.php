<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Business\Subscriptions\SubscriptionMovement;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Domain\Odoo\SubscriptionSource;
use App\Domain\Sync\SubscriptionObserver;
use App\Models\CurrencyRate;
use App\Models\OdooConnection;
use App\Models\SalesOrder;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The growth line — V3 §45's subscription chart, drawn only where someone looked.
 *
 * A bridge answers "how did it change between these two dates". This answers "what has it been",
 * which is a different question with a different and more dangerous failure mode: a line is read
 * as continuous. Three untruths a growth chart can tell, each tested here:
 *
 * - **A point on a date nobody observed.** Odoo keeps no history of what a subscription was
 *   worth, so a monthly series over a month with no observation must skip that month rather than
 *   carry the previous figure forward or interpolate across the gap.
 * - **An average where a balance belongs.** A book of recurring revenue is a balance. March's
 *   figure is what it stood at when March ended, not the mean of the days in it.
 * - **A total short by an unconvertible contract.** One subscription in a currency with no rate
 *   for that date makes the whole point wrong by that contract's amount, so the point reports no
 *   figure at all and the currency is named beside the series.
 */
final class SubscriptionGrowthSeriesTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private int $kuwait;

    private int $emirates;

    private User $user;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connection = $connection;
        $this->kuwait = $first->id;
        $this->emirates = $second->id;
        $this->today = CarbonImmutable::now(config('premier.timezone', 'Asia/Kuwait'))->toDateString();

        $connection->forceFill([
            'subscription_state' => SubscriptionSource::DISCOVERED,
            'subscription_shape' => SubscriptionSource::ORDER_FLAG,
        ])->save();

        $this->rate('AED', '12.5');

        $this->user = $this->userWithEverything([$this->kuwait, $this->emirates]);
        $this->actingAs($this->user);
    }

    #[Test]
    public function every_point_is_a_date_somebody_looked_at(): void
    {
        $this->subscription('100.000');
        $this->observe();
        $this->ageObservations(20);

        $this->subscription('250.000');
        $this->observe();

        $series = $this->series(DateRange::of(CarbonImmutable::parse($this->today)->subDays(60)->toDateString(), $this->today), 'day');

        self::assertTrue($series['available']);
        self::assertCount(2, $series['points'], 'two observations, two points — not sixty-one');

        $dates = array_column($series['points'], 'on');
        self::assertSame(CarbonImmutable::parse($this->today)->subDays(20)->toDateString(), $dates[0]);
        self::assertSame($this->today, $dates[1]);
    }

    #[Test]
    public function a_month_observed_with_no_change_still_carries_a_point(): void
    {
        /*
         * One contract at 95.000 a month, never changed, with the observer running on every day
         * of three whole months.
         *
         * `subscription_observations` holds ONE row for that: the first sighting. A series
         * sampled from it draws one point and leaves two months empty, under a caption telling
         * the reader that the empty months were not observed — which inverts the one distinction
         * the observation record exists to keep. The dates somebody looked on are in
         * `subscription_observation_runs`, which is why that table is written on every run
         * whether or not anything changed, and the book on each of those dates is the last
         * observation on or before it. Nothing is interpolated; three months that were observed
         * carry three points.
         */
        $order = $this->subscription('95.000');
        $this->observe();

        $start = CarbonImmutable::parse($this->today)->subMonths(3)->startOfMonth();
        $end = CarbonImmutable::parse($this->today)->subMonth()->endOfMonth();

        DB::table('subscription_observations')
            ->where('sales_order_id', $order->id)
            ->update(['observed_on' => $start->toDateString()]);
        DB::table('subscription_observation_runs')->delete();
        DB::table('odoo_connections')
            ->where('id', $this->connection->id)
            ->update(['subscription_history_from' => $start->toDateString()]);

        $rows = [];

        for ($day = $start; ! $day->greaterThan($end); $day = $day->addDay()) {
            $rows[] = [
                'odoo_connection_id' => $this->connection->id,
                'observed_on' => $day->toDateString(),
                'subscriptions_seen' => 1,
                // Nothing changed on any of them: that is the fact being tested.
                'observations_written' => $day->equalTo($start) ? 1 : 0,
                'ran_at' => now(),
            ];
        }

        DB::table('subscription_observation_runs')->insert($rows);

        $series = $this->series(DateRange::of($start->toDateString(), $end->toDateString()), 'month');

        self::assertTrue($series['available']);
        self::assertSame('covered', $series['coverage']['state']);
        self::assertCount(3, $series['points'], 'three months were observed on every day of them');

        $expected = [
            $start->endOfMonth()->toDateString(),
            $start->addMonth()->endOfMonth()->toDateString(),
            $end->toDateString(),
        ];

        self::assertSame($expected, array_column($series['points'], 'on'));

        foreach ($series['points'] as $point) {
            self::assertSame('95.000', $point['amount'], 'the book did not change, which is not the same as unknown');
            self::assertSame(1, $point['subscriptions']);
        }
    }

    #[Test]
    public function a_point_is_the_book_as_it_stood_on_that_date(): void
    {
        $growing = $this->subscription('100.000');
        $leaving = $this->subscription('400.000');
        $this->observe();
        $this->ageObservations(10);

        DB::table('sales_orders')->where('id', $growing->id)->update(['recurring_monthly' => '160.000']);
        DB::table('sales_orders')->where('id', $leaving->id)->update(['subscription_state' => SubscriptionState::CHURNED]);
        $this->observe();

        $series = $this->series(DateRange::of(CarbonImmutable::parse($this->today)->subDays(30)->toDateString(), $this->today), 'day');

        self::assertSame('500.000', $series['points'][0]['amount'], '100 + 400 on the first observation');
        self::assertSame(2, $series['points'][0]['subscriptions']);
        self::assertSame('160.000', $series['points'][1]['amount'], 'the churned contract has left the book');
        self::assertSame(1, $series['points'][1]['subscriptions']);
    }

    #[Test]
    public function a_monthly_series_takes_the_last_observation_in_each_month(): void
    {
        // Two observations inside one month, the later one worth more.
        $order = $this->subscription('100.000');
        $this->observe();
        $this->ageObservations(2);

        DB::table('sales_orders')->where('id', $order->id)->update(['recurring_monthly' => '180.000']);
        $this->observe();

        $series = $this->series(DateRange::of(CarbonImmutable::parse($this->today)->subDays(40)->toDateString(), $this->today), 'month');

        $thisMonth = array_values(array_filter(
            $series['points'],
            fn (array $point): bool => str_starts_with($point['on'], CarbonImmutable::parse($this->today)->format('Y-m')),
        ));

        self::assertCount(1, $thisMonth, 'one point per month, however often the month was observed');
        self::assertSame('180.000', $thisMonth[0]['amount'], 'a balance is what it stood at, not the average of the days');
    }

    #[Test]
    public function distinct_customers_are_counted_apart_from_contracts(): void
    {
        $one = $this->subscription('100.000');
        $two = $this->subscription('150.000');

        // Two contracts, one commercial partner behind both.
        DB::table('sales_orders')->where('id', $two->id)->update([
            'commercial_partner_odoo_id' => $one->commercial_partner_odoo_id,
        ]);

        $this->observe();

        $series = $this->series(DateRange::of(CarbonImmutable::parse($this->today)->subDays(5)->toDateString(), $this->today), 'day');

        self::assertSame(2, $series['points'][0]['subscriptions']);
        self::assertSame(1, $series['points'][0]['customers'], 'growth by contract is not growth by customer');
    }

    #[Test]
    public function a_point_holding_an_unconvertible_contract_reports_no_figure_at_all(): void
    {
        $this->subscription('100.000');
        // A currency this database has no rate for, in a company the reader holds.
        $foreign = $this->subscription('900.000', currency: 'JPY', companyId: $this->emirates);
        self::assertNotNull($foreign->id);

        $this->observe();

        $series = $this->series(DateRange::of(CarbonImmutable::parse($this->today)->subDays(5)->toDateString(), $this->today), 'day');

        self::assertNull(
            $series['points'][0]['amount'],
            'a total short by one contract is worse than no total',
        );
        self::assertSame(
            ['JPY'],
            array_column($series['unconvertible'], 'currency'),
            'and the currency that could not be converted is named',
        );
    }

    #[Test]
    public function a_period_before_observation_began_is_refused_by_name(): void
    {
        $this->subscription('100.000');
        $this->observe();

        $lastYear = CarbonImmutable::parse($this->today)->subYear();
        $series = $this->series(DateRange::of($lastYear->startOfMonth()->toDateString(), $lastYear->endOfMonth()->toDateString()), 'month');

        self::assertFalse($series['available']);
        self::assertNotNull($series['reason']);
        self::assertSame([], $series['points'], 'nothing is drawn for a period nobody observed');
    }

    #[Test]
    public function a_company_outside_the_readers_scope_is_not_in_the_book(): void
    {
        $this->subscription('100.000', companyId: $this->kuwait);
        $this->subscription('777.000', companyId: $this->emirates);
        $this->observe();

        $range = DateRange::of(CarbonImmutable::parse($this->today)->subDays(5)->toDateString(), $this->today);
        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->kuwait]),
            $range,
            'KWD',
        );

        $series = SubscriptionMovement::make()->series($context, $range, 'day');

        self::assertSame('100.000', $series['points'][0]['amount']);
        self::assertSame(1, $series['points'][0]['subscriptions']);
    }

    #[Test]
    public function the_endpoint_answers_the_same_series_and_needs_the_sales_permission(): void
    {
        $this->subscription('100.000');
        $this->observe();

        $this->getJson('/api/v1/analytics/subscriptions/series?grain=day')
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.currency', 'KWD')
            ->assertJsonPath('data.grain', 'day')
            ->assertJsonPath('data.points.0.amount', '100.000');

        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->kuwait]);
        $this->actingAs($reader)
            ->getJson('/api/v1/analytics/subscriptions/series')
            ->assertForbidden();
    }

    #[Test]
    public function an_unknown_grain_is_refused_rather_than_quietly_bucketed_by_month(): void
    {
        $this->subscription('100.000');
        $this->observe();

        $this->getJson('/api/v1/analytics/subscriptions/series?grain=fortnight')
            ->assertStatus(422)
            ->assertJsonValidationErrors('grain');
    }

    // ── Fixture ─────────────────────────────────────────────────────────────────────

    /** @return array{observed: bool, observed_on: ?string, subscriptions: int, written: int, reason: ?string} */
    private function observe(): array
    {
        return (new SubscriptionObserver($this->connection->fresh()))->observe();
    }

    private function ageObservations(int $days): void
    {
        DB::table('subscription_observations')->update([
            'observed_on' => DB::raw("observed_on - interval '{$days} days'"),
        ]);

        DB::table('subscription_observation_runs')->update([
            'observed_on' => DB::raw("observed_on - interval '{$days} days'"),
        ]);

        DB::table('odoo_connections')
            ->where('id', $this->connection->id)
            ->whereNotNull('subscription_history_from')
            ->update(['subscription_history_from' => DB::raw("subscription_history_from - interval '{$days} days'")]);
    }

    /** @return array<string, mixed> */
    private function series(DateRange $range, string $grain): array
    {
        return SubscriptionMovement::make()->series(
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->kuwait, $this->emirates]),
                $range,
                'KWD',
            ),
            $range,
            $grain,
        );
    }

    private function subscription(
        ?string $monthly,
        string $state = SubscriptionState::RUNNING,
        ?int $companyId = null,
        string $currency = 'KWD',
    ): SalesOrder {
        static $odooId = 91000;
        $odooId++;

        return SalesOrder::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->kuwait,
            'name' => 'SUB'.$odooId,
            'partner_odoo_id' => $odooId,
            'commercial_partner_odoo_id' => $odooId,
            'partner_name' => 'Customer '.$odooId,
            'date_order' => $this->today.' 09:00:00',
            'state' => 'sale',
            'currency_code' => $currency,
            'company_currency_code' => $currency,
            'amount_untaxed' => '0',
            'amount_tax' => '0',
            'amount_total' => '0',
            'is_subscription' => true,
            'subscription_state' => $state,
            'recurring_monthly' => $monthly,
            'next_invoice_date' => $this->today,
            'synced_at' => now(),
        ]);
    }

    private function rate(string $currency, string $rate, ?string $on = null): void
    {
        $this->rateRow($currency, 'KWD', $rate, $on);
        $this->rateRow('KWD', $currency, (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp), $on);
    }

    private function rateRow(string $currency, string $base, string $rate, ?string $on): void
    {
        CurrencyRate::query()->updateOrCreate(
            [
                'odoo_connection_id' => $this->connection->id,
                'currency_code' => $currency,
                'base_currency_code' => $base,
                'rate_date' => $on ?? CarbonImmutable::parse($this->today)->subYear()->toDateString(),
            ],
            [
                'rate' => $rate,
                'inverse_rate' => (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp),
            ],
        );
    }
}
