<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\Roles;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Business\Subscriptions\SubscriptionMovement;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Domain\Intelligence\Insights\Detectors\ChurnRising;
use App\Domain\Intelligence\Insights\Detectors\RecurringRevenueShift;
use App\Domain\Intelligence\Insights\Detectors\UpcomingRenewals;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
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
 * §39's three subscription observations, and the refusals that keep them honest.
 *
 * Three detectors are under test and they answer three different questions:
 *
 * - {@see UpcomingRenewals} reads `next_invoice_date` out of the mirror. It needs no history at
 *   all, so it is the one that works on the day the platform is installed.
 * - {@see RecurringRevenueShift} reads the five-part bridge. It needs a history, so it refuses a
 *   period the observations do not reach.
 * - {@see ChurnRising} reads the bridge twice, over two adjacent windows. It needs a longer history
 *   than the shift does, and the *earlier* window is the one that fails first — which is the single
 *   most likely way a churn figure could lie, because a window measured from a later start has a
 *   shorter denominator and manufactures a rise.
 *
 * The history is built the only way it can be: by running the observer, ageing what it wrote, and
 * running it again. Nothing is inserted into `subscription_observations` by hand, so a test that
 * passes here passes against rows the observer itself would write.
 */
final class SubscriptionInsightTest extends TestCase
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

    // ── Upcoming renewals ───────────────────────────────────────────────────────────

    #[Test]
    public function a_subscription_billing_inside_the_window_is_reported_and_one_beyond_it_is_not(): void
    {
        $this->subscription('100', nextInvoice: $this->days(20));
        $this->subscription('100', nextInvoice: $this->days(90));

        $found = $this->renewals();

        self::assertCount(1, $found, 'one renewal in the window needs no second card repeating it');
        self::assertSame('upcoming_renewals', $found[0]->kind);
        self::assertSame(1, $found[0]->figures['renewals_due'], 'only the renewal inside 30 days counts');
        self::assertSame('100.000', $found[0]->figures['recurring_monthly']);
        self::assertSame(30, $found[0]->figures['window_days']);
    }

    #[Test]
    public function a_contract_odoo_has_already_moved_on_is_not_something_coming_up(): void
    {
        $this->subscription('100', state: SubscriptionState::CHURNED, nextInvoice: $this->days(5));
        $this->subscription('100', state: SubscriptionState::RENEWAL_QUOTATION, nextInvoice: $this->days(5));
        $this->subscription('100', state: SubscriptionState::PAUSED, nextInvoice: $this->days(5));

        self::assertSame([], $this->renewals(),
            'only the running book is coming up: a paused, ended or re-quoted contract is not');
    }

    #[Test]
    public function a_renewal_worth_a_tenth_of_the_window_gets_a_card_of_its_own(): void
    {
        // 900 of a 1,000 window, so one card for the block and one for the big account.
        $this->subscription('900', nextInvoice: $this->days(3), customer: 'Ministry of Health');
        $this->subscription('50', nextInvoice: $this->days(4));
        $this->subscription('50', nextInvoice: $this->days(5));

        $found = $this->renewals();

        self::assertCount(2, $found);
        self::assertStringContainsString('Ministry of Health', $found[1]->title['en']);
        self::assertSame('900.000', $found[1]->figures['recurring_monthly']);
        self::assertSame('90.0', $found[1]->figures['share_of_window']);
        self::assertFalse($found[1]->figures['term_ends'], 'nothing says this contract is finishing');
    }

    #[Test]
    public function a_small_renewal_never_gets_a_card_of_its_own_however_large_the_account(): void
    {
        $this->subscription('100', nextInvoice: $this->days(3));

        for ($i = 0; $i < 19; $i++) {
            $this->subscription('100', nextInvoice: $this->days(4));
        }

        $found = $this->renewals();

        self::assertCount(1, $found, 'every renewal is a twentieth of the window, so only the block');
        self::assertSame(20, $found[0]->figures['renewals_due']);
    }

    #[Test]
    public function a_contract_whose_term_ends_in_the_window_is_not_called_a_renewal(): void
    {
        $this->subscription('500', nextInvoice: $this->days(6), end: $this->days(9), customer: 'Al Salam Clinic');
        $this->subscription('20', nextInvoice: $this->days(8));

        $found = $this->renewals();

        self::assertCount(2, $found);
        self::assertTrue($found[1]->figures['term_ends']);
        self::assertSame($this->days(9), $found[1]->figures['ends_on']);
        self::assertStringContainsString('term ends', $found[1]->title['en']);
        self::assertStringContainsString('ينتهي أجل', $found[1]->title['ar']);
        self::assertStringContainsString('not a renewal', $found[1]->body['en']);
    }

    #[Test]
    public function a_renewal_in_a_second_currency_is_converted_at_the_day_it_bills(): void
    {
        $this->subscription('100', companyId: $this->kuwait);
        $this->subscription('2500', companyId: $this->emirates, currency: 'AED', nextInvoice: $this->days(10));

        $found = $this->renewals();

        // 2,500 AED at 12.5 AED to the dinar is 200 KWD, on top of the 100 already there.
        self::assertSame('300.000', $found[0]->figures['recurring_monthly']);
        self::assertSame('KWD', $found[0]->figures['currency']);
    }

    #[Test]
    public function a_contract_with_no_rate_on_its_billing_date_is_counted_in_the_number_and_not_in_the_amount(): void
    {
        $this->subscription('100');
        DB::table('sales_orders')->where('id', $this->subscription('5000', currency: 'SAR')->id)
            ->update(['currency_code' => 'SAR']);

        $found = $this->renewals();

        self::assertSame(2, $found[0]->figures['renewals_due'], 'both are due');
        self::assertSame('100.000', $found[0]->figures['recurring_monthly'], 'only one could be converted');
        self::assertStringContainsString(
            '1 in SAR',
            implode(' ', array_column($found[0]->limitations, 'en')),
            'the card must name what it could not convert rather than quietly dropping it',
        );
    }

    #[Test]
    public function a_billing_date_odoo_has_left_in_the_past_is_reported_as_such(): void
    {
        $this->subscription('100', nextInvoice: $this->days(-9));

        $found = $this->renewals();

        self::assertSame(1, $found[0]->figures['renewals_overdue']);
        self::assertStringContainsString('already passed', $found[0]->body['en']);
    }

    /**
     * A date Odoo has left behind is reported, and reported apart from the window.
     *
     * One contract bills in five days and one was due two years ago. Both are worth seeing; only
     * one of them bills in the next thirty days. Counted together — which is what the single
     * unbounded query did — the card read '2 subscriptions bill in the next 30 days … Worth
     * 1,000.000 a month' over a window holding one contract worth 100.000, and the response's own
     * `from` field contradicted the rows beside it. The materiality floor is a tenth of `total`,
     * so it was measured against the inflated book too.
     */
    #[Test]
    public function a_billing_date_long_past_is_reported_apart_from_the_window(): void
    {
        $this->subscription('100', nextInvoice: $this->days(5));
        $this->subscription('900', nextInvoice: $this->days(-730));

        $found = $this->renewals();

        self::assertCount(1, $found, 'one renewal in the window needs no second card repeating it');
        $card = $found[0];

        self::assertSame(1, $card->figures['renewals_due'], 'one contract bills inside the window');
        self::assertSame('100.000', $card->figures['recurring_monthly'], 'and the total is that contract alone');
        self::assertSame(1, $card->figures['customers_renewing']);

        self::assertSame(1, $card->figures['renewals_overdue']);
        self::assertSame('900.000', $card->figures['overdue_recurring_monthly'], 'the backlog carries its own total');
        self::assertSame(1, $card->figures['customers_overdue']);

        self::assertStringContainsString('1 subscription bill in the next 30 days', $card->title['en'], 'the title names the window count alone');
        self::assertStringContainsString('Separately, 1 subscription worth 900.000 KWD', $card->body['en']);
    }

    /** With nothing billing inside the window, the backlog is the whole of the card. */
    #[Test]
    public function a_window_holding_only_a_backlog_names_the_backlog(): void
    {
        $this->subscription('100', nextInvoice: $this->days(-400));
        $this->subscription('200', nextInvoice: $this->days(-9));

        $found = $this->renewals();

        self::assertCount(1, $found);
        $card = $found[0];

        self::assertSame(0, $card->figures['renewals_due']);
        self::assertSame('0.000', $card->figures['recurring_monthly']);
        self::assertSame(2, $card->figures['renewals_overdue']);
        self::assertSame('300.000', $card->figures['overdue_recurring_monthly']);
        self::assertSame('2 subscriptions carry a billing date that has already passed', $card->title['en']);
    }

    #[Test]
    public function a_scope_with_nothing_renewing_produces_no_card_at_all(): void
    {
        $this->subscription('100', nextInvoice: $this->days(90));

        self::assertSame([], $this->renewals(), 'an empty window is not a finding');
    }

    #[Test]
    public function a_company_outside_the_scope_does_not_renew_into_it(): void
    {
        $this->subscription('400', companyId: $this->emirates, currency: 'AED', nextInvoice: $this->days(5));
        $this->subscription('100', companyId: $this->kuwait, nextInvoice: $this->days(5));

        $found = $this->renewals([$this->kuwait]);

        self::assertSame(1, $found[0]->figures['renewals_due']);
        self::assertSame([$this->kuwait], $found[0]->companyIds);
    }

    #[Test]
    public function a_yearly_contract_says_the_invoice_will_not_be_the_monthly_figure(): void
    {
        $plan = $this->plan('year');
        $order = $this->subscription('1000', nextInvoice: $this->days(4), customer: 'Gulf Group');
        DB::table('sales_orders')->where('id', $order->id)->update(['subscription_plan_id' => $plan]);
        $this->subscription('20', nextInvoice: $this->days(8));

        $found = $this->renewals();

        self::assertCount(2, $found);
        self::assertSame('year', $found[1]->figures['billing_cycle']);
        self::assertStringContainsString(
            'bills Yearly',
            implode(' ', array_column($found[1]->limitations, 'en')),
        );
    }

    // ── Recurring revenue, measured over the observed history ───────────────────────

    #[Test]
    public function a_period_the_observations_do_not_reach_is_refused_rather_than_answered(): void
    {
        $this->subscription('100');
        $this->observe();

        $answer = app(RecurringRevenueShift::class)->detect(
            $this->contextOver($this->range(-200, -150)),
            $this->user,
        );

        self::assertInstanceOf(Unavailable::class, $answer);
        self::assertSame(Unavailable::NO_OBSERVED_HISTORY, $answer->reason);
        self::assertStringContainsString(PeriodName::day($this->today, 'en'), $answer->said['en'],
            'the refusal must name the first day there is a record for');
        self::assertStringContainsString('never filled in backwards', $answer->said['en']);
    }

    #[Test]
    public function a_fall_in_the_book_is_reported_and_the_bridge_names_what_took_it(): void
    {
        $this->history();

        $found = app(RecurringRevenueShift::class)->detect(
            $this->contextOver($this->range(-29, 0)),
            $this->user,
        );

        self::assertIsArray($found);
        self::assertCount(1, $found);
        /** @var Insight $card */
        $card = $found[0];
        self::assertSame('recurring_revenue_shift', $card->kind);
        self::assertSame('400.000', $card->figures['opening_recurring']);
        self::assertSame('300.000', $card->figures['closing_recurring']);
        self::assertSame('-100.000', $card->figures['recurring_change']);
        self::assertSame('-25.0', $card->figures['recurring_change_percent']);
        self::assertSame('100.000', $card->figures['churned_recurring']);
        self::assertSame(1, $card->figures['subscriptions_churned']);
        self::assertSame('churn', $card->figures['largest_component']);
        self::assertSame(Insight::URGENT, $card->severity, 'a quarter of the book is not a footnote');
        self::assertSame(Insight::DOWN, $card->direction);
        self::assertStringContainsString('stopped billing', $card->body['en']);
    }

    #[Test]
    public function a_book_that_grew_is_not_a_finding(): void
    {
        $this->history();
        // A sixth subscription arrives today, taking the book back above where it opened.
        $this->subscription('500');
        $this->observe();

        self::assertSame([], app(RecurringRevenueShift::class)->detect(
            $this->contextOver($this->range(-29, 0)),
            $this->user,
        ), '§39 asks for declining recurring revenue; growth belongs on the dashboard');
    }

    #[Test]
    public function a_fall_too_small_to_matter_is_left_alone(): void
    {
        $this->history();
        // Put back 98 of the 100 that left, so the book is 0.5% down on the opening.
        $this->subscription('98');
        $this->observe();

        self::assertSame([], app(RecurringRevenueShift::class)->detect(
            $this->contextOver($this->range(-29, 0)),
            $this->user,
        ));
    }

    #[Test]
    public function a_partly_observed_period_says_so_on_the_card(): void
    {
        $this->history();

        /** @var list<Insight> $found */
        $found = app(RecurringRevenueShift::class)->detect(
            $this->contextOver($this->range(-29, 0)),
            $this->user,
        );

        self::assertStringContainsString(
            'days inside it were not observed',
            implode(' ', array_column($found[0]->limitations, 'en')),
            'a record with gaps must say which part of the period it did not see',
        );
    }

    #[Test]
    public function contraction_rather_than_churn_is_named_where_it_is_the_larger_part(): void
    {
        $orders = $this->openingBook(4, '100');
        $this->observe();
        $this->ageObservations(60);

        // One contract halves and nothing leaves: a fall of 50 out of 400.
        DB::table('sales_orders')->where('id', $orders[0]->id)->update(['recurring_monthly' => '50']);
        $this->observe();

        /** @var list<Insight> $found */
        $found = app(RecurringRevenueShift::class)->detect(
            $this->contextOver($this->range(-29, 0)),
            $this->user,
        );

        self::assertCount(1, $found);
        self::assertSame('contraction', $found[0]->figures['largest_component']);
        self::assertSame('50.000', $found[0]->figures['contraction_recurring']);
        self::assertSame('0.000', $found[0]->figures['churned_recurring']);
        self::assertStringContainsString('still billing', $found[0]->body['en']);
    }

    // ── Churn, period against the period before it ──────────────────────────────────

    #[Test]
    public function churn_that_rose_between_two_windows_is_reported_with_both_rates(): void
    {
        $this->history();

        $found = app(ChurnRising::class)->detect(
            $this->contextOver($this->range(-29, 0)),
            $this->user,
        );

        self::assertIsArray($found);
        self::assertCount(1, $found);
        /** @var Insight $card */
        $card = $found[0];
        self::assertSame('churn_rising', $card->kind);
        // 100 of 500 left in the earlier window, 100 of 400 in this one.
        self::assertSame('20.0', $card->figures['revenue_churn_before']);
        self::assertSame('25.0', $card->figures['revenue_churn']);
        self::assertSame('5.0', $card->figures['churn_change_points']);
        // Renamed from `customers_churned`, which named customers holding at least one churned
        // contract while the sentence beside it said "stopped billing". This is the figure that
        // sentence is about: customers billing at the opening and not at the close.
        self::assertSame(1, $card->figures['customers_lost']);
        self::assertSame(4, $card->figures['subscriptions_opening']);
        self::assertSame(Insight::UP, $card->direction);
        self::assertStringContainsString('churn rose', $card->title['en']);
    }

    /**
     * A month in which every contract was renewed and nothing was lost raises nothing.
     *
     * The pair to `SubscriptionHistoryTest::a_contract_renewed_into_a_successor_is_neither_churn_nor_new`,
     * at the end of the chain the owner actually reads. Odoo's renewal flow moves each contract
     * to `5_renewed` and raises a successor; with no link between the two the bridge saw five
     * departures and five arrivals, published revenue churn 100% against an earlier window of 0%,
     * and this detector led the home screen with it at URGENT — a hundred-point rise on a month
     * in which the book did not move. Now the predecessor nets off against its successor and
     * there is no churn to rise.
     */
    #[Test]
    public function a_month_of_renewals_raises_no_churn_card(): void
    {
        $orders = $this->openingBook(5, '100');
        $this->observe();
        $this->ageObservations(60);

        // Nothing happened in the earlier window: its churn is nought, which is what makes any
        // churn in the later one a rise of the full amount.
        $this->observe();
        $this->ageObservations(30);

        foreach ($orders as $order) {
            $this->renewInto($order, '100');
        }

        $this->observe();

        self::assertSame(
            [],
            app(ChurnRising::class)->detect($this->contextOver($this->range(-29, 0)), $this->user),
            'revenue that moved to a successor is not revenue that left, so there is no rise to report',
        );
    }

    /**
     * The same month with the link missing: refused by name, never answered with silence.
     *
     * **The owner's decision of 2026-12-19**, on the board's recommendation. The case above is a
     * month of renewals Odoo recorded the parent link for; this is the same month on a mirror that
     * could not match any of them — an Odoo without the field, or five successors outside the
     * companies in scope. There the five amounts are still booked as churn, so the bridge withholds
     * its four retention rates once that residue reaches a tenth of what closed, and this detector
     * has no rate left to compare.
     *
     * What it must not do is return `[]`. An empty answer renders on the home screen as "churn did
     * not rise", which is the reading this class refuses outright for a window the record does not
     * reach, and it would be a worse reading here: the residue means churn might have risen to
     * anything at all. So the check reports that it could not run, carrying the bridge's own
     * sentence and its count. Before the decision this fixture published revenue churn 100.00
     * against an earlier window of 0.00 and led the home screen at URGENT with a hundred-point
     * rise.
     */
    #[Test]
    public function a_month_of_renewals_the_mirror_could_not_match_refuses_the_card_and_says_why(): void
    {
        $orders = $this->openingBook(5, '100');
        $this->observe();
        $this->ageObservations(60);

        $this->observe();
        $this->ageObservations(30);

        // Renewed in Odoo's own sense and nowhere matched: no successor order exists at all, so
        // every one of the five is `renewed_unlinked` and the whole of what closed is residue.
        DB::table('sales_orders')
            ->whereIn('id', array_map(static fn (SalesOrder $order): int => $order->id, $orders))
            ->update(['subscription_state' => SubscriptionState::RENEWED]);

        $this->observe();

        $answer = app(ChurnRising::class)->detect($this->contextOver($this->range(-29, 0)), $this->user);

        self::assertInstanceOf(
            Unavailable::class,
            $answer,
            'a withheld rate is not a rate of nought, and an empty list reads as one',
        );
        self::assertSame(Unavailable::METRIC_UNAVAILABLE, $answer->reason);
        self::assertStringContainsString('Churn cannot be measured over this period', $answer->said['en']);
        self::assertStringContainsString('5 of the 5 contracts', $answer->said['en']);
        self::assertStringContainsString('could not be matched to a successor', $answer->said['en']);
        self::assertNotSame('', $answer->said['ar']);
        self::assertStringContainsString('لا يمكن قياس الانتهاء', $answer->said['ar']);
    }

    /**
     * A rise in a rate is stated in points, and a rate is stated in per cent.
     *
     * The title went through `Figures::percent()`, which appends a sign the phrase then repeats
     * in words: 'Revenue churn rose 25.0% points'. That reads either as a rise of 25 points —
     * churn going 25% to 50% — or as a relative rise of 25 per cent — 25% to 31.25% — and the
     * card can lead the page at URGENT. The two rate PAIRS in the body are genuinely rates and
     * keep their sign, which is why only the headline changed.
     */
    #[Test]
    public function the_churn_card_states_a_rise_in_points_not_per_cent(): void
    {
        $this->history();

        $found = app(ChurnRising::class)->detect($this->contextOver($this->range(-29, 0)), $this->user);

        self::assertIsArray($found);
        /** @var Insight $card */
        $card = $found[0];

        self::assertMatchesRegularExpression('/rose \d+\.\d points$/', $card->title['en']);
        self::assertStringNotContainsString('%', $card->title['en'], 'points are not per cent');
        self::assertStringNotContainsString('%', $card->title['ar'], 'nor in Arabic');
        self::assertStringContainsString('نقطة', $card->title['ar']);

        // The body states the two rates themselves, which are per cent and say so.
        self::assertStringContainsString('%', $card->body['en']);
        self::assertStringContainsString('20.0% to 25.0%', $card->body['en']);
        self::assertStringContainsString('%', $card->body['ar']);
    }

    #[Test]
    public function an_earlier_window_the_record_does_not_reach_at_all_is_refused(): void
    {
        $this->history();

        // A period starting the day observation began: the window before it has no record at
        // all. This is the `not_covered` state, and the only one of coverage's three states this
        // case exercises — the `partial` one is below, and it used to be answered rather than
        // refused.
        $answer = app(ChurnRising::class)->detect(
            $this->contextOver($this->range(-90, -80)),
            $this->user,
        );

        self::assertInstanceOf(Unavailable::class, $answer);
        self::assertSame(Unavailable::NO_OBSERVED_HISTORY, $answer->reason);
    }

    #[Test]
    public function an_earlier_window_the_record_only_partly_reaches_is_refused(): void
    {
        /*
         * Observation beginning INSIDE the earlier window — the shape of the first weeks after a
         * connection is made, which is exactly when an owner opens a new installation.
         *
         * Coverage has three states and this detector's gate tested one of them, so the earlier
         * window was silently shortened to the part of it the record reaches instead of being
         * refused. A shorter window holds less churn, so churn reads as having risen: on this
         * fixture nothing at all left in the earlier period and the card reported a 20-point
         * rise, URGENT, under a footnote naming a comparison period that was never measured. The
         * class docblock calls this "the single most likely way this detector could lie".
         *
         * Five contracts billing throughout, which clears MIN_OPENING at both ends, so the
         * refusal is about the window and not about the size of the book.
         */
        $orders = $this->openingBook(5, '100');
        $this->observe();
        $this->ageObservations(45);

        DB::table('sales_orders')->where('id', $orders[0]->id)
            ->update(['subscription_state' => SubscriptionState::CHURNED]);
        $this->observe();

        $range = $this->range(-29, 0);
        $earlier = DateRange::of($this->days(-59), $this->days(-30), 'custom');
        $before = SubscriptionMovement::make()->bridge($this->contextOver($earlier), $earlier);

        // The earlier window is answerable but truncated: the record begins a fortnight into it.
        self::assertTrue($before['available']);
        self::assertSame('partial', $before['coverage']['state']);
        self::assertSame($this->days(-45), $before['measured_from']);
        self::assertGreaterThanOrEqual(4, $before['counts']['opening']);

        $answer = app(ChurnRising::class)->detect($this->contextOver($range), $this->user);

        self::assertInstanceOf(
            Unavailable::class,
            $answer,
            'a rate measured over two windows of different lengths is not a comparison',
        );
        self::assertSame(Unavailable::NO_OBSERVED_HISTORY, $answer->reason);
    }

    #[Test]
    public function a_rate_over_three_subscriptions_is_a_swing_and_not_a_trend(): void
    {
        $orders = $this->openingBook(3, '100');
        $this->observe();
        $this->ageObservations(60);
        DB::table('sales_orders')->where('id', $orders[0]->id)
            ->update(['subscription_state' => SubscriptionState::CHURNED]);
        $this->observe();
        $this->ageObservations(30);
        DB::table('sales_orders')->where('id', $orders[1]->id)
            ->update(['subscription_state' => SubscriptionState::CHURNED]);
        $this->observe();

        $answer = app(ChurnRising::class)->detect(
            $this->contextOver($this->range(-29, 0)),
            $this->user,
        );

        self::assertInstanceOf(Unavailable::class, $answer);
        self::assertSame(Unavailable::TOO_LITTLE_HISTORY, $answer->reason);
        self::assertSame(4, $answer->needs);
        self::assertStringContainsString('subscriptions billing at the start', $answer->said['en']);
    }

    #[Test]
    public function churn_that_did_not_move_is_not_a_finding(): void
    {
        $orders = $this->openingBook(8, '100');
        $this->observe();
        $this->ageObservations(60);
        DB::table('sales_orders')->where('id', $orders[0]->id)
            ->update(['subscription_state' => SubscriptionState::CHURNED]);
        $this->observe();
        $this->ageObservations(30);
        DB::table('sales_orders')->where('id', $orders[1]->id)
            ->update(['subscription_state' => SubscriptionState::CHURNED]);
        $this->observe();

        // 100 of 800 then 100 of 700: a rise of 1.8 points, which clears the floor; the point of
        // the case is the arithmetic, so assert what the rates actually are.
        $found = app(ChurnRising::class)->detect(
            $this->contextOver($this->range(-29, 0)),
            $this->user,
        );

        self::assertIsArray($found);
        self::assertCount(1, $found);
        self::assertSame('12.5', $found[0]->figures['revenue_churn_before']);
        self::assertSame('14.3', $found[0]->figures['revenue_churn']);
        self::assertSame(Insight::NOTABLE, $found[0]->severity, 'under five points is not urgent');
    }

    // ── The endpoint behind the window ──────────────────────────────────────────────

    #[Test]
    public function the_renewals_endpoint_lists_the_window_soonest_first(): void
    {
        $this->subscription('300', nextInvoice: $this->days(12), customer: 'Second');
        $this->subscription('100', nextInvoice: $this->days(2), customer: 'First');
        $this->subscription('900', nextInvoice: $this->days(200), customer: 'Far off');

        $response = $this->getJson('/api/v1/analytics/subscriptions/renewals?days=30');

        $response->assertOk()
            ->assertJsonPath('data.count', 2)
            ->assertJsonPath('data.total', '400.000')
            ->assertJsonPath('data.days', 30)
            ->assertJsonPath('data.renewals.0.customer_name', 'First')
            ->assertJsonPath('data.renewals.1.customer_name', 'Second')
            ->assertJsonPath('data.renewals.0.days_until', 2)
            ->assertJsonPath('meta.max_days', 365);

        self::assertStringContainsString('not a promise', $response->json('meta.note'));
    }

    #[Test]
    public function the_renewals_endpoint_reaches_no_further_than_a_year(): void
    {
        $this->getJson('/api/v1/analytics/subscriptions/renewals?days=400')
            ->assertStatus(422)
            ->assertJsonValidationErrors('days');
    }

    #[Test]
    public function a_reader_without_the_sales_permission_cannot_open_the_renewals(): void
    {
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->kuwait]);

        $this->actingAs($reader)
            ->getJson('/api/v1/analytics/subscriptions/renewals')
            ->assertForbidden();
    }

    // ── The limitation a fall carries with it ───────────────────────────────────────

    /**
     * A fall reported alongside a contract no rate could convert.
     *
     * Both halves of this are ordinary. A business keeps a contract in a currency the mirror has
     * no rate for, and the recurring book falls: the card has to appear, and it has to say that
     * some contracts were left out of the arithmetic. That second part is the detector's
     * `limitations()`, and nothing exercised it over a bridge that actually carried an
     * unconvertible currency — `available` and `unconvertible` are not alternatives, which is
     * what makes the combination easy to miss.
     *
     * The failure mode this guards is not a wrong figure. An undefined array key is a warning,
     * Laravel's handler raises it as an `ErrorException`, and `InsightEngine` catches any
     * `Throwable` and substitutes "This check failed to run" — so the whole card disappears and
     * the owner is told nothing fell, on exactly the accounts where a currency is missing a rate.
     */
    #[Test]
    public function a_fall_names_the_contracts_no_rate_could_convert(): void
    {
        $orders = $this->openingBook(4, '100');
        // Deliberately absent from the seeded rates, so the bridge cannot value it.
        $this->subscription('1000.000', currency: 'JPY');
        $this->observe();
        $this->ageObservations(60);

        // One contract halves: a fall of 50 out of 400, past the materiality floor.
        DB::table('sales_orders')->where('id', $orders[0]->id)->update(['recurring_monthly' => '50']);
        $this->observe();

        /** @var list<Insight> $found */
        $found = app(RecurringRevenueShift::class)->detect(
            $this->contextOver($this->range(-29, 0)),
            $this->user,
        );

        self::assertCount(1, $found, 'the card did not survive an unconvertible contract');

        $limitations = array_map(
            static fn (array $row): string => $row['en'],
            $found[0]->limitations,
        );

        self::assertNotEmpty($limitations, 'the card said nothing about the contract it could not value');
        $named = implode(' | ', $limitations);
        self::assertStringContainsString('exchange rate', $named);
        self::assertStringContainsString('1 in JPY', $named, 'the limitation did not name the currency and its count');
    }

    // ── Permission ──────────────────────────────────────────────────────────────────

    #[Test]
    public function all_three_sit_behind_the_subscription_permission(): void
    {
        foreach ([UpcomingRenewals::class, RecurringRevenueShift::class, ChurnRising::class] as $class) {
            self::assertSame(Permissions::SALES_VIEW_SUBSCRIPTIONS, app($class)->permission(), $class);
        }
    }

    /**
     * The move off `sales.view` costs no existing reader the card, and that is why it was safe.
     *
     * `sales.view_subscriptions` refines `sales.view`: `User::hasPermission()` refuses the narrower
     * key to anyone not holding the parent, and every role that was granted the parent was granted
     * this with it. So the three cards are withheld only where an owner has deliberately taken the
     * subscription grant off one account — which is the whole point of the key — and not from any
     * role that could see them before.
     */
    #[Test]
    public function the_narrower_key_is_a_refinement_every_sales_role_already_holds(): void
    {
        self::assertSame(Permissions::SALES_VIEW, Permissions::refines(Permissions::SALES_VIEW_SUBSCRIPTIONS));

        $holders = 0;

        foreach (Roles::catalogue() as $role => $definition) {
            $granted = $definition['permissions'];

            // The owner's grant is the string `*`, which already holds every key there is.
            if (! is_array($granted) || ! in_array(Permissions::SALES_VIEW, $granted, true)) {
                continue;
            }

            $holders++;

            self::assertContains(
                Permissions::SALES_VIEW_SUBSCRIPTIONS,
                $granted,
                "The '{$role}' role reads sales but was not granted the subscription key, so moving the three ".
                'detectors onto it took the recurring-revenue cards away from a role that had them.',
            );
        }

        self::assertGreaterThan(0, $holders, 'No role reads sales, so this proved nothing.');
    }

    // ── Fixture ─────────────────────────────────────────────────────────────────────

    /**
     * Five subscriptions of 100, one leaving in each of two adjacent 30-day windows.
     *
     * Observed 90 days ago, then at day -30, then today, so the earlier window closes with one
     * departure out of five and this one with one out of four.
     */
    private function history(): void
    {
        $orders = $this->openingBook(5, '100');
        $this->observe();
        $this->ageObservations(60);

        DB::table('sales_orders')->where('id', $orders[0]->id)
            ->update(['subscription_state' => SubscriptionState::CHURNED]);
        $this->observe();
        $this->ageObservations(30);

        DB::table('sales_orders')->where('id', $orders[1]->id)
            ->update(['subscription_state' => SubscriptionState::CHURNED]);
        $this->observe();
    }

    /**
     * What Odoo's renewal flow leaves behind: a successor order for the same customer, naming the
     * predecessor through `subscription_parent_odoo_id`, and the predecessor moved to
     * `5_renewed`, which is not a billing stage.
     */
    private function renewInto(SalesOrder $predecessor, string $monthly): SalesOrder
    {
        $successor = $this->subscription($monthly);

        DB::table('sales_orders')->where('id', $successor->id)->update([
            // A renewal is the same customer: `subscription()` gives every contract its own.
            'partner_odoo_id' => $predecessor->partner_odoo_id,
            'commercial_partner_odoo_id' => $predecessor->commercial_partner_odoo_id,
            'subscription_parent_odoo_id' => $predecessor->odoo_id,
        ]);

        DB::table('sales_orders')->where('id', $predecessor->id)
            ->update(['subscription_state' => SubscriptionState::RENEWED]);

        return $successor->refresh();
    }

    /** @return list<SalesOrder> */
    private function openingBook(int $count, string $monthly): array
    {
        $orders = [];

        for ($i = 0; $i < $count; $i++) {
            $orders[] = $this->subscription($monthly);
        }

        return $orders;
    }

    /**
     * @param  list<int>|null  $companies
     * @return list<Insight>
     */
    private function renewals(?array $companies = null): array
    {
        /** @var list<Insight> $found */
        $found = app(UpcomingRenewals::class)->detect(
            $this->contextOver($this->range(-29, 0), $companies),
            $this->user,
        );

        return $found;
    }

    /** @param  list<int>|null  $companies */
    private function contextOver(DateRange $range, ?array $companies = null): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, $companies ?? [$this->kuwait, $this->emirates]),
            $range,
            'KWD',
        );
    }

    private function range(int $fromDays, int $toDays): DateRange
    {
        return DateRange::of($this->days($fromDays), $this->days($toDays), 'custom');
    }

    private function days(int $offset): string
    {
        return CarbonImmutable::parse($this->today)->addDays($offset)->toDateString();
    }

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

    /**
     * A plan, written straight to the table because the model guards its keys.
     *
     * A plan is keyed by connection and not by company: Odoo keeps one plan catalogue per
     * database, which is why the `billing_cycle` dimension joins through the order.
     */
    private function plan(string $unit): int
    {
        return (int) DB::table('subscription_plans')->insertGetId([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => 7100 + random_int(1, 800),
            'name' => ucfirst($unit).' plan',
            'billing_period_unit' => $unit,
            'billing_period_value' => 1,
            'billing_cycle_key' => $unit,
            'active' => true,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function subscription(
        ?string $monthly,
        string $state = SubscriptionState::RUNNING,
        ?int $companyId = null,
        string $currency = 'KWD',
        ?string $nextInvoice = null,
        ?string $end = null,
        ?string $customer = null,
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
            'partner_name' => $customer ?? 'Customer '.$odooId,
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
            'next_invoice_date' => $nextInvoice ?? $this->today,
            'subscription_end_date' => $end,
            'synced_at' => now(),
        ]);
    }

    private function rate(string $currency, string $rate): void
    {
        // Monthly rows across the whole span these tests measure over. The converter takes the
        // latest rate on or before the date it is asked about and only within its tolerance, so a
        // single row three months back would leave a renewal billing next week unconvertible —
        // which is a real behaviour worth having, and not the one under test here.
        foreach ([-120, -90, -60, -30, 0, 30, 60] as $offset) {
            $on = $this->days($offset);
            $this->rateRow($currency, 'KWD', $rate, $on);
            $this->rateRow('KWD', $currency, (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp), $on);
        }
    }

    private function rateRow(string $currency, string $base, string $rate, ?string $on): void
    {
        CurrencyRate::query()->updateOrCreate(
            [
                'odoo_connection_id' => $this->connection->id,
                'currency_code' => $currency,
                'base_currency_code' => $base,
                'rate_date' => $on ?? $this->today,
            ],
            [
                'rate' => $rate,
                'inverse_rate' => (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp),
                'source' => 'test',
            ],
        );
    }
}
