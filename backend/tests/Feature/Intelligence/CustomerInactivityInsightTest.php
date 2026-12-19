<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Detectors\CustomerInactivity;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\Company;
use App\Models\Partner;
use App\Models\SalesOrder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Who counts as a quiet customer, when every customer keeps a different rhythm.
 *
 * The fixture is six customers of the same business, read on 30 June 2026, and the point of it is
 * that a ninety-day rule gets three of them wrong:
 *
 * ```
 *                      orders   last order   silent   own gap   gaps missed   90-day rule
 *   Weekly Hospital        13   2026-03-29    93 d      7 d        13.3        reported  ✓
 *   Fortnightly Lab         8   2026-04-10    81 d     14 d         5.8        not        ✗
 *   Yearly Clinic           3   2026-02-01   149 d    365 d         0.4        reported   ✗
 *   Daily Pharmacy         14   2026-06-27     3 d      1 d         3.0        not        ✓
 *   Twice-ordering Shop     2   2026-01-05   176 d        —           —        reported   ✗
 *   One-day Bulk            3   2026-01-10   171 d      0 d           —        reported   ✗
 * ```
 *
 * The fortnightly laboratory is eleven weeks silent against a fortnightly habit and a calendar
 * rule says nothing about it. The yearly clinic is five months silent and exactly on schedule. The
 * shop has two orders, which is one interval and not a rhythm, and the bulk buyer's three orders
 * are all on one day, which is no interval at all — both of those are a figure the method cannot
 * compute, and a dashboard that reports them has turned "I do not know" into "they have left".
 *
 * The daily pharmacy is the floor: three of its own gaps have passed, and three days is not news.
 */
final class CustomerInactivityInsightTest extends TestCase
{
    use RefreshDatabase;

    private const PERIOD_START = '2026-06-01';

    private const PERIOD_END = '2026-06-30';

    private int $connectionId;

    private Company $alpha;

    private int $otherCompanyId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->alpha = $first;
        $this->otherCompanyId = $second->id;
    }

    // -------------------------------------------------- the card that is shown

    #[Test]
    public function a_weekly_customer_that_stopped_is_the_card_the_owner_is_shown(): void
    {
        $this->sixCustomers();

        $insights = $this->detect();

        self::assertCount(2, $insights);
        $insight = $insights[0];

        self::assertSame('Weekly Hospital', $insight->figures['customer']);
        self::assertSame('2026-03-29', $insight->figures['last_order']);
        self::assertSame('2026-01-04', $insight->figures['first_order']);
        self::assertSame(13, $insight->figures['orders']);
        // 84 days from first order to last over the twelve gaps between thirteen orders is seven
        // days each, and 93 days have passed since — thirteen and a bit of their own weeks.
        self::assertSame(93, $insight->figures['days_since']);
        self::assertSame(7, $insight->figures['average_gap_days']);
        self::assertSame(13.3, $insight->figures['gaps_missed']);

        self::assertSame(Insight::DOWN, $insight->direction);
        // The subject is the counterparty identity, which is also what `/customers/{customer}`
        // takes and what `SubjectNames` resolves back to a name. A bare Odoo id named whichever
        // account's partner 5000 the mirror answered with.
        self::assertSame($this->connectionId.':5000', $insight->subject);
        self::assertSame('Weekly Hospital has not ordered in 93 days', $insight->title['en']);
        self::assertStringContainsString('averaged one every 7 days', $insight->body['en']);
    }

    #[Test]
    public function the_cards_are_ranked_by_how_far_past_their_own_rhythm_each_customer_is(): void
    {
        $this->sixCustomers();

        $insights = $this->detect();

        // The laboratory has been silent 81 days and the hospital 93, which is close. Measured
        // against their own habits they are not close at all: thirteen missed weeks against six
        // missed fortnights. Ranking on days silent would have put them nearly level.
        self::assertSame('Weekly Hospital', $insights[0]->figures['customer']);
        self::assertSame('Fortnightly Lab', $insights[1]->figures['customer']);
        self::assertSame(5.8, $insights[1]->figures['gaps_missed']);
        self::assertSame(13.29, $insights[0]->weight);
        self::assertSame(5.79, $insights[1]->weight);
    }

    #[Test]
    public function nothing_here_is_urgent(): void
    {
        $this->sixCustomers();

        foreach ($this->detect() as $insight) {
            // A quiet customer is a telephone call. A page that sorts five of them above a
            // forecast cash shortage has mis-sorted the owner's morning.
            self::assertSame(Insight::NOTABLE, $insight->severity);
        }
    }

    // ---------------------------------------- the four a calendar rule gets wrong

    #[Test]
    public function a_yearly_buyer_on_schedule_is_not_inactive(): void
    {
        $this->sixCustomers();

        // Five months silent, which any ninety-day rule reports, and not yet half of one of its
        // own gaps. There is nothing here for an owner to act on.
        self::assertNotContains('Yearly Clinic', $this->customers());
    }

    #[Test]
    public function a_daily_buyer_missing_three_days_is_below_the_floor(): void
    {
        $this->sixCustomers();

        // Three of its own gaps have passed, which clears the multiple, and three days is not
        // news about anybody. The floor exists for exactly this customer.
        self::assertNotContains('Daily Pharmacy', $this->customers());
    }

    #[Test]
    public function two_orders_are_one_interval_and_not_a_rhythm(): void
    {
        $this->sixCustomers();

        // 176 days silent and no basis on which to call that unusual. Reporting it would be
        // reporting the calendar rule this detector exists to replace.
        self::assertNotContains('Twice-ordering Shop', $this->customers());
    }

    #[Test]
    public function orders_all_on_one_day_have_no_gap_to_average(): void
    {
        $this->sixCustomers();

        // Three orders, one day, an average gap of nothing. Every day after it would be
        // infinitely overdue, which is a division and not a finding.
        self::assertNotContains('One-day Bulk', $this->customers());
    }

    // ----------------------------------------------- the period being read

    #[Test]
    public function an_order_placed_after_the_period_does_not_undo_the_silence_in_it(): void
    {
        $this->weekly(5000, 'Weekly Hospital', '2026-01-04', every: 7, times: 13);
        // They came back in July. An owner reading June is asking who was quiet in June, and
        // the answer does not change because of something that happened afterwards — nor does
        // it change again tomorrow, which is what reading `now()` here would have meant.
        $this->order(5000, 'Weekly Hospital', '2026-07-05');

        $insights = $this->detect();

        self::assertCount(1, $insights);
        self::assertSame('2026-03-29', $insights[0]->figures['last_order']);
        self::assertSame(93, $insights[0]->figures['days_since']);
    }

    // ------------------------------------------------------------ isolation

    #[Test]
    public function another_companys_customers_are_not_in_this_companys_findings(): void
    {
        $this->weekly(6000, 'Their Hospital', '2026-01-04', every: 7, times: 13, companyId: $this->otherCompanyId);

        self::assertSame([], $this->detect());
    }

    // --------------------------------------------------- what every card says

    #[Test]
    public function the_card_says_what_silence_cannot_distinguish(): void
    {
        $this->sixCustomers();

        $insight = $this->detect()[0];

        $said = implode(' ', array_column($insight->limitations, 'en'));
        self::assertStringContainsString('An order is the signal, not an invoice', $said);
        self::assertStringContainsString('orders in bursts', $said);
        self::assertStringContainsString('seasonal buyer', $said);
        self::assertStringContainsString('commercial partner', $said);

        foreach ($insight->limitations as $limitation) {
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $limitation['ar']);
        }

        // The action names the two things that look exactly like a lost account, instead of
        // telling the owner the account is lost.
        self::assertStringContainsString('order in draft', $insight->action['en']);
        self::assertStringContainsString('another company', $insight->action['en']);

        // And the method says what was measured and to when, because both decide the figure.
        self::assertStringContainsString('up to 2026-06-30', $insight->method['en']);
        self::assertStringContainsString('at least three orders', $insight->method['en']);
        self::assertStringContainsString('rather than to today', $insight->method['en']);

        self::assertTrue(ReportCatalogue::has($insight->report['id']));
    }

    #[Test]
    public function the_detector_is_behind_the_customer_permission(): void
    {
        self::assertSame(
            Permissions::SALES_VIEW_CUSTOMERS,
            app(CustomerInactivity::class)->permission(),
        );
        self::assertSame('customer_inactivity', app(CustomerInactivity::class)->key());
    }

    // -------------------------------------------------------------- fixtures

    /** The six customers in the table above. */
    private function sixCustomers(): void
    {
        $this->weekly(5000, 'Weekly Hospital', '2026-01-04', every: 7, times: 13);
        $this->weekly(5005, 'Fortnightly Lab', '2026-01-02', every: 14, times: 8);
        $this->weekly(5002, 'Daily Pharmacy', '2026-06-14', every: 1, times: 14);

        $this->customer(5001, 'Yearly Clinic');
        $this->customer(5003, 'Twice-ordering Shop');
        $this->customer(5004, 'One-day Bulk');

        foreach (['2024-02-01', '2025-02-01', '2026-02-01'] as $date) {
            $this->order(5001, 'Yearly Clinic', $date);
        }

        foreach (['2025-07-05', '2026-01-05'] as $date) {
            $this->order(5003, 'Twice-ordering Shop', $date);
        }

        foreach (range(1, 3) as $ignored) {
            $this->order(5004, 'One-day Bulk', '2026-01-10');
        }
    }

    /** @return list<string> */
    private function customers(): array
    {
        return array_map(
            static fn (Insight $insight): string => (string) $insight->figures['customer'],
            $this->detect(),
        );
    }

    /**
     * The contact row behind a customer, created once.
     *
     * Not `firstOrCreate` inside the order helper: `Partner` is company-scoped and a test is not
     * a resolved request, so the read half finds nothing and every order after the first tries to
     * insert the same contact again.
     */
    private function customer(int $odooId, string $name, ?int $companyId = null): void
    {
        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->alpha->id,
            'name' => $name,
            'display_name' => $name,
            'is_company' => true,
            'commercial_partner_odoo_id' => null,
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
        ]);
    }

    /** `$times` orders `$every` days apart, starting on `$from`. */
    private function weekly(
        int $partnerOdooId,
        string $name,
        string $from,
        int $every,
        int $times,
        ?int $companyId = null,
    ): void {
        $this->customer($partnerOdooId, $name, $companyId);
        $date = CarbonImmutable::parse($from);

        foreach (range(1, $times) as $ignored) {
            $this->order($partnerOdooId, $name, $date->toDateString(), $companyId);
            $date = $date->addDays($every);
        }
    }

    /** @return list<Insight> */
    private function detect(): array
    {
        $found = $this->detector();

        self::assertIsArray($found, 'The detector reported unavailable: '.json_encode($found));

        return $found;
    }

    private function detector(): array|Unavailable
    {
        $user = $this->userWithEverything([$this->alpha->id]);
        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->alpha->id]),
            DateRange::of(self::PERIOD_START, self::PERIOD_END),
            'KWD',
        );

        return app(CustomerInactivity::class)->detect($context, $user);
    }

    private function order(int $partnerOdooId, string $name, string $date, ?int $companyId = null): void
    {
        static $n = 0;
        $n++;

        $companyId ??= $this->alpha->id;

        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9000 + $n,
            'company_id' => $companyId,
            'name' => 'SO/'.(9000 + $n),
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId,
            'partner_name' => $name,
            'date_order' => $date.' 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '100.000',
            'amount_tax' => '0',
            'amount_total' => '100.000',
            'synced_at' => now(),
        ]);
    }
}
