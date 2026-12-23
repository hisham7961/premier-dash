<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Business\Subscriptions\SubscriptionCohorts;
use App\Domain\Business\Subscriptions\SubscriptionMovement;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Odoo\SubscriptionSource;
use App\Domain\Support\PeriodName;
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
 * The history this platform records about recurring revenue, and the questions it refuses.
 *
 * §17 asks for expansion, contraction, churned recurring revenue, revenue churn, customer churn,
 * net and gross revenue retention and cohort retention. Every one needs two measurements of the
 * same contract and Odoo supplies one, so this platform takes its own — which creates exactly the
 * failure mode this file exists to prevent: a figure that looks like history and is actually an
 * assumption about a period nobody observed.
 *
 * The temptations, in the order they are tested:
 *
 * - **Backfilling from the start date.** A contract that began in 2024 and was first seen today
 *   must have one observation, dated today, marked as a first sighting. An observation dated 2024
 *   would be a measurement nobody took, of an amount that may have changed five times since.
 * - **Reading an unobserved period as no change.** A bridge over last March, before observation
 *   began, must be refused and must name the day the record starts.
 * - **A bridge whose parts do not reconcile.** `closing = opening + new + expansion − contraction
 *   − churned` is asserted against the published components, not assumed.
 * - **Currency movement read as expansion.** Both ends are converted at one rate, so a dirham plan
 *   is not reported as having grown because the dinar moved.
 * - **Cohort retention of nought where nobody looked.** An unobserved month end is `observed:
 *   false` with a null share, never a zero.
 */
final class SubscriptionHistoryTest extends TestCase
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

    // ── Nothing is backfilled ───────────────────────────────────────────────────────

    #[Test]
    public function a_contract_signed_years_ago_is_observed_today_and_marked_as_a_first_sighting(): void
    {
        $order = $this->subscription('95.000', start: '2024-03-01', firstContract: '2024-03-01');

        $result = $this->observe();

        self::assertTrue($result['observed']);
        self::assertSame(1, $result['subscriptions']);
        self::assertSame(1, $result['written']);

        $rows = DB::table('subscription_observations')->where('sales_order_id', $order->id)->get();

        self::assertCount(1, $rows, 'A first sighting is one observation, not a history reconstructed from the start date.');
        self::assertSame($this->today, (string) $rows[0]->observed_on);
        self::assertTrue((bool) $rows[0]->first_sighting);
        self::assertSame('95.000000', (string) $rows[0]->recurring_monthly);

        // And nothing was dated to the contract's own start.
        self::assertSame(
            0,
            DB::table('subscription_observations')->where('observed_on', '<', $this->today)->count(),
            'No observation may predate the day this platform first looked.',
        );
    }

    #[Test]
    public function observing_twice_in_one_day_is_one_measurement_of_that_day(): void
    {
        $order = $this->subscription('95.000');

        $this->observe();
        DB::table('sales_orders')->where('id', $order->id)->update(['recurring_monthly' => '120.000']);
        $second = $this->observe();

        self::assertSame(1, $second['written']);
        self::assertSame(1, DB::table('subscription_observations')->where('sales_order_id', $order->id)->count());
        self::assertSame(
            '120.000000',
            (string) DB::table('subscription_observations')->where('sales_order_id', $order->id)->value('recurring_monthly'),
            "The day's own measurement is corrected, not duplicated.",
        );
    }

    #[Test]
    public function a_subscription_that_has_not_changed_writes_nothing_the_second_day(): void
    {
        $order = $this->subscription('95.000');

        $this->observe();
        $this->ageObservations(1);

        $second = $this->observe();

        self::assertSame(0, $second['written'], 'An unchanged subscription is not re-recorded every day.');
        self::assertSame(1, DB::table('subscription_observations')->where('sales_order_id', $order->id)->count());

        // The run is still recorded, which is what makes the day observed.
        self::assertSame(2, DB::table('subscription_observation_runs')->count());
    }

    #[Test]
    public function an_account_whose_shape_the_mirror_does_not_read_is_not_observed(): void
    {
        $this->connection->forceFill(['subscription_shape' => SubscriptionSource::SUBSCRIPTION_MODEL])->save();
        $this->subscription('95.000');

        $result = $this->observe();

        self::assertFalse($result['observed']);
        self::assertSame('no_mirrored_subscription_source', $result['reason']);
        self::assertSame(0, DB::table('subscription_observation_runs')->count());
        self::assertNull($this->connection->fresh()->subscription_history_from);
    }

    #[Test]
    public function an_account_with_no_subscriptions_still_records_that_it_was_looked_at(): void
    {
        $result = $this->observe();

        self::assertTrue($result['observed']);
        self::assertSame(0, $result['subscriptions']);
        self::assertSame(1, DB::table('subscription_observation_runs')->count());
        self::assertSame(
            0,
            (int) DB::table('subscription_observation_runs')->value('subscriptions_seen'),
            'Nought seen is an answer; nobody looking is a gap, and these must not be the same row.',
        );
    }

    // ── A contract Odoo stopped calling a subscription ──────────────────────────────

    #[Test]
    public function a_contract_odoo_stops_flagging_is_observed_as_gone_and_not_left_billing(): void
    {
        // `is_subscription` is an optional Odoo field: an uninstalled module or a narrowed read
        // right makes the mapper write null, with `removed_at` still null because the order
        // itself is still there. The observer's SELECT then returned nothing for it and its last
        // billing observation stood for ever — recurring revenue kept reporting a contract
        // nobody is billing and churn never reported it. Nothing is deleted in this test.
        $gone = $this->subscription('95.000');
        $kept = $this->subscription('40.000');

        $this->observe();
        $this->ageObservations(1);

        DB::table('sales_orders')->where('id', $gone->id)->update(['is_subscription' => null]);

        $second = $this->observe();

        // One contract is still flagged, so the account has one — not two, and not none.
        self::assertSame(1, $second['subscriptions']);
        self::assertSame(1, $second['written']);

        $rows = DB::table('subscription_observations')
            ->where('sales_order_id', $gone->id)
            ->orderBy('observed_on')
            ->get();

        self::assertCount(2, $rows, 'The departure is a second measurement, not a rewrite of the first.');
        self::assertSame('95.000000', (string) $rows[0]->recurring_monthly);
        self::assertSame($this->today, (string) $rows[1]->observed_on);
        self::assertSame(SubscriptionState::CHURNED, (string) $rows[1]->subscription_state);
        self::assertNull($rows[1]->recurring_monthly, 'A contract nobody is billing is worth nothing, not its last amount.');
        self::assertFalse((bool) $rows[1]->first_sighting);

        // And the one still flagged was not touched: an unchanged contract is not re-recorded.
        self::assertSame(1, DB::table('subscription_observations')->where('sales_order_id', $kept->id)->count());
    }

    #[Test]
    public function the_departure_reaches_the_figures_as_churn_rather_than_as_recurring_revenue(): void
    {
        $gone = $this->subscription('95.000');
        $this->subscription('40.000');

        $this->observe();
        $this->ageObservations(1);
        DB::table('sales_orders')->where('id', $gone->id)->update(['is_subscription' => null]);
        $this->observe();

        $yesterday = CarbonImmutable::parse($this->today)->subDay()->toDateString();
        $bridge = $this->bridge(DateRange::of($yesterday, $this->today));

        self::assertTrue($bridge['available'], (string) ($bridge['reason'] ?? ''));
        self::assertSame('135.000', (string) $bridge['opening']);
        self::assertSame('40.000', (string) $bridge['closing']);
        self::assertSame('95.000', (string) $bridge['churned']);
        self::assertTrue($bridge['reconciles']);
    }

    #[Test]
    public function a_flag_that_stops_arriving_for_the_whole_book_is_not_recorded_as_every_contract_ending(): void
    {
        // The other side of the same question, and the reason the de-flagged arm is guarded.
        // Reconciliation refuses to mark anything removed when a whole-model read came back
        // empty, because a domain or permission change is likelier than every record being
        // deleted (`SyncRunner::markRemoved()`). The flag has no such guard of its own: losing
        // the field de-flags the entire book at once, and recording that would invent the end of
        // every contract the business has — on a day nothing happened to any of them.
        $first = $this->subscription('95.000');
        $second = $this->subscription('40.000');

        $this->observe();
        $this->ageObservations(1);

        DB::table('sales_orders')
            ->whereIn('id', [$first->id, $second->id])
            ->update(['is_subscription' => null]);

        $result = $this->observe();

        self::assertSame(0, $result['subscriptions'], 'Nought flagged is what the run records.');
        self::assertSame(0, $result['written'], 'And nothing is written, because nothing was measured.');
        self::assertSame(2, DB::table('subscription_observations')->count());
        self::assertSame(
            0,
            DB::table('subscription_observations')->where('subscription_state', SubscriptionState::CHURNED)->count(),
        );
    }

    #[Test]
    public function an_order_odoo_never_called_a_subscription_is_not_observed_at_all(): void
    {
        // A first sighting of an absence is not a measurement of a contract, so widening the
        // SELECT must not start writing rows for ordinary sales orders.
        $order = $this->subscription('95.000');
        DB::table('sales_orders')->where('id', $order->id)->update(['is_subscription' => null]);
        $this->subscription('40.000');

        $result = $this->observe();

        self::assertSame(1, $result['subscriptions']);
        self::assertSame(1, $result['written']);
        self::assertSame(0, DB::table('subscription_observations')->where('sales_order_id', $order->id)->count());
    }

    #[Test]
    public function the_reports_centre_prints_the_four_rates_rather_than_four_blanks(): void
    {
        /*
         * The gap that let a defect live for the life of the report. `EngineRows` read each rate
         * as an array of `{state, value, reason}`; the bridge publishes them as plain strings, so
         * `is_array()` was false every time and all four printed as `unavailable` with no reason
         * at all on every COVERED window. The one shipped assertion exercised an UNCOVERED
         * window, where the same code is accidentally right — so nothing was ever asserted about
         * the case the report exists for.
         *
         * A contract billing at both ends of the window: opening and closing agree, so every
         * retention rate is a hundred per cent and every churn rate is nought. Those are figures,
         * not blanks, and they are what this case is for.
         */
        $this->subscription('95.000');

        $this->observe();
        $this->ageObservations(1);
        $this->observe();

        $yesterday = CarbonImmutable::parse($this->today)->subDay()->toDateString();

        $rows = $this->actingAs($this->user)
            ->getJson('/api/v1/reports/subscription_movement?'.http_build_query([
                'start' => $yesterday,
                'end' => $this->today,
                'range' => 'custom',
            ]))
            ->assertOk()
            ->json('data.rows');

        $rates = [];

        foreach ($rows as $row) {
            if (in_array($row['figure'], ['gross_revenue_retention', 'net_revenue_retention', 'revenue_churn', 'customer_churn'], true)) {
                $rates[$row['figure']] = $row;
            }
        }

        self::assertCount(4, $rates, 'The bridge report stopped printing its rates.');

        foreach ($rates as $figure => $row) {
            self::assertSame('ok', $row['state'], "{$figure} is printed as unavailable on a covered window.");
            self::assertNotNull($row['value'], "{$figure} carries no figure on a covered window.");
            self::assertNull($row['reason'], "{$figure} gives a reason for being empty while carrying a figure.");
        }

        self::assertSame('100.000', (string) $rates['gross_revenue_retention']['value']);
        self::assertSame('100.000', (string) $rates['net_revenue_retention']['value']);
        self::assertSame('0.000', (string) $rates['revenue_churn']['value']);
        self::assertSame('0.000', (string) $rates['customer_churn']['value']);
    }

    // ── An unobserved period is refused ─────────────────────────────────────────────

    #[Test]
    public function a_period_before_observation_began_is_refused_and_names_the_first_observed_day(): void
    {
        $this->subscription('95.000');
        $this->observe();

        $bridge = $this->bridge(DateRange::of('2026-01-01', '2026-01-31'));

        self::assertFalse($bridge['available']);
        self::assertSame('no_subscription_history', $bridge['reason']);
        self::assertNull($bridge['opening']);
        self::assertNull($bridge['closing']);
        self::assertStringContainsString(PeriodName::day($this->today, 'en'), (string) $bridge['basis']);
        self::assertNotSame('', trim((string) $bridge['basis_ar']));
    }

    #[Test]
    public function a_platform_that_has_never_observed_says_so_rather_than_reporting_no_change(): void
    {
        $this->subscription('95.000');

        $bridge = $this->bridge(DateRange::of($this->today, $this->today));

        self::assertFalse($bridge['available']);
        self::assertSame('no_subscription_history', $bridge['reason']);
        self::assertStringContainsString('has not yet recorded', (string) $bridge['basis']);
    }

    #[Test]
    public function a_period_that_begins_before_the_record_is_measured_from_the_record_and_says_so(): void
    {
        $this->subscription('95.000');
        $this->observe();

        // A month-long window whose start predates the single observation.
        $start = CarbonImmutable::parse($this->today)->subDays(20)->toDateString();
        $bridge = $this->bridge(DateRange::of($start, $this->today));

        self::assertTrue($bridge['available']);
        self::assertSame('partial', $bridge['coverage']['state']);
        self::assertSame($this->today, $bridge['measured_from'], 'The comparison starts where the measurements start.');
        self::assertStringContainsString('began on '.PeriodName::day($this->today, 'en'), (string) $bridge['coverage']['detail']);
        self::assertStringContainsString(PeriodName::day($this->today, 'ar'), (string) $bridge['coverage']['detail_ar']);
    }

    // ── A contract Odoo no longer holds ─────────────────────────────────────────────

    #[Test]
    public function a_subscription_odoo_no_longer_holds_leaves_the_observed_book(): void
    {
        /*
         * Two contracts observed a month ago; one of them deleted in Odoo, which reconciliation
         * records by marking `removed_at`; both observed again today.
         *
         * The observer writes rows only for subscriptions it can still see, so a deleted
         * contract produces no further observation and `snapshot()` served its last one for
         * ever: recurring revenue was overstated by its amount from then on, and because it
         * never left the book it never appeared as churn either. The mark is itself a dated
         * measurement — the day reconciliation found Odoo no longer had the order — so the
         * contract is billing up to that day and not after it, which is what the figures
         * need.
         */
        $staying = $this->subscription('150.000');
        $deleted = $this->subscription('50.000');

        $this->observe();
        $this->ageObservations(30);
        $opened = CarbonImmutable::parse($this->today)->subDays(30)->toDateString();

        // Odoo no longer has it. Nothing else about the row changes: the amount and the stage
        // stay exactly as they were, which is the whole difficulty.
        DB::table('sales_orders')->where('id', $deleted->id)->update(['removed_at' => now()]);

        $this->observe();

        $bridge = $this->bridge(DateRange::of($opened, $this->today));

        self::assertTrue($bridge['available']);
        self::assertSame('200.000', $bridge['opening'], '150 + 50, both of them in Odoo a month ago');
        self::assertSame('150.000', $bridge['closing'], 'the deleted contract is not recurring revenue now');
        self::assertSame('50.000', $bridge['churned'], 'and the book did not merely forget it');
        self::assertSame(1, $bridge['counts']['closing']);
        self::assertSame(1, $bridge['counts']['churned']);
        self::assertTrue($bridge['reconciles']);

        // The two engines have to agree. `recurring_revenue` reads the mirror directly and
        // already excludes a removed order; the bridge reads the observations, and before this
        // the Subscription Intelligence screen and the Reports Centre printed two different
        // figures for the same words.
        self::assertSame(
            $this->recurringRevenueNow(),
            $bridge['closing'],
            'the snapshot metric and the observed book answer "recurring revenue now" the same way',
        );
    }

    #[Test]
    public function a_contract_is_in_the_book_up_to_the_day_odoo_stopped_holding_it(): void
    {
        // The mark is dated, so it cannot rewrite what was true before it. A window that closes
        // before reconciliation ran still reports the contract as billing at both ends, because
        // on both of those days this platform looked and Odoo had it.
        $deleted = $this->subscription('50.000');

        $this->observe();
        $this->ageObservations(30);
        $opened = CarbonImmutable::parse($this->today)->subDays(30)->toDateString();

        $this->observe();
        $this->ageObservations(10);
        $closed = CarbonImmutable::parse($this->today)->subDays(10)->toDateString();

        DB::table('sales_orders')->where('id', $deleted->id)->update(['removed_at' => now()]);

        $earlier = $this->bridge(DateRange::of($opened, $closed));

        self::assertSame('50.000', $earlier['opening']);
        self::assertSame('50.000', $earlier['closing'], 'Odoo still had it on both of those days');
        self::assertSame('0.000', $earlier['churned']);
    }

    // ── The bridge reconciles ───────────────────────────────────────────────────────

    #[Test]
    public function the_five_parts_add_up_to_the_two_ends(): void
    {
        $steady = $this->subscription('100.000');
        $growing = $this->subscription('200.000');
        $shrinking = $this->subscription('300.000');
        $leaving = $this->subscription('400.000');

        $this->observe();
        $this->ageObservations(30);
        $opened = CarbonImmutable::parse($this->today)->subDays(30)->toDateString();

        // A month later: one grew, one shrank, one churned, one arrived.
        DB::table('sales_orders')->where('id', $growing->id)->update(['recurring_monthly' => '260.000']);
        DB::table('sales_orders')->where('id', $shrinking->id)->update(['recurring_monthly' => '250.000']);
        DB::table('sales_orders')->where('id', $leaving->id)->update(['subscription_state' => SubscriptionState::CHURNED]);
        $arriving = $this->subscription('500.000');

        $this->observe();

        $bridge = $this->bridge(DateRange::of($opened, $this->today));

        self::assertTrue($bridge['available']);
        self::assertSame('1000.000', $bridge['opening'], '100 + 200 + 300 + 400');
        self::assertSame('500.000', $bridge['new']);
        self::assertSame('60.000', $bridge['expansion']);
        self::assertSame('50.000', $bridge['contraction']);
        self::assertSame('400.000', $bridge['churned']);
        self::assertSame('1110.000', $bridge['closing'], '100 + 260 + 250 + 500');
        self::assertTrue($bridge['reconciles'], 'opening + new + expansion - contraction - churned must equal closing');

        self::assertSame(4, $bridge['counts']['opening']);
        self::assertSame(4, $bridge['counts']['closing']);
        self::assertSame(1, $bridge['counts']['new']);
        self::assertSame(1, $bridge['counts']['expanded']);
        self::assertSame(1, $bridge['counts']['contracted']);
        self::assertSame(1, $bridge['counts']['churned']);
        self::assertSame(1, $bridge['counts']['unchanged']);

        // The identity, recomputed here from the published strings rather than trusted.
        $sum = BigDecimal::of($bridge['opening'])
            ->plus($bridge['new'])
            ->plus($bridge['expansion'])
            ->minus($bridge['contraction'])
            ->minus($bridge['churned']);

        self::assertSame(0, $sum->compareTo(BigDecimal::of($bridge['closing'])));

        // And so do the four rates §17 names.
        self::assertSame('55.00', $bridge['rates']['gross_revenue_retention'], '(1000 - 400 - 50) / 1000');
        self::assertSame('61.00', $bridge['rates']['net_revenue_retention'], '(1000 - 400 - 50 + 60) / 1000');
        self::assertSame('40.00', $bridge['rates']['revenue_churn']);
        self::assertSame('25.00', $bridge['rates']['customer_churn'], 'one of four customers left');
    }

    /**
     * Customer churn is the customers who left, not the customers who cancelled something.
     *
     * The numerator was `count($customers['churned'])` — customers holding at least one CHURNED
     * CONTRACT — against a denominator of the customers BILLING at the opening. Two different
     * populations, so a customer who cancelled one of three contracts and went on paying for the
     * other two counted as churned and the rate overstated. The set that makes it right was
     * already being computed and never read.
     *
     * One customer with three contracts, cancelling one, beside one customer who leaves outright.
     * Customer churn is 50% — one of two customers gone — not 100%.
     */
    #[Test]
    public function a_customer_still_paying_for_another_contract_has_not_churned(): void
    {
        $stays = $this->subscriptionFor(7001, '100.000');
        $alsoStays = $this->subscriptionFor(7001, '200.000');
        $cancelled = $this->subscriptionFor(7001, '300.000');
        $leaves = $this->subscriptionFor(7002, '400.000');

        $this->observe();
        $this->ageObservations(30);
        $opened = CarbonImmutable::parse($this->today)->subDays(30)->toDateString();

        DB::table('sales_orders')->whereIn('id', [$cancelled->id, $leaves->id])
            ->update(['subscription_state' => SubscriptionState::CHURNED]);

        $this->observe();

        $bridge = $this->bridge(DateRange::of($opened, $this->today));

        self::assertSame('700.000', $bridge['churned'], '300 cancelled plus 400 departed');
        self::assertSame(2, $bridge['counts']['churned'], 'two contracts stopped billing');

        self::assertSame(
            2,
            $bridge['counts']['customers_with_a_churned_contract'],
            'Both customers hold a contract that churned, which is what this figure counts and '
            .'what it is now named after.',
        );
        self::assertSame(
            1,
            $bridge['counts']['customers_lost'],
            'Only one of the two stopped billing altogether.',
        );
        self::assertSame(
            '50.00',
            $bridge['rates']['customer_churn'],
            'One of two opening customers left. 100% is the figure the two-population numerator '
            .'produced, and it is a customer the business is still being paid by.',
        );

        // Still billing, under the same customer: the premise of the case.
        self::assertSame(2, $bridge['counts']['closing']);
        self::assertSame('300.000', $bridge['closing'], (string) ($stays->id + $alsoStays->id));
    }

    /**
     * First contact with a book that already existed is not growth.
     *
     * The observer has recorded `first_sighting` since V3 and the bridge never read it, so a
     * scope opening on the first day of mirroring reported the whole existing book as new
     * recurring revenue. `newly_observed` is published as a component OF `new`, so the
     * reconciling identity is untouched.
     *
     * The discriminator is not `first_sighting` alone — which is what
     * `docs/v3/SUBSCRIPTION_INTELLIGENCE.md` prescribed — because a contract genuinely signed
     * inside the window is a first sighting too. It is a first sighting whose contract STARTED
     * before the window, so the two below are told apart.
     */
    #[Test]
    public function a_contract_met_for_the_first_time_is_reported_apart_from_one_that_began(): void
    {
        // An observation at the opening with nothing in it, so the window's first measured day is
        // the opening and not the day the contracts appear. Without it the bridge clamps `from` to
        // the only observation there is, opening and closing are the same snapshot, and nothing
        // is new — which is a true answer to a different question.
        $this->observe();
        $this->ageObservations(30);
        $opened = CarbonImmutable::parse($this->today)->subDays(30)->toDateString();

        // Both of these are first sightings: the platform has not seen either before. One was
        // signed two years ago and one inside the window, and that is the whole difference.
        $existing = $this->subscription('100.000', firstContract: CarbonImmutable::parse($opened)->subYears(2)->toDateString());
        $signed = $this->subscription('40.000', firstContract: CarbonImmutable::parse($opened)->addDays(5)->toDateString());

        $this->observe();

        $bridge = $this->bridge(DateRange::of($opened, $this->today));

        self::assertSame('140.000', $bridge['new'], 'Both arrived in the book inside the window.');
        self::assertSame(
            '100.000',
            $bridge['newly_observed'],
            'The two-year-old contract is this platform meeting an existing book, not growth.',
        );
        self::assertSame(1, $bridge['counts']['newly_observed']);
        self::assertSame(2, $bridge['counts']['new']);

        // The identity still holds with the component published inside it.
        self::assertTrue($bridge['reconciles']);
        self::assertSame('0.000', $bridge['opening'], 'Nothing was in the book at the opening.');
        self::assertSame('140.000', $bridge['closing'], 'Order '.$existing->id.' and order '.$signed->id);
    }

    /**
     * A renewal whose successor the mirror cannot see is still churn, and the payload says so.
     *
     * The residue, and the only renewal case that is. Odoo moves a renewed order to `5_renewed`
     * and writes the revenue onto a successor; where the link between the two is mirrored the
     * bridge nets them off (see the two cases below). Where it is not — an Odoo without the
     * field, a successor outside the companies being measured, an order not re-read since the
     * link was added — the whole amount still leaves as churn, which is the behaviour that was
     * there before, and `counts.renewed_unlinked` is how many are in that position. No successor
     * order exists in this fixture, so this is exactly the unlinked arm.
     */
    #[Test]
    public function a_renewal_whose_successor_is_not_mirrored_is_still_counted_as_churn(): void
    {
        $renewed = $this->subscription('500.000');
        $departed = $this->subscription('200.000');

        $this->observe();
        $this->ageObservations(30);
        $opened = CarbonImmutable::parse($this->today)->subDays(30)->toDateString();

        DB::table('sales_orders')->where('id', $renewed->id)
            ->update(['subscription_state' => SubscriptionState::RENEWED]);
        DB::table('sales_orders')->where('id', $departed->id)
            ->update(['subscription_state' => SubscriptionState::CHURNED]);

        $this->observe();

        $bridge = $this->bridge(DateRange::of($opened, $this->today));

        self::assertSame('700.000', $bridge['churned'], 'Both left the billing book.');
        self::assertSame(2, $bridge['counts']['churned']);
        self::assertSame(0, $bridge['counts']['renewed'], 'nothing could be netted off: no successor is mirrored');
        self::assertSame(
            1,
            $bridge['counts']['renewed_unlinked'],
            'One of the two is a renewal whose successor this mirror cannot see. Without the count '
            .'nothing on the payload says why the churn is what it is.',
        );
        self::assertTrue($bridge['reconciles']);

        /*
         * And here the four rates are withheld, which they were not when this test shipped.
         *
         * **The owner's decision of 2026-12-19**, on the board's recommendation. Before it, this
         * fixture published `gross_revenue_retention` '0.00', `net_revenue_retention` '0.00',
         * `revenue_churn` '100.00' and `customer_churn` '100.00' — the maximum possible wrong
         * value on a book where half of what left only moved — with the disclosure carried in the
         * detectors' prose and nothing on the payload itself. One of the two contracts that closed
         * is an unmatched renewal, which is a half and so far above a tenth that no reading of the
         * threshold leaves these published.
         *
         * The amounts above are deliberately NOT withheld with them: `churned` really is 700.000
         * of contracts that stopped billing, and the identity still reconciles. It is the four
         * RATES that cannot be stood behind, because each divides a churn figure the residue
         * inflates by a book it does not.
         */
        self::assertTrue($bridge['rates_withheld']);
        self::assertNull($bridge['rates']['gross_revenue_retention'], 'was 0.00 before the decision');
        self::assertNull($bridge['rates']['net_revenue_retention'], 'was 0.00 before the decision');
        self::assertNull($bridge['rates']['revenue_churn'], 'was 100.00 before the decision');
        self::assertNull($bridge['rates']['customer_churn'], 'was 100.00 before the decision');

        // Never a silent omission: the reason says what happened and names both counts, in both
        // languages, so a reader sees an explanation where a figure was rather than a blank.
        self::assertStringContainsString(
            'could not be matched to a successor',
            (string) $bridge['rates_reason'],
        );
        self::assertStringContainsString('1 of the 2 contracts', (string) $bridge['rates_reason']);
        self::assertNotNull($bridge['rates_reason_ar']);
        self::assertStringNotContainsString(
            'could not be matched',
            (string) $bridge['rates_reason_ar'],
            'the Arabic reason is Arabic prose, not the English sentence',
        );
    }

    /**
     * The threshold itself: a tenth of the contracts that closed, and the two sides of it.
     *
     * **The owner's decision of 2026-12-19**, on the board's recommendation, settling the half of
     * `renewal-into-a-successor-is-reported-as-total-churn` that was left to them. Withholding the
     * four rates on ANY unmatched renewal would empty four cards on a book where one closure in
     * fifty moved rather than left; publishing them on any residue at all is what produced revenue
     * churn 100% for a month in which nothing was lost. The line drawn is a tenth of the contracts
     * that left the billing book.
     *
     * One fixture, measured twice over the same window, so the only thing that differs between
     * the two readings is the size of the denominator. Ten closures with one unmatched renewal is
     * exactly a tenth and withholds; one more closure makes it eleven, which is under a tenth, and
     * the rates come back. The boundary is asserted ON the boundary because that is the only
     * place an off-by-one in the predicate can hide.
     *
     * `counts.renewed_unlinked` is counted in the churn branch BESIDE `counts.churned`, never
     * instead of it, so the denominator is `churned + renewed` — adding `renewed_unlinked` to it
     * would count the residue twice. That is why eleven closures here read as eleven and not as
     * twelve.
     */
    #[Test]
    public function the_rates_are_withheld_at_a_tenth_of_the_closed_contracts_and_published_below_it(): void
    {
        $orders = [];

        for ($i = 0; $i < 12; $i++) {
            $orders[] = $this->subscription('100.000');
        }

        $this->observe();
        $this->ageObservations(30);
        $opened = CarbonImmutable::parse($this->today)->subDays(30)->toDateString();
        $window = DateRange::of($opened, $this->today);

        // One renewal with no successor anywhere in the mirror, and nine outright departures:
        // ten contracts closed, one of them unmatched. A tenth exactly.
        DB::table('sales_orders')->where('id', $orders[0]->id)
            ->update(['subscription_state' => SubscriptionState::RENEWED]);
        DB::table('sales_orders')->whereIn('id', array_map(
            static fn (SalesOrder $order): int => $order->id,
            array_slice($orders, 1, 9),
        ))->update(['subscription_state' => SubscriptionState::CHURNED]);

        $this->observe();

        $atTheThreshold = $this->bridge($window);

        self::assertSame(10, $atTheThreshold['counts']['churned']);
        self::assertSame(0, $atTheThreshold['counts']['renewed']);
        self::assertSame(1, $atTheThreshold['counts']['renewed_unlinked']);
        self::assertTrue(
            $atTheThreshold['rates_withheld'],
            'one unmatched renewal in ten closures is a tenth, and a tenth is material',
        );
        self::assertNull($atTheThreshold['rates']['revenue_churn']);
        self::assertStringContainsString('1 of the 10 contracts', (string) $atTheThreshold['rates_reason']);

        // The amounts are untouched by the withholding, and still reconcile.
        self::assertSame('1200.000', $atTheThreshold['opening']);
        self::assertSame('1000.000', $atTheThreshold['churned']);
        self::assertTrue($atTheThreshold['reconciles']);

        // One more departure: eleven closed, still one unmatched, which is under a tenth.
        DB::table('sales_orders')->where('id', $orders[10]->id)
            ->update(['subscription_state' => SubscriptionState::CHURNED]);

        $this->observe();

        $belowIt = $this->bridge($window);

        self::assertSame(11, $belowIt['counts']['churned']);
        self::assertSame(1, $belowIt['counts']['renewed_unlinked']);
        self::assertFalse(
            $belowIt['rates_withheld'],
            'one in eleven is below a tenth, so the four rates are published with the disclosure '
            .'the detectors carry rather than removed from the owner\'s screen',
        );
        self::assertNull($belowIt['rates_reason']);
        self::assertSame('1200.000', $belowIt['opening']);
        self::assertSame('1100.000', $belowIt['churned']);
        self::assertSame('8.33', $belowIt['rates']['gross_revenue_retention'], '(1200 - 1100) / 1200');
        self::assertSame('8.33', $belowIt['rates']['net_revenue_retention']);
        self::assertSame('91.67', $belowIt['rates']['revenue_churn'], '1100 / 1200');
        self::assertSame('91.67', $belowIt['rates']['customer_churn'], 'eleven of twelve customers left');
        self::assertTrue($belowIt['reconciles']);
    }

    /**
     * A book where nothing closed withholds nothing, however the predicate is written.
     *
     * The denominator of the materiality test is the contracts that closed, and a denominator of
     * nought must not withhold: a month in which no contract left the book has no residue either —
     * `renewed_unlinked` is a subset of the churn — and four rates emptied by a division by nought
     * would be the decision applied backwards.
     */
    #[Test]
    public function a_month_in_which_nothing_closed_withholds_nothing(): void
    {
        $this->subscription('100.000');
        $this->subscription('200.000');

        $this->observe();
        $this->ageObservations(30);

        $this->observe();

        $bridge = $this->bridge(DateRange::of(
            CarbonImmutable::parse($this->today)->subDays(30)->toDateString(),
            $this->today,
        ));

        self::assertSame(0, $bridge['counts']['churned']);
        self::assertSame(0, $bridge['counts']['renewed']);
        self::assertSame(0, $bridge['counts']['renewed_unlinked']);
        self::assertFalse($bridge['rates_withheld']);
        self::assertNull($bridge['rates_reason']);
        self::assertSame('100.00', $bridge['rates']['gross_revenue_retention']);
        self::assertSame('0.00', $bridge['rates']['revenue_churn']);
    }

    /**
     * A renewal Odoo records the link for is revenue that MOVED, and moved revenue is not churn.
     *
     * The predecessor stops billing and the successor starts on the same day, for the same
     * customer, at the same amount. Before `subscription_parent_odoo_id` was mirrored the bridge
     * could see only those two facts separately and published revenue churn 100%, customer churn
     * 100% and net revenue retention 0% for a month in which nothing was lost at all — the
     * maximum possible wrong value, on a card that leads the page at URGENT.
     *
     * The identity is asserted as well as the components: the whole point of netting a renewal
     * off inside `expansion`/`contraction` rather than beside them is that
     * `opening + new + expansion − contraction − churned = closing` keeps holding.
     */
    #[Test]
    public function a_contract_renewed_into_a_successor_is_neither_churn_nor_new(): void
    {
        $renewed = $this->subscription('100.000');

        $this->observe();
        $this->ageObservations(10);
        $opened = CarbonImmutable::parse($this->today)->subDays(10)->toDateString();

        $this->renewInto($renewed, '100.000');
        $this->observe();

        $bridge = $this->bridge(DateRange::of($opened, $this->today));

        self::assertSame('100.000', $bridge['opening']);
        self::assertSame('100.000', $bridge['closing'], 'the successor carries exactly what the predecessor did');
        self::assertSame('0.000', $bridge['churned'], 'nothing left the business');
        self::assertSame('0.000', $bridge['new'], 'and no revenue arrived that was not already there');
        self::assertSame('0.000', $bridge['expansion']);
        self::assertSame('0.000', $bridge['contraction']);
        self::assertSame(0, $bridge['counts']['churned']);
        self::assertSame(0, $bridge['counts']['new']);
        self::assertSame(1, $bridge['counts']['renewed']);
        self::assertSame(0, $bridge['counts']['renewed_unlinked']);
        self::assertSame(0, $bridge['counts']['customers_with_a_churned_contract']);
        self::assertSame(0, $bridge['counts']['customers_lost']);
        self::assertSame('100.00', $bridge['rates']['gross_revenue_retention']);
        self::assertSame('100.00', $bridge['rates']['net_revenue_retention']);
        self::assertSame('0.00', $bridge['rates']['revenue_churn']);
        self::assertSame('0.00', $bridge['rates']['customer_churn']);
        self::assertTrue($bridge['reconciles']);
    }

    /** A renewal signed at a higher amount is expansion of the difference, not 100% churn and new. */
    #[Test]
    public function a_renewal_at_a_higher_amount_is_expansion_of_the_difference_only(): void
    {
        $renewed = $this->subscription('100.000');

        $this->observe();
        $this->ageObservations(10);
        $opened = CarbonImmutable::parse($this->today)->subDays(10)->toDateString();

        $this->renewInto($renewed, '120.000');
        $this->observe();

        $bridge = $this->bridge(DateRange::of($opened, $this->today));

        self::assertSame('100.000', $bridge['opening']);
        self::assertSame('120.000', $bridge['closing']);
        self::assertSame('20.000', $bridge['expansion'], 'only the difference between the two contracts is change');
        self::assertSame('0.000', $bridge['churned']);
        self::assertSame('0.000', $bridge['new']);
        self::assertSame(1, $bridge['counts']['expanded']);
        self::assertSame(1, $bridge['counts']['renewed']);
        self::assertSame('120.00', $bridge['rates']['net_revenue_retention']);
        self::assertSame('100.00', $bridge['rates']['gross_revenue_retention']);
        self::assertTrue($bridge['reconciles']);
    }

    #[Test]
    public function a_paused_subscription_leaves_the_book_and_returning_rejoins_it(): void
    {
        $order = $this->subscription('100.000');
        $this->observe();
        $this->ageObservations(10);
        $opened = CarbonImmutable::parse($this->today)->subDays(10)->toDateString();

        DB::table('sales_orders')->where('id', $order->id)->update(['subscription_state' => SubscriptionState::PAUSED]);
        $this->observe();

        $bridge = $this->bridge(DateRange::of($opened, $this->today));

        self::assertSame('100.000', $bridge['opening']);
        self::assertSame('0.000', $bridge['closing'], 'A paused contract bills nothing.');
        self::assertSame('100.000', $bridge['churned'], 'and leaves the recurring book while it is paused');
        self::assertTrue($bridge['reconciles']);
    }

    #[Test]
    public function a_subscription_with_no_recorded_amount_is_not_in_the_book_at_either_end(): void
    {
        $measured = $this->subscription('100.000');
        $unmeasured = $this->subscription(null);

        $this->observe();
        $this->ageObservations(5);
        $opened = CarbonImmutable::parse($this->today)->subDays(5)->toDateString();

        // The unmeasured one gains an amount: that is new recurring revenue, correctly.
        DB::table('sales_orders')->where('id', $unmeasured->id)->update(['recurring_monthly' => '70.000']);
        $this->observe();

        $bridge = $this->bridge(DateRange::of($opened, $this->today));

        self::assertSame('100.000', $bridge['opening']);
        self::assertSame('70.000', $bridge['new']);
        self::assertSame('170.000', $bridge['closing']);
        self::assertTrue($bridge['reconciles']);
        unset($measured);
    }

    // ── One exchange rate ───────────────────────────────────────────────────────────

    #[Test]
    public function a_currency_that_moved_is_not_reported_as_expansion(): void
    {
        $this->subscription('1250.000', companyId: $this->emirates, currency: 'AED');

        $this->observe();
        $this->ageObservations(30);
        $opened = CarbonImmutable::parse($this->today)->subDays(30)->toDateString();

        // The dinar moves: 12.5 dirhams became 10. Nothing about the contract changed.
        $this->rate('AED', '10', on: $this->today);
        $this->observe();

        $bridge = $this->bridge(DateRange::of($opened, $this->today));

        self::assertSame('125.000', $bridge['opening'], '1250 AED at the closing rate of 10');
        self::assertSame('125.000', $bridge['closing']);
        self::assertSame('0.000', $bridge['expansion'], 'A rate movement is not a renegotiation.');
        self::assertSame('0.000', $bridge['contraction']);
        self::assertStringContainsString("closing date's exchange rate", (string) $bridge['basis']);
    }

    #[Test]
    public function a_subscription_whose_currency_has_no_rate_is_counted_apart_rather_than_as_nothing(): void
    {
        // JPY is deliberately absent from the seeded rates.
        $this->subscription('1000.000', currency: 'JPY');
        $this->subscription('100.000');

        $this->observe();
        $this->ageObservations(3);
        $opened = CarbonImmutable::parse($this->today)->subDays(3)->toDateString();
        $this->observe();

        $bridge = $this->bridge(DateRange::of($opened, $this->today));

        self::assertSame('100.000', $bridge['opening'], 'the convertible one only');
        self::assertSame([['currency' => 'JPY', 'subscriptions' => 1]], $bridge['unconvertible']);
    }

    // ── Company isolation ───────────────────────────────────────────────────────────

    #[Test]
    public function a_company_outside_the_scope_is_not_in_the_bridge(): void
    {
        $this->subscription('100.000');
        $this->subscription('1250.000', companyId: $this->emirates, currency: 'AED');

        $this->observe();
        $this->ageObservations(7);
        $opened = CarbonImmutable::parse($this->today)->subDays(7)->toDateString();
        $this->observe();

        $onlyKuwait = SubscriptionMovement::make()->bridge(
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->kuwait]),
                DateRange::of($opened, $this->today),
                'KWD',
            ),
            DateRange::of($opened, $this->today),
        );

        self::assertSame('100.000', $onlyKuwait['opening']);
        self::assertSame(1, $onlyKuwait['counts']['opening']);
    }

    // ── Cohorts ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_cohort_month_before_observation_began_is_unobserved_and_not_nought(): void
    {
        $this->subscription('100.000', start: CarbonImmutable::parse($this->today)->subMonths(3)->toDateString(), firstContract: CarbonImmutable::parse($this->today)->subMonths(3)->toDateString());
        $this->observe();

        $cohorts = SubscriptionCohorts::retention([$this->kuwait, $this->emirates], 6);

        self::assertNotEmpty($cohorts['cohorts']);

        $periods = $cohorts['cohorts'][0]['periods'];
        $unobserved = array_values(array_filter($periods, static fn (array $p): bool => ! $p['observed']));

        self::assertNotEmpty($unobserved, 'Months before the first observation must be marked unobserved.');

        foreach ($unobserved as $period) {
            self::assertNull($period['still_billing'], 'An unobserved month has no count, not a count of nought.');
            self::assertNull($period['retention_percent']);
        }
    }

    #[Test]
    public function an_observed_month_in_which_nobody_is_billing_is_nought_and_not_unobserved(): void
    {
        // The two readings a cohort table must not confuse. The test above holds the first — a
        // month nobody watched. This holds the second: a month that WAS watched, in which the
        // whole cohort had stopped billing. One is "we do not know" and the other is "none", and
        // the grid query behind this reports an absent cell as the second, so the difference has
        // to be decided before the query rather than inferred from its silence.
        $order = $this->subscription(
            '100.000',
            start: CarbonImmutable::parse($this->today)->subMonths(3)->toDateString(),
            firstContract: CarbonImmutable::parse($this->today)->subMonths(3)->toDateString(),
        );

        $this->observe();

        // Back-date the observation so a month end sits between it and today. Without this the
        // only month ends the cohort has are all before observation began or still in the future,
        // and the test would pass vacuously on an empty list.
        $this->ageObservations(45);

        // Observed, and churned at the moment of observation: in scope, counted, not billing.
        DB::table('subscription_observations')
            ->where('sales_order_id', $order->id)
            ->update(['subscription_state' => SubscriptionState::CHURNED, 'recurring_monthly' => null]);

        $cohorts = SubscriptionCohorts::retention([$this->kuwait, $this->emirates], 6);
        $periods = $cohorts['cohorts'][0]['periods'];
        $observed = array_values(array_filter($periods, static fn (array $p): bool => $p['observed']));

        self::assertNotEmpty($observed);

        foreach ($observed as $period) {
            self::assertSame(0, $period['still_billing'], 'An observed month with nobody billing is nought.');
            self::assertSame('0.0', $period['retention_percent']);
        }
    }

    #[Test]
    public function a_removed_order_is_in_neither_the_cohort_nor_its_grid(): void
    {
        /*
         * The denominator and the numerator have to read the same rows.
         *
         * The cohort-size query excludes an order Odoo no longer has; the grid behind the cells
         * joined `sales_orders` without that predicate, so a deleted contract stayed in the
         * numerator and left the denominator — two still billing out of a cohort of one, and a
         * cell reading 200.0%. A retention figure above a hundred per cent discredits every
         * other cell on the grid, including the correct ones.
         */
        $month = CarbonImmutable::parse($this->today)->subMonths(2);
        $this->subscription('100.000', start: $month->format('Y-m').'-05', firstContract: $month->format('Y-m').'-05');
        $deleted = $this->subscription('200.000', start: $month->format('Y-m').'-06', firstContract: $month->format('Y-m').'-06');

        $this->observe();
        $this->ageObservations(45);

        DB::table('sales_orders')->where('id', $deleted->id)->update(['removed_at' => now()]);

        $cohorts = SubscriptionCohorts::retention([$this->kuwait, $this->emirates], 6);
        $cohort = collect($cohorts['cohorts'])->keyBy('cohort')[$month->format('Y-m')];

        self::assertSame(1, $cohort['subscriptions'], 'the deleted contract is not a member of the cohort');

        $observed = array_values(array_filter($cohort['periods'], static fn (array $p): bool => $p['observed']));

        self::assertNotEmpty($observed);

        foreach ($observed as $period) {
            self::assertLessThanOrEqual(
                $cohort['subscriptions'],
                (int) $period['still_billing'],
                'no more of a cohort may be billing than the cohort holds',
            );
            self::assertSame('100.0', $period['retention_percent']);
            self::assertFalse($period['inconsistent']);
        }
    }

    #[Test]
    public function a_subscription_quotation_is_in_no_cohort(): void
    {
        /*
         * The confirmed-order bar every other sales figure applies, which neither cohort query
         * applied. A quotation commits nobody to anything — `FactSource` says so in those words
         * and filters `SalesOrder::ELIGIBLE_STATES` for every snapshot metric — so a draft or
         * cancelled subscription order is not a member of a cohort. It only ever reached the
         * DENOMINATOR, because the grid filters the observation's own stage, so its effect was
         * to understate the retention of a cohort it was never in.
         */
        $month = CarbonImmutable::parse($this->today)->subMonths(2);
        $first = $month->format('Y-m').'-05';

        $this->subscription('100.000', start: $first, firstContract: $first);
        $this->subscription('100.000', start: $first, firstContract: $first, orderState: 'draft', state: SubscriptionState::DRAFT);
        $this->subscription('100.000', start: $first, firstContract: $first, orderState: 'cancel');

        $this->observe();

        $cohorts = SubscriptionCohorts::retention([$this->kuwait, $this->emirates], 6);
        $cohort = collect($cohorts['cohorts'])->keyBy('cohort')[$month->format('Y-m')];

        self::assertSame(1, $cohort['subscriptions'], 'one confirmed order, and two that commit nobody to anything');
        self::assertSame(1, $cohort['customers']);
    }

    #[Test]
    public function a_cancelled_order_is_not_a_completed_lifetime(): void
    {
        // "How long do our subscriptions last" read over cancelled orders answers a different
        // question. A cancelled subscription order carrying a start and an end date was counted
        // as a completed lifetime and averaged into the figure beside the running one.
        $this->subscription(
            '100.000',
            start: '2026-01-01',
            firstContract: '2026-01-01',
            end: '2026-04-11',
            orderState: 'cancel',
        );

        $lifetime = SubscriptionCohorts::lifetime([$this->kuwait, $this->emirates]);

        self::assertSame(0, $lifetime['completed']['subscriptions']);
        self::assertNull($lifetime['completed']['mean_days'], 'nothing measured is not nought days');
        self::assertNull($lifetime['completed']['median_days']);
    }

    #[Test]
    public function a_cohorts_membership_comes_from_odoos_own_first_contract_date(): void
    {
        $month = CarbonImmutable::parse($this->today)->subMonths(2)->format('Y-m');
        $this->subscription('100.000', start: $month.'-05', firstContract: $month.'-05');
        $this->subscription('200.000', start: $month.'-20', firstContract: $month.'-20');

        $this->observe();

        $cohorts = SubscriptionCohorts::retention([$this->kuwait, $this->emirates], 6);
        $byMonth = collect($cohorts['cohorts'])->keyBy('cohort');

        self::assertSame(2, $byMonth[$month]['subscriptions']);
        self::assertStringContainsString('first contract', $cohorts['basis']);
    }

    #[Test]
    public function lifetime_keeps_completed_and_running_contracts_apart(): void
    {
        // One ended after 100 days; one has been running for 50 and is not finished.
        $this->subscription('100.000', start: '2026-01-01', firstContract: '2026-01-01', end: '2026-04-11', state: SubscriptionState::CHURNED);
        $this->subscription('200.000', start: CarbonImmutable::parse($this->today)->subDays(50)->toDateString(), firstContract: CarbonImmutable::parse($this->today)->subDays(50)->toDateString());

        $lifetime = SubscriptionCohorts::lifetime([$this->kuwait, $this->emirates]);

        self::assertSame(1, $lifetime['completed']['subscriptions']);
        self::assertSame('100.0', $lifetime['completed']['mean_days']);
        self::assertSame(1, $lifetime['running']['subscriptions']);
        self::assertSame('50.0', $lifetime['running']['mean_days_so_far']);
        self::assertStringContainsString('reported apart', $lifetime['basis']);
    }

    // ── The endpoints ───────────────────────────────────────────────────────────────

    #[Test]
    public function the_coverage_endpoint_leads_with_what_was_observed(): void
    {
        $this->subscription('100.000');
        $this->observe();

        $response = $this->getJson('/api/v1/analytics/subscriptions/coverage')->assertOk();

        $response->assertJsonPath('data.connections.0.observing', true);
        $response->assertJsonPath('data.connections.0.history_from', $this->today);
        $response->assertJsonPath('data.connections.0.observation.days_observed', 1);
        $response->assertJsonPath('data.today', $this->today);

        self::assertStringContainsString('observed by Premier', $response->json('meta.note'));
        self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $response->json('meta.note_ar'));
    }

    #[Test]
    public function the_movement_endpoint_publishes_the_identity_it_guarantees(): void
    {
        $this->subscription('100.000');
        $this->observe();
        $this->ageObservations(2);
        $this->observe();

        $from = CarbonImmutable::parse($this->today)->subDays(2)->toDateString();

        $response = $this->getJson('/api/v1/analytics/subscriptions/movement?'.http_build_query([
            'range' => 'custom',
            'start' => $from,
            'end' => $this->today,
        ]))->assertOk();

        $response->assertJsonPath('data.available', true);
        $response->assertJsonPath('data.reconciles', true);
        self::assertSame('closing = opening + new + expansion − contraction − churned', $response->json('meta.identity'));
        self::assertSame(SubscriptionState::BILLING, $response->json('meta.states.billing'));
    }

    #[Test]
    public function a_reader_without_the_customers_permission_cannot_open_the_cohorts(): void
    {
        // The analytics group itself needs `dashboard.view` and the module needs §27's
        // `sales.view_subscriptions`, so a reader of these figures holds those and `sales.view`
        // and not the customers permission.
        $limited = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_SUBSCRIPTIONS,
        ], [$this->kuwait]);

        $this->actingAs($limited)
            ->getJson('/api/v1/analytics/subscriptions/cohorts')
            ->assertForbidden();

        // The bridge itself needs the module grant and sales.view, both of which this reader has.
        $this->actingAs($limited)
            ->getJson('/api/v1/analytics/subscriptions/movement')
            ->assertOk();
    }

    // ── Fixture ─────────────────────────────────────────────────────────────────────

    /** @return array{observed: bool, observed_on: ?string, subscriptions: int, written: int, reason: ?string} */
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

    /**
     * The `recurring_revenue` snapshot metric over this file's scope, as a response string.
     *
     * The other engine entirely: it reads `sales_orders` through `FactSource`, not the
     * observations, and it is the figure the Reports Centre prints. Both answer "recurring
     * revenue now", so both have to answer it the same way.
     */
    private function recurringRevenueNow(): string
    {
        $range = DateRange::of($this->today, $this->today);
        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->kuwait, $this->emirates]),
            $range,
            'KWD',
        );

        $result = app(QueryEngine::class)->run(
            AnalyticsQuery::fromArray(
                ['metrics' => ['recurring_revenue'], 'dimensions' => [], 'limit' => 50],
                $this->user,
                $range,
            ),
            $context,
        );

        return $result->totals['recurring_revenue']->money()->toResponseString();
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

    /**
     * What Odoo's renewal flow leaves behind: a successor order, and a predecessor marked renewed.
     *
     * The successor carries the same commercial partner — a renewal is the same customer — and
     * names the predecessor through `subscription_parent_odoo_id`, the mirror of Odoo's own
     * `subscription_id` ("Parent Contract"). The predecessor keeps its amount and moves to
     * `5_renewed`, which is not a billing stage, exactly as Odoo leaves it.
     */
    private function renewInto(SalesOrder $predecessor, string $monthly): SalesOrder
    {
        $successor = $this->subscriptionFor((int) $predecessor->commercial_partner_odoo_id, $monthly);

        DB::table('sales_orders')->where('id', $successor->id)
            ->update(['subscription_parent_odoo_id' => $predecessor->odoo_id]);

        DB::table('sales_orders')->where('id', $predecessor->id)
            ->update(['subscription_state' => SubscriptionState::RENEWED]);

        return $successor->refresh();
    }

    /**
     * A live subscription against a NAMED customer, so several contracts can share one.
     *
     * `subscription()` gives every contract its own partner id, which is right for the cases
     * about contracts and useless for the cases about customers.
     */
    private function subscriptionFor(int $partnerOdooId, string $monthly): SalesOrder
    {
        static $odooId = 83000;
        $odooId++;

        return SalesOrder::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => $odooId,
            'company_id' => $this->kuwait,
            'name' => 'SUB'.$odooId,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId,
            'partner_name' => 'Customer '.$partnerOdooId,
            'date_order' => $this->today.' 09:00:00',
            'state' => 'sale',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '0',
            'amount_tax' => '0',
            'amount_total' => '0',
            'is_subscription' => true,
            'subscription_state' => SubscriptionState::RUNNING,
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
                'source' => 'test',
            ],
        );
    }
}
