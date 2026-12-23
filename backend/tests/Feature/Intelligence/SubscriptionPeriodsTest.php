<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Business\Subscriptions\RenewalSchedule;
use App\Domain\Business\Subscriptions\SubscriptionCohorts;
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
 * Two periods that meet lose nothing between them, a contract that runs has completed nothing, and an
 * amount to come in another currency is valued or named.
 */
final class SubscriptionPeriodsTest extends TestCase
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

        // The mirror only observes a shape it reads.
        $connection->forceFill([
            'subscription_state' => SubscriptionSource::DISCOVERED,
            'subscription_shape' => SubscriptionSource::ORDER_FLAG,
        ])->save();

        $this->rate('AED', '12.5');

        $this->user = $this->userWithEverything([$this->kuwait, $this->emirates]);
        $this->actingAs($this->user);
    }

    #[Test]
    public function what_a_period_closes_with_is_what_the_next_one_opens_with(): void
    {
        $leaving = $this->subscription('400.000');
        $this->subscription('100.000');
        $this->observe();
        $this->ageObservations(1);
        // Seen on the last day of one period, gone on the first day of the next.
        DB::table('sales_orders')->where('id', $leaving->id)->update(['subscription_state' => SubscriptionState::CHURNED]);
        $this->observe();
        $this->ageObservations(20);
        $last = CarbonImmutable::parse($this->today)->subDays(21)->toDateString();
        $first = CarbonImmutable::parse($this->today)->subDays(20)->toDateString();
        $this->observe();

        $before = $this->bridge(DateRange::of($last, $last));
        $after = $this->bridge(DateRange::of($first, $this->today));

        self::assertSame('500.000', $before['closing']);
        self::assertSame(['500.000', '400.000', '100.000'], [$after['opening'], $after['churned'], $after['closing']]);
        // 400 of 500 left.
        self::assertSame(['80.00', '20.00'], [$after['rates']['revenue_churn'], $after['rates']['gross_revenue_retention']]);
        self::assertTrue($after['reconciles']);
    }

    #[Test]
    public function a_renewal_two_months_away_is_valued_as_every_other_figure_is(): void
    {
        // The rate of today exists, so nothing is missing: no rate can exist for a day that has not come.
        $this->rate('AED', '12.5', $this->today);
        $order = $this->subscription('1250.000', companyId: $this->emirates, currency: 'AED');
        DB::table('sales_orders')->where('id', $order->id)->update(['next_invoice_date' => CarbonImmutable::parse($this->today)->addDays(60)->toDateString()]);

        $due = RenewalSchedule::make()->dueWithin([$this->kuwait, $this->emirates], 90, 'KWD');

        // 1,250 dirhams at 12.5 to the dinar.
        self::assertSame([1, '100.000', [], true], [$due['count'], $due['total'], $due['unconvertible'], $due['is_complete']]);
        self::assertSame($this->today, $due['converted_on']);
        self::assertStringContainsString('at today\'s rate', $due['notes'][0]['en']);

        $answer = $this->getJson("/api/v1/analytics/subscriptions/renewals?days=90&companies[]={$this->kuwait}&companies[]={$this->emirates}")->assertOk();
        self::assertStringContainsString('محوَّلة بسعر اليوم', $answer->json('meta.note_ar'));
    }

    #[Test]
    public function an_amount_to_come_that_no_rate_converts_is_named_and_the_total_says_it_is_incomplete(): void
    {
        $this->subscription('100.000');
        $foreign = $this->subscription('300.000', currency: 'SAR');
        $silent = $this->subscription(null);
        $soon = CarbonImmutable::parse($this->today)->addDays(5)->toDateString();
        DB::table('sales_orders')->whereIn('id', [$foreign->id, $silent->id])->update(['next_invoice_date' => $soon]);

        $due = RenewalSchedule::make()->dueWithin([$this->kuwait], 30, 'KWD');

        self::assertSame([3, '100.000', false, 1], [$due['count'], $due['total'], $due['is_complete'], $due['without_amount']]);
        self::assertSame([['SAR', 1]], array_map(static fn (array $of): array => [$of['currency'], $of['subscriptions']], $due['unconvertible']));
        self::assertStringStartsWith('300.00', $due['unconvertible'][0]['amount']);
        self::assertStringContainsString('300.00', $due['notes'][0]['en']);
        self::assertStringContainsString('المجموع غير مكتمل', $due['notes'][1]['ar']);
    }

    #[Test]
    public function a_bridge_short_of_a_contract_no_rate_converts_says_so_beside_its_rates(): void
    {
        $this->subscription('100.000');
        $this->subscription('300.000', currency: 'SAR');
        $this->observe();
        $this->ageObservations(10);
        $this->observe();

        $bridge = $this->bridge(DateRange::of(CarbonImmutable::parse($this->today)->subDays(5)->toDateString(), $this->today));

        self::assertSame(['100.000', false], [$bridge['closing'], $bridge['is_complete']]);
        self::assertStringContainsString('leave out one contract in SAR', $bridge['basis']);
        self::assertStringContainsString('عقداً واحداً بعملة SAR', $bridge['basis_ar']);

        $rows = $this->getJson('/api/v1/reports/subscription_movement?range=custom&start='.$bridge['measured_from']."&end={$this->today}&companies[]={$this->kuwait}")->assertOk()->json('data.rows');
        self::assertSame('partial', $rows[0]['state']);
        self::assertStringContainsString('SAR', $rows[0]['reason']);
    }

    #[Test]
    public function a_contract_that_still_runs_has_completed_no_lifetime(): void
    {
        $over = $this->subscription('100.000', SubscriptionState::CHURNED);
        $runs = $this->subscription('100.000');
        $on = fn (int $days): string => CarbonImmutable::parse($this->today)->addDays($days)->toDateString();
        DB::table('sales_orders')->where('id', $over->id)->update(['first_contract_date' => $on(-200), 'subscription_start_date' => $on(-200), 'subscription_end_date' => $on(-100)]);
        // A fixed term of three years, signed a month ago.
        DB::table('sales_orders')->where('id', $runs->id)->update(['first_contract_date' => $on(-30), 'subscription_start_date' => $on(-30), 'subscription_end_date' => $on(1065)]);

        $lifetime = SubscriptionCohorts::lifetime([$this->kuwait]);

        self::assertSame(1, $lifetime['running']['subscriptions']);
        self::assertSame([1, '100.0'], [$lifetime['completed']['subscriptions'], $lifetime['completed']['mean_days']]);
    }

    private function observe(): array
    {
        return (new SubscriptionObserver($this->connection->fresh()))->observe();
    }

    /** Pretend the observations and runs recorded so far happened this many days ago. */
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
    private function bridge(DateRange $range): array
    {
        return SubscriptionMovement::make()->bridge(
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->kuwait, $this->emirates]),
                $range,
                'KWD',
            ),
            $range,
        );
    }

    private function subscription(
        ?string $monthly,
        string $state = SubscriptionState::RUNNING,
        ?int $companyId = null,
        string $currency = 'KWD',
        ?string $start = null,
        ?string $firstContract = null,
        ?string $end = null,
        string $orderState = 'sale',
    ): SalesOrder {
        static $odooId = 81000;
        $odooId++;

        return SalesOrder::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->kuwait,
            'name' => 'SUB'.$odooId,
            'partner_odoo_id' => $odooId,
            'commercial_partner_odoo_id' => $odooId,
            'partner_name' => 'Customer '.$odooId,
            'date_order' => ($start ?? $this->today).' 09:00:00',
            'state' => $orderState,
            'currency_code' => $currency,
            'company_currency_code' => $currency,
            'amount_untaxed' => '0',
            'amount_tax' => '0',
            'amount_total' => '0',
            'is_subscription' => true,
            'subscription_state' => $state,
            'recurring_monthly' => $monthly,
            'next_invoice_date' => $this->today,
            'subscription_start_date' => $start,
            'first_contract_date' => $firstContract,
            'subscription_end_date' => $end,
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
                'source' => 'test',
            ],
        );
    }
}
