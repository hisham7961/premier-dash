<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Business\Subscriptions\BillingPeriod;
use App\Domain\Business\Subscriptions\SubscriptionAvailability;
use App\Domain\Business\Subscriptions\SubscriptionSources;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\OdooConnection;
use App\Models\SalesOrder;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What the platform may say about recurring revenue, and what it must refuse to say — V3 §17.
 *
 * Five figures read the mirrored subscriptions, and every one of them is shaped by something the
 * mirror does not hold. The temptations each test guards against, in order:
 *
 * - **Summing the order total.** A subscription order can carry a one-off line beside its
 *   recurring ones and nothing in this mirror distinguishes them, so MRR is Odoo's own
 *   `recurring_monthly` or it is nothing.
 * - **Treating an unrecorded amount as nought.** `recurring_monthly` arrives with the
 *   subscription module; a database can hold the contracts and no amount against them. Summing
 *   the ones it does hold and publishing that as the total is a figure of the wrong size with
 *   nothing on it to say so.
 * - **Counting a contract that is not billing.** Paused, churned, renewed into a successor, still
 *   a quotation: each is excluded from the money and only some from the count, because those are
 *   different questions.
 * - **Answering a past period.** The mirror holds each subscription's current state and no
 *   history of it, so "what was MRR in March" has no honest answer and the comparison is refused
 *   rather than served this month's number twice.
 * - **Counting one customer twice.** Two subscriptions held by one commercial partner are one
 *   subscribed customer, and ARPA divides by that.
 *
 * The fixture is the same two companies every analytics test uses — Kuwaiti, reporting in KWD, and
 * Emirati, whose own books are in AED — so that the company and the currency are both exercised.
 */
final class RecurringRevenueQueryTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $kuwait;

    private int $emirates;

    private User $user;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->kuwait = $first->id;
        $this->emirates = $second->id;

        // 12.5 dirhams to the dinar, in the direction this mirror stores: units of the named
        // currency per one unit of its base.
        $this->rate('AED', '12.5');

        $this->user = $this->userWithEverything([$this->kuwait, $this->emirates]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    // ── The amount is Odoo's own ────────────────────────────────────────────────────

    #[Test]
    public function recurring_revenue_is_the_monthly_amount_odoo_records_and_not_the_order_total(): void
    {
        // 120.000 a month on a contract whose order total is a year of it plus a 500 setup fee.
        // Nothing in the mirror says which of those lines recurs, so only the monthly amount may
        // be read, and the 1,940 total must not reach the figure by any route.
        $this->subscription(monthly: '120.000', total: '1940.000');

        $totals = $this->ask(['recurring_revenue', 'annual_recurring_revenue'])->totals;

        self::assertSame('120.000', $totals['recurring_revenue']->money()->toResponseString());
        self::assertSame('1440.000', $totals['annual_recurring_revenue']->money()->toResponseString());
    }

    #[Test]
    public function an_order_that_is_not_a_subscription_contributes_nothing(): void
    {
        $this->subscription(monthly: '120.000');
        $this->order(isSubscription: false, monthly: '9999.000');
        $this->order(isSubscription: null, monthly: '8888.000');

        $totals = $this->ask(['recurring_revenue', 'active_subscriptions'])->totals;

        self::assertSame('120.000', $totals['recurring_revenue']->money()->toResponseString());
        self::assertSame(1, $totals['active_subscriptions']->value);
    }

    #[Test]
    public function a_row_the_mirror_never_confirmed_as_a_subscription_is_not_counted_as_one(): void
    {
        $this->subscription(monthly: '120.000');

        // A row carrying a stage and an amount whose `is_subscription` is null: not a shape this
        // mapper writes today, and precisely the shape §17 forbids guessing at. Null means the
        // field was never read, and a figure built on "not false" would count it. In PostgreSQL
        // `= true` excludes it and `!= false` does not, which is the whole of the difference.
        $this->order(
            isSubscription: null,
            monthly: '9999.000',
            state: SubscriptionState::RUNNING,
        );

        $totals = $this->ask(['recurring_revenue', 'active_subscriptions'])->totals;

        self::assertSame('120.000', $totals['recurring_revenue']->money()->toResponseString());
        self::assertSame(1, $totals['active_subscriptions']->value);

        // And it is not reported as a subscription whose amount is missing either: it is not in
        // scope at all, so the figure stays measured rather than turning into an estimate.
        self::assertFalse($totals['recurring_revenue']->isEstimated());
    }

    #[Test]
    public function a_subscription_in_a_second_currency_is_converted_at_the_day_it_next_bills(): void
    {
        $this->subscription(monthly: '120.000');
        // 1,000 AED a month on the Emirati company, next billing on the 1st of June.
        $this->subscription(
            monthly: '1000.000',
            companyId: $this->emirates,
            currency: 'AED',
            nextInvoice: '2026-06-01',
        );

        // 1,000 ÷ 12.5 = 80.000, on top of the 120.
        self::assertSame(
            '200.000',
            $this->ask(['recurring_revenue'])->totals['recurring_revenue']->money()->toResponseString(),
        );
    }

    // ── An unrecorded amount is not a nought ────────────────────────────────────────

    #[Test]
    public function subscriptions_odoo_records_no_monthly_amount_for_are_unavailable_and_not_zero(): void
    {
        $this->subscription(monthly: null);
        $this->subscription(monthly: null);

        $totals = $this->ask(['recurring_revenue', 'annual_recurring_revenue', 'active_subscriptions'])->totals;

        foreach (['recurring_revenue', 'annual_recurring_revenue'] as $id) {
            self::assertFalse($totals[$id]->isAvailable(), $id.' reported a figure it never measured.');
            self::assertSame('recurring_amount_not_recorded', $totals[$id]->reason);
            self::assertStringContainsString('2 running subscriptions', (string) $totals[$id]->detail);
            self::assertSame(2, $totals[$id]->meta['unmeasured_subscriptions'] ?? null);
        }

        // The subscriptions themselves were counted. Only their worth is missing.
        self::assertTrue($totals['active_subscriptions']->isAvailable());
        self::assertSame(2, $totals['active_subscriptions']->value);
    }

    #[Test]
    public function a_partly_recorded_total_is_estimated_and_names_its_coverage(): void
    {
        $this->subscription(monthly: '120.000');
        $this->subscription(monthly: '80.000');
        $this->subscription(monthly: null);

        $figure = $this->ask(['recurring_revenue'])->totals['recurring_revenue'];

        self::assertTrue($figure->isEstimated(), 'Two thirds of a total is not the total.');
        self::assertSame('200.000', $figure->money()->toResponseString());
        self::assertSame(2, $figure->meta['measured_subscriptions']);
        self::assertSame(1, $figure->meta['unmeasured_subscriptions']);
        self::assertSame(67, $figure->meta['recurring_coverage_percent']);
        self::assertStringContainsString('excluded rather than counted as nothing', (string) $figure->basis);
        self::assertStringContainsString('مستبعَدة ولم تُحتسب صفراً', (string) $figure->basisAr);
    }

    /**
     * An Odoo that records subscriptions, with none running: a measured nought.
     *
     * The probe's answer is what makes this a nought rather than a refusal, so the test states
     * it. Without `discovered` on the connection the figure is withheld instead — see the test
     * below, which is the same fixture with the one difference.
     */
    #[Test]
    public function a_scope_with_no_subscriptions_at_all_is_a_genuine_nought(): void
    {
        $this->subscriptionsAreRecorded();
        $this->order(isSubscription: false, monthly: null);

        $figure = $this->ask(['recurring_revenue'])->totals['recurring_revenue'];

        self::assertTrue($figure->isAvailable(), 'No subscriptions is nothing recurring, which is a measured zero.');
        self::assertSame('0.000', $figure->money()->toResponseString());
    }

    /**
     * An Odoo with no subscription model at all: withheld, not nought.
     *
     * These two tests differ in one row of one column, and that is the whole point. The fact
     * table is empty in both cases, because a trading company has no subscriptions to mirror and
     * neither has a subscription company between contracts — so no amount of looking at the
     * subscription rows can tell them apart, and the engine used to publish `0.000` for both.
     *
     * A nought here is the kind V3 §58 forbids: it is not a measurement, it is the absence of a
     * measurement wearing one, and it would tell a pharmacy that its recurring revenue is zero as
     * though somebody had counted. `Unavailable.php` has promised in prose since M6 that the
     * recurring figures would say so rather than read zero; this is the test that makes the
     * promise true.
     */
    #[Test]
    public function an_odoo_with_no_subscription_model_withholds_the_figure_rather_than_reading_nought(): void
    {
        // Connection left as the probe found it: no subscription source. No call to
        // subscriptionsAreRecorded(), which is the only difference from the test above.
        $this->order(isSubscription: false, monthly: null);

        $figure = $this->ask(['recurring_revenue'])->totals['recurring_revenue'];

        self::assertFalse($figure->isAvailable(), 'A nought was published for an Odoo with nothing to count.');
        self::assertSame(Unavailable::NO_SUBSCRIPTION_SOURCE, $figure->reason);
    }

    /** The same refusal reaches an Arabic reader with its reason, not stripped to the bare sentence. */
    #[Test]
    public function the_refusal_carries_its_reason_in_both_languages(): void
    {
        $this->order(isSubscription: false, monthly: null);

        $payload = $this->ask(['recurring_revenue'])->totals['recurring_revenue']->jsonSerialize();

        self::assertArrayHasKey('detail_ar', $payload);
        self::assertNotSame('', (string) $payload['detail_ar']);
        self::assertStringContainsString('أودو', (string) $payload['detail_ar']);
        self::assertStringContainsString(
            'اشتراكات',
            (string) $payload['detail_ar'],
            'the Arabic reader was told the figure is unavailable and not why',
        );
        self::assertNotSame(
            $payload['detail'],
            $payload['detail_ar'],
            'the Arabic detail is the English one, so no Arabic sentence was written for this reason',
        );
    }

    /** Record that this account's Odoo does keep subscriptions, as the probe would. */
    private function subscriptionsAreRecorded(): void
    {
        OdooConnection::query()->whereKey($this->connectionId)->update([
            'subscription_state' => SubscriptionAvailability::DISCOVERED,
            'subscription_shape' => SubscriptionAvailability::ORDER_FLAG,
            'subscription_probed_at' => now(),
        ]);

        SubscriptionSources::forget();
    }

    // ── Only a running subscription bills ───────────────────────────────────────────

    #[Test]
    public function each_stage_counts_where_it_belongs_and_nowhere_else(): void
    {
        $this->subscription(monthly: '100.000', state: SubscriptionState::RUNNING);
        $this->subscription(monthly: '200.000', state: SubscriptionState::PAUSED);
        $this->subscription(monthly: '400.000', state: SubscriptionState::DRAFT);
        $this->subscription(monthly: '800.000', state: SubscriptionState::RENEWAL_QUOTATION);
        $this->subscription(monthly: '1600.000', state: SubscriptionState::RENEWED);
        $this->subscription(monthly: '3200.000', state: SubscriptionState::CHURNED);
        $this->subscription(monthly: '6400.000', state: SubscriptionState::UPSELL);

        $totals = $this->ask(['recurring_revenue', 'active_subscriptions'])->totals;

        // Only the running one bills. The amounts double so that any other combination of states
        // produces a different number and this assertion names which went wrong.
        self::assertSame('100.000', $totals['recurring_revenue']->money()->toResponseString());

        // Running and paused are both live contracts.
        self::assertSame(2, $totals['active_subscriptions']->value);
    }

    #[Test]
    public function the_paused_contract_is_not_treated_as_an_unrecorded_amount(): void
    {
        // Every running subscription has an amount; a paused one has none. The state resolver
        // counts only what the figure itself sums, or an ordinary month of paused contracts would
        // report the whole total as an estimate.
        $this->subscription(monthly: '100.000', state: SubscriptionState::RUNNING);
        $this->subscription(monthly: null, state: SubscriptionState::PAUSED);

        $figure = $this->ask(['recurring_revenue'])->totals['recurring_revenue'];

        self::assertTrue($figure->isAvailable());
        self::assertFalse($figure->isEstimated());
        self::assertSame('100.000', $figure->money()->toResponseString());
    }

    // ── A customer, not a contract ──────────────────────────────────────────────────

    #[Test]
    public function two_subscriptions_held_by_one_customer_are_one_subscribed_customer(): void
    {
        $this->subscription(monthly: '100.000', partnerOdooId: 5001, commercialOdooId: 5000);
        $this->subscription(monthly: '140.000', partnerOdooId: 5002, commercialOdooId: 5000);
        $this->subscription(monthly: '60.000', partnerOdooId: 6000, commercialOdooId: 6000);

        $totals = $this->ask([
            'recurring_revenue',
            'active_subscriptions',
            'subscribed_customers',
            'revenue_per_subscribed_customer',
        ])->totals;

        self::assertSame(3, $totals['active_subscriptions']->value);
        self::assertSame(2, $totals['subscribed_customers']->value);
        self::assertSame('300.000', $totals['recurring_revenue']->money()->toResponseString());
        self::assertSame('150.000', $totals['revenue_per_subscribed_customer']->money()->toResponseString());
    }

    /**
     * ARPA's numerator and its denominator describe different populations, on purpose.
     *
     * `recurring_revenue` filters to `SubscriptionState::BILLING` and `subscribed_customers` to
     * `LIVE`, which is wider by one state: a paused contract is still a subscription and bills
     * nothing. So a customer whose ONLY contract is paused is in the denominator and contributes
     * nothing to the numerator, and ARPA is depressed by their share — in this fixture by half.
     *
     * That is a convention and not a defect. `revenue_per_subscribed_customer`'s own description
     * names the denominator exactly ('divided by the customers holding a live subscription'),
     * `active_subscriptions` and `subscribed_customers` each say in terms that the live set
     * includes paused contracts and the revenue figures do not, and `SubscriptionState` records
     * the judgement. Which ARPA the owner means — this one, or revenue over BILLING customers —
     * is the owner's question to answer, because switching the denominator moves a figure they
     * may already be reading against their own records; it is not a remediation's to change.
     *
     * What this pins is the arithmetic as shipped, so the gap is a measured fact rather than a
     * reading of the SQL. **The owner took the presentation half of it on 2026-12-19**, on the
     * board's recommendation: `billing_customers` is now published beside `subscribed_customers`,
     * so the paused-only share is the difference between two figures on the screen instead of a
     * sentence in a collapsed description. The ratio is unchanged and was never put to them —
     * `revenue_per_subscribed_customer` still divides the billing revenue by the LIVE customers
     * and still answers 50.000 here, which is why that assertion has not moved. The one added
     * below is the companion: 1, against a subscribed count of 2, which is the gap itself.
     */
    #[Test]
    public function a_customer_whose_only_contract_is_paused_is_in_the_denominator(): void
    {
        $this->subscription(monthly: '100.000', partnerOdooId: 7001, commercialOdooId: 7001);
        $this->subscription(
            monthly: '100.000',
            state: SubscriptionState::PAUSED,
            partnerOdooId: 7002,
            commercialOdooId: 7002,
        );

        $totals = $this->ask([
            'recurring_revenue',
            'active_subscriptions',
            'subscribed_customers',
            'billing_customers',
            'revenue_per_subscribed_customer',
        ])->totals;

        self::assertSame(
            '100.000',
            $totals['recurring_revenue']->money()->toResponseString(),
            'a paused contract bills nothing, so its amount is not recurring revenue',
        );
        self::assertSame(2, $totals['active_subscriptions']->value, 'but it is still a live subscription');
        self::assertSame(2, $totals['subscribed_customers']->value, 'and its customer is still subscribed');
        self::assertSame(
            '50.000',
            $totals['revenue_per_subscribed_customer']->money()->toResponseString(),
            'so ARPA is 100 over 2 and not 100 over 1: the two tiles beside it do divide into it, '
            .'and the convention is the denominator being the wider population',
        );

        // The companion the owner asked for, which is what makes the convention readable: one of
        // the two subscribed customers is actually billing, and the other is the whole of the gap
        // between ARPA and revenue over billing customers.
        self::assertSame(
            1,
            $totals['billing_customers']->value,
            'the paused-only customer is a subscribed customer and not a billing one, and the '
            .'difference between the two counts is exactly that customer',
        );
    }

    /**
     * The same partner id in two Odoo accounts is two customers, and ARPA divides by two.
     *
     * Odoo numbers every database's partners from 1, so two connected accounts hold the same
     * partner id as a matter of course — on the owner's own benchmark dataset every one of the
     * 5,700 distinct partner identities collides. Keyed on the commercial Odoo id alone,
     * `subscribed_customers` read 1 over two unrelated businesses and
     * `revenue_per_subscribed_customer` came out at exactly twice the truth, published with
     * state ok. ARPA is the figure a subscription business prices on.
     *
     * The case above this one is its pair: a shared commercial PARENT inside one account still
     * counts once. Both have to hold, and they pull in opposite directions.
     */
    #[Test]
    public function two_accounts_partners_with_the_same_id_are_two_subscribed_customers(): void
    {
        $beta = $this->secondAccount();

        $this->subscription(monthly: '55.000', partnerOdooId: 4242);
        $this->subscriptionIn($beta, monthly: '55.000', partnerOdooId: 4242);

        $totals = $this->askAcross([
            'recurring_revenue',
            'active_subscriptions',
            'subscribed_customers',
            'revenue_per_subscribed_customer',
        ], $beta);

        self::assertSame(2, $totals['active_subscriptions']->value);
        self::assertSame('110.000', $totals['recurring_revenue']->money()->toResponseString());
        self::assertSame(
            2,
            $totals['subscribed_customers']->value,
            'Two accounts\' partner 4242 are two businesses. One is the merge.',
        );
        self::assertSame(
            '55.000',
            $totals['revenue_per_subscribed_customer']->money()->toResponseString(),
            'MRR over two customers is 55.000. 110.000 is MRR over one customer that does not exist.',
        );
    }

    /**
     * Two contracts with no partner at all are two subscriptions and not one customer.
     *
     * A defect in its own right, and one that survives on a single connection: the PHP paths keyed
     * a customer with `(int) $partner`, and `(int) null === 0`, so every contract whose partner
     * Odoo never wrote landed in bucket 0 and the whole set counted as one customer.
     *
     * The SQL has its own version of the same trap. `COUNT(DISTINCT coalesce(…))` dropped null
     * partners, which was right; a row tuple `(connection, partner)` does not, because a tuple is
     * non-null when any field is — so pairing the key without a filter would have reintroduced
     * the bucket, one per account. `subscribed_customers` is 0 here while `active_subscriptions`
     * is 2: nought customers IDENTIFIED, which is the honest answer, rather than one customer
     * invented out of two unknowns.
     */
    #[Test]
    public function two_contracts_with_no_partner_are_two_subscriptions_and_not_one_customer(): void
    {
        $this->subscriptionWithoutAPartner(monthly: '40.000');
        $this->subscriptionWithoutAPartner(monthly: '60.000');

        $totals = $this->ask([
            'recurring_revenue',
            'active_subscriptions',
            'subscribed_customers',
        ])->totals;

        self::assertSame(2, $totals['active_subscriptions']->value);
        self::assertSame('100.000', $totals['recurring_revenue']->money()->toResponseString());
        self::assertSame(
            0,
            $totals['subscribed_customers']->value,
            'Two unknown partners are not one customer. Nought identified is the honest answer.',
        );
    }

    // ── A snapshot has no earlier period ────────────────────────────────────────────

    #[Test]
    public function recurring_revenue_cannot_be_compared_against_a_period_the_mirror_has_no_history_for(): void
    {
        $this->subscription(monthly: '120.000');

        try {
            app(ComparisonEngine::class)->run(
                $this->question(['recurring_revenue']),
                $this->context(),
                ComparisonMode::LAST_YEAR,
            );

            self::fail('A snapshot compared against last year answers from the same rows twice.');
        } catch (InvalidAnalyticsQuery $e) {
            self::assertSame('compare', $e->field);
            self::assertSame(422, $e->status);
            self::assertStringContainsString('not a flow', $e->getMessage());
        }
    }

    // ── Cut by plan, cycle and stage ────────────────────────────────────────────────

    #[Test]
    public function revenue_is_cut_by_plan_and_by_billing_cycle(): void
    {
        $monthly = $this->plan(7, 'Standard monthly', 1, 'month');
        $yearly = $this->plan(8, 'Standard yearly', 1, 'year');

        $this->subscription(monthly: '100.000', plan: $monthly);
        $this->subscription(monthly: '50.000', plan: $monthly);
        $this->subscription(monthly: '300.000', plan: $yearly);

        $byPlan = $this->ask(['recurring_revenue'], dimensions: ['subscription_plan'])->rows;
        $labels = [];

        foreach ($byPlan as $row) {
            $labels[$row->labels['subscription_plan']] = $row->metrics['recurring_revenue']->money()->toResponseString();
        }

        self::assertSame(['Standard yearly' => '300.000', 'Standard monthly' => '150.000'], $labels);

        $byCycle = $this->ask(['recurring_revenue'], dimensions: ['billing_cycle'])->rows;
        $cycles = [];

        foreach ($byCycle as $row) {
            $cycles[$row->keys['billing_cycle']] = $row->metrics['recurring_revenue']->money()->toResponseString();
        }

        // Keyed on what `BillingPeriod` computed at sync time, so a database that called the same
        // cycle `yearly` and one that called it `year`/1 land in one bucket.
        self::assertSame(['year' => '300.000', 'month' => '150.000'], $cycles);
    }

    #[Test]
    public function the_billing_cycle_dimension_carries_its_own_words(): void
    {
        $labels = DimensionRegistry::get('billing_cycle')->valueLabels;

        self::assertSame(['en' => 'Monthly', 'ar' => 'شهري'], $labels['month']);
        self::assertSame(['en' => 'Every 3 months', 'ar' => 'كل 3 أشهر'], $labels['3_month']);
        self::assertSame(BillingPeriod::of('year')->label(), $labels['year']['en']);

        $stages = DimensionRegistry::get('subscription_state')->valueLabels;

        self::assertSame(SubscriptionState::label(SubscriptionState::CHURNED), $stages[SubscriptionState::CHURNED]['en']);
        self::assertCount(count(SubscriptionState::ALL), $stages);
    }

    #[Test]
    public function the_stage_a_contract_is_in_can_be_grouped_by_even_though_the_money_excludes_it(): void
    {
        $this->subscription(monthly: '100.000', state: SubscriptionState::RUNNING);
        $this->subscription(monthly: '200.000', state: SubscriptionState::CHURNED);

        $rows = $this->ask(['active_subscriptions'], dimensions: ['subscription_state'])->rows;
        $counts = [];

        foreach ($rows as $row) {
            $counts[$row->keys['subscription_state']] = $row->metrics['active_subscriptions']->value;
        }

        // The churned contract is a row of the cut and counts as none of the live subscriptions.
        self::assertSame(1, $counts[SubscriptionState::RUNNING]);
        self::assertSame(0, $counts[SubscriptionState::CHURNED] ?? 0);
    }

    // ── Scope ───────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_company_outside_the_scope_contributes_nothing(): void
    {
        $this->subscription(monthly: '120.000');
        $this->subscription(monthly: '1000.000', companyId: $this->emirates, currency: 'AED');

        self::assertSame(
            '120.000',
            $this->ask(['recurring_revenue'], companies: [$this->kuwait])
                ->totals['recurring_revenue']->money()->toResponseString(),
        );
    }

    #[Test]
    public function a_reader_without_the_customers_permission_is_refused_the_customer_figures(): void
    {
        $this->subscription(monthly: '120.000');

        $limited = $this->userWith([Permissions::SALES_VIEW], [$this->kuwait]);

        $this->expectException(InvalidAnalyticsQuery::class);

        AnalyticsQuery::fromArray(
            ['metrics' => ['subscribed_customers'], 'limit' => 50],
            $limited,
            $this->range(),
        );
    }

    // ── Fixture ─────────────────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $metrics
     * @param  list<string>  $dimensions
     * @param  list<int>|null  $companies
     */
    private function ask(array $metrics, array $dimensions = [], ?array $companies = null): QueryResult
    {
        return $this->engine->run(
            $this->question($metrics, $dimensions),
            $this->context($companies),
        );
    }

    /**
     * @param  list<string>  $metrics
     * @param  list<string>  $dimensions
     */
    private function question(array $metrics, array $dimensions = []): AnalyticsQuery
    {
        return AnalyticsQuery::fromArray(
            ['metrics' => $metrics, 'dimensions' => $dimensions, 'limit' => 50],
            $this->user,
            $this->range(),
        );
    }

    /**
     * A second Odoo account with one company in it, for the cross-account cases.
     *
     * `seedTwoConnections()` is not used here because this file's fixture is already built on
     * `seedCompanies()` and its two companies, and replacing it would move every other case.
     *
     * @return array{0: OdooConnection, 1: int} the connection and its company's local id
     */
    private function secondAccount(): array
    {
        $beta = OdooConnection::query()->create([
            'name' => 'Second account',
            'base_url' => 'https://second-account.odoo.com',
            'provider' => 'mock',
            'is_active' => true,
            'timeout_seconds' => 30,
            'max_concurrency' => 2,
            'max_retries' => 1,
            'page_size' => 100,
            'circuit_state' => 'closed',
            'consecutive_failures' => 0,
            'health_state' => 'unknown',
        ]);

        // KWD, so no rate is needed to add the two accounts' books together: a missing rate would
        // make the figures unavailable rather than wrong, which would hide the defect.
        $company = Company::query()->create([
            'odoo_connection_id' => $beta->id,
            'odoo_id' => 1,
            'name' => 'Beta First Company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 3,
        ]);

        return [$beta, (int) $company->id];
    }

    /** A live subscription in the second account, against the partner id given. */
    private function subscriptionIn(array $account, string $monthly, int $partnerOdooId): void
    {
        static $odooId = 81000;
        $odooId++;

        [$connection, $companyId] = $account;

        SalesOrder::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => 'SO'.$odooId,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId,
            'partner_name' => 'Beta Stores',
            'date_order' => '2026-06-02 09:00:00',
            'state' => 'sale',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '0',
            'amount_tax' => '0',
            'amount_total' => '0',
            'is_subscription' => true,
            'subscription_state' => SubscriptionState::RUNNING,
            'recurring_monthly' => $monthly,
            'next_invoice_date' => '2026-06-15',
            'synced_at' => now(),
        ]);
    }

    /**
     * A live subscription Odoo recorded no partner against.
     *
     * Written through the query builder: `partner_odoo_id` is nullable in the mirror because
     * Odoo's own field can be empty, and the fixture has to be able to say so.
     */
    private function subscriptionWithoutAPartner(string $monthly): void
    {
        static $odooId = 91000;
        $odooId++;

        SalesOrder::query()->insert([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->kuwait,
            'name' => 'SO'.$odooId,
            'partner_odoo_id' => null,
            'commercial_partner_odoo_id' => null,
            'date_order' => '2026-06-02 09:00:00',
            'state' => 'sale',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '0',
            'amount_tax' => '0',
            'amount_total' => '0',
            'is_subscription' => true,
            'subscription_state' => SubscriptionState::RUNNING,
            'recurring_monthly' => $monthly,
            'next_invoice_date' => '2026-06-15',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * The same question over both accounts, which is the only scope the collision shows up in.
     *
     * @param  list<string>  $metrics
     * @param  array{0: OdooConnection, 1: int}  $account
     * @return array<string, Metric>
     */
    private function askAcross(array $metrics, array $account): array
    {
        $companies = [$this->kuwait, $this->emirates, $account[1]];
        $user = $this->userWithEverything($companies);
        $this->actingAs($user);

        return $this->engine->run(
            AnalyticsQuery::fromArray(
                ['metrics' => $metrics, 'dimensions' => [], 'limit' => 50],
                $user,
                $this->range(),
            ),
            MetricContext::from(
                app(CompanyContext::class)->resolve($user, $companies),
                $this->range(),
                'KWD',
            ),
        )->totals;
    }

    /** @param list<int>|null $companies */
    private function context(?array $companies = null): MetricContext
    {
        $companies ??= [$this->kuwait, $this->emirates];

        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, $companies),
            $this->range(),
            'KWD',
        );
    }

    private function range(): DateRange
    {
        return DateRange::of('2026-06-01', '2026-06-30');
    }

    private function rate(string $currency, string $rate): void
    {
        $this->rateRow($currency, 'KWD', $rate);
        $this->rateRow('KWD', $currency, (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp));
    }

    private function rateRow(string $currency, string $base, string $rate): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'currency_code' => $currency,
            'base_currency_code' => $base,
            'rate_date' => '2026-06-01',
            'rate' => $rate,
            'inverse_rate' => (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp),
            'source' => 'test',
        ]);
    }

    private function plan(int $odooId, string $name, int $value, string $unit): SubscriptionPlan
    {
        return SubscriptionPlan::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'name' => $name,
            'billing_period_value' => $value,
            'billing_period_unit' => $unit,
            'billing_cycle_key' => BillingPeriod::of($unit, $value)->key(),
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function subscription(
        ?string $monthly,
        ?string $state = SubscriptionState::RUNNING,
        ?int $companyId = null,
        string $currency = 'KWD',
        string $nextInvoice = '2026-06-15',
        ?SubscriptionPlan $plan = null,
        int $partnerOdooId = 2000,
        ?int $commercialOdooId = null,
        string $total = '0',
    ): SalesOrder {
        return $this->order(
            isSubscription: true,
            monthly: $monthly,
            state: $state,
            companyId: $companyId,
            currency: $currency,
            nextInvoice: $nextInvoice,
            plan: $plan,
            partnerOdooId: $partnerOdooId,
            commercialOdooId: $commercialOdooId,
            total: $total,
        );
    }

    private function order(
        ?bool $isSubscription,
        ?string $monthly,
        ?string $state = null,
        ?int $companyId = null,
        string $currency = 'KWD',
        string $nextInvoice = '2026-06-15',
        ?SubscriptionPlan $plan = null,
        int $partnerOdooId = 2000,
        ?int $commercialOdooId = null,
        string $total = '0',
    ): SalesOrder {
        static $odooId = 71000;
        $odooId++;

        $companyId ??= $this->kuwait;

        return SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => 'SO'.$odooId,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $commercialOdooId ?? $partnerOdooId,
            'partner_name' => 'Al Rayan Trading',
            'date_order' => '2026-06-02 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'to invoice',
            'delivery_status' => 'full',
            'currency_code' => $currency,
            'company_currency_code' => $currency,
            'amount_untaxed' => $total,
            'amount_tax' => '0',
            'amount_total' => $total,
            'is_subscription' => $isSubscription,
            'subscription_state' => $state,
            'subscription_plan_id' => $plan?->id,
            'subscription_plan_odoo_id' => $plan?->odoo_id,
            'subscription_plan_name' => $plan?->name,
            'recurring_monthly' => $monthly,
            'next_invoice_date' => $state === null ? null : $nextInvoice,
            'synced_at' => now(),
        ]);
    }
}
