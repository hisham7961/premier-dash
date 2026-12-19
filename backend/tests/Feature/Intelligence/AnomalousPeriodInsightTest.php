<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Forecast\Anomaly;
use App\Domain\Intelligence\Insights\Detectors\AnomalousPeriod;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\Company;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Which unusual day the owner is actually shown, and which days are not unusual at all.
 *
 * Three separate failures live here and each of them puts the wrong card on the screen.
 *
 * The first is the closed day. A bucket the business did not trade in comes back from the
 * query engine as an available 0.000 — the time axis is filled so a chart has no holes in it —
 * and a zero that means "shut" enters the baseline as though it meant "sold nothing". On a
 * fortnight with four closed days the scan reported each of them as unusually low revenue
 * against an expected 1,000.000, which is four cards saying the shop was shut on the days it
 * is shut every week.
 *
 * The second is that day's opposite, and it is the reason the first was not fixed by dropping
 * every zero bucket from the scan. A shop that trades seven days a week and takes nothing on
 * one of them has had the worst day in the series, and the fix for the closed day silenced it
 * — on a period the detector still reported on, so the screen read "nothing unusual happened".
 * The two zeros are told apart by whether the same weekday traded, not by their own value.
 *
 * The third is the choice between findings. Only one card is shown, and it was chosen by
 * sorting the scores descending — but the scores are signed, so every rise sorted above every
 * fall. A day on which revenue collapsed to a fifth always lost to a day that was merely busy,
 * and the collapse is the one the detector marks urgent.
 */
final class AnomalousPeriodInsightTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private Company $alpha;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->alpha = $first;

        $this->product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 921,
            'company_id' => null,
            'name' => 'Saline 500ml',
            'default_code' => 'SKU-921',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '5.000',
            'standard_price' => '3.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    // ------------------------------------------------- a day the shop was shut

    #[Test]
    public function the_days_the_business_was_closed_are_not_reported_as_unusual(): void
    {
        // June 2026 opens on a Monday. The business trades Sunday to Thursday and is shut on
        // Friday and Saturday, so 5, 6, 12 and 13 June have no orders at all. The ten trading
        // days run 960.000 to 1,150.000 — a fifth between the quietest and the busiest, which
        // is an ordinary fortnight and not an event.
        $takings = ['1000.000', '1080.000', '1150.000', '1040.000', '960.000'];
        $index = 0;

        foreach (range(1, 14) as $day) {
            $date = sprintf('2026-06-%02d', $day);

            if (in_array(date('D', strtotime($date)), ['Fri', 'Sat'], true)) {
                continue;
            }

            $this->order($date, $takings[$index % 5]);
            $index++;
        }

        self::assertSame([], $this->detect('2026-06-01', '2026-06-14'));
    }

    #[Test]
    public function a_day_the_business_took_nothing_is_the_card_the_owner_is_shown(): void
    {
        // The other half of the same question. A shop that trades seven days a week and takes
        // 0.000 on one of them has had the worst day of the fortnight, and it is the one card
        // this scan exists to put on the screen. Thirteen buckets with sales clears the floor
        // of eight, so the period is reported on either way — which is what makes dropping the
        // day the expensive outcome: the screen then reads "nothing unusual happened" about the
        // day the tills did not ring at all.
        $takings = ['1000.000', '1080.000', '1150.000', '1040.000', '960.000'];

        foreach (range(1, 13) as $day) {
            $this->order(sprintf('2026-06-%02d', $day), $takings[($day - 1) % 5]);
        }

        $insights = $this->detect('2026-06-01', '2026-06-14');

        self::assertCount(1, $insights);
        $insight = $insights[0];

        // Sorted, the thirteen trading days are 960 twice, 1,000 three times, 1,040 twice,
        // 1,080 three times and 1,150 three times. The median is the seventh of them,
        // 1,040.000, and the median absolute deviation is 40.000, so the day with nothing in
        // it scores 0.6745 × (0 − 1,040) ÷ 40 = −17.54 and is the only bucket above 3.5.
        self::assertSame('2026-06-14', $insight->figures['bucket']);
        self::assertSame('0.000 KWD', $insight->figures['observed']);
        self::assertSame('1,040.000 KWD', $insight->figures['expected']);
        self::assertSame('-17.54', $insight->figures['score']);
        self::assertSame(1, $insight->figures['found']);
        self::assertSame(Insight::URGENT, $insight->severity);
        self::assertSame(Insight::DOWN, $insight->direction);
        self::assertStringContainsString('Unusually low revenue on 2026-06-14', $insight->title['en']);
    }

    #[Test]
    public function a_month_that_mostly_did_not_trade_is_reported_as_having_no_baseline(): void
    {
        // A seasonal business between seasons: nine trading days at the start of June and
        // nothing for the three weeks after. Nine buckets with sales clears the floor of eight,
        // so the period is examined — and the median of it is nothing, which made every trading
        // day an anomaly "against a typical 0.000" (FOR-01). There is no typical day in this
        // month, and saying so is the only honest answer: returning no findings would put
        // "nothing unusual happened" over a month the scan could not examine.
        foreach (range(1, 9) as $day) {
            $this->order(sprintf('2026-06-%02d', $day), $day === 9 ? '5000.000' : '1000.000');
        }

        $found = $this->detector('2026-06-01', '2026-06-30');

        self::assertInstanceOf(Unavailable::class, $found);
        self::assertSame(Unavailable::NO_BASELINE, $found->reason);
        self::assertStringContainsString('no typical day', $found->said['en']);
        self::assertStringContainsString('يوم', $found->said['ar']);
        // Not the too-little-history sentence: there is plenty of history here and the
        // difference between "not enough" and "nothing to compare against" is the finding.
        self::assertNull($found->needs);
    }

    #[Test]
    public function a_month_that_traded_most_days_is_still_examined(): void
    {
        // The guard has to be narrow, so the same month with the shop open throughout still
        // produces the card. Twenty-nine ordinary days and one that took five times the usual.
        foreach (range(1, 30) as $day) {
            $this->order(sprintf('2026-06-%02d', $day), $day === 9 ? '5000.000' : '1000.000');
        }

        $insights = $this->detect('2026-06-01', '2026-06-30');

        self::assertCount(1, $insights);
        self::assertSame('2026-06-09', $insights[0]->figures['bucket']);
        self::assertSame('1,000.000 KWD', $insights[0]->figures['expected']);
    }

    // ------------------------------------------- which of two findings is shown

    #[Test]
    public function the_collapse_is_shown_and_not_the_spike_that_outscored_it_by_sign(): void
    {
        $this->fortnightWithASpikeAndACollapse();

        $insights = $this->detect('2026-06-01', '2026-06-14');

        self::assertCount(1, $insights);
        $insight = $insights[0];

        // Fourteen buckets: twelve at 1,000.000, one at 1,400.000 and one at 200.000. The
        // median is 1,000.000 and the median absolute deviation is zero, so the spread falls
        // back to the mean deviation, (800 + 400) ÷ 14 = 85.714285714286. That makes the spike
        // 0.7979 × 400 ÷ 85.714285714286 = 3.72 and the collapse 0.7979 × −800 ÷ the same
        // = −7.45. Both clear the threshold of 3.5; sorted by sign the spike came first.
        //
        // Those two scores order the findings and that is all they are good for here: this is the
        // mean-deviation branch, where the score depends on the number of buckets rather than the
        // size of the gap, so it is no longer published on the card. This assertion used to pin
        // '-7.45' as a figure the owner reads; it now pins the stronger statement that the card
        // withholds it and prints the gap as a share of the typical figure instead — 200.000
        // against a typical 1,000.000 being eighty per cent down — while the ordering the test
        // exists for is unchanged and still asserted by the bucket, severity and direction below.
        self::assertSame('2026-06-13', $insight->figures['bucket']);
        self::assertNull($insight->figures['score']);
        self::assertSame('-80.00', $insight->figures['gap_share_percent']);
        self::assertSame('the mean absolute deviation', $insight->figures['spread_basis']);
        self::assertSame(2, $insight->figures['found']);
        self::assertSame('200.000 KWD', $insight->figures['observed']);
        self::assertSame('1,000.000 KWD', $insight->figures['expected']);

        // The card the owner sees, the severity it carries and the link under it all have to
        // name the same bucket; the drilldown used to point at the milder one.
        self::assertSame(Insight::URGENT, $insight->severity);
        self::assertSame(Insight::DOWN, $insight->direction);
        self::assertStringContainsString('Unusually low revenue on 2026-06-13', $insight->title['en']);
        self::assertStringStartsWith('2026-06-13', (string) $insight->where['query']['bucket']);
    }

    #[Test]
    public function a_collapse_does_not_sort_itself_to_the_bottom_of_its_own_severity(): void
    {
        $this->fortnightWithASpikeAndACollapse();

        // `InsightEngine` orders by `-weight` within a severity, so a weight is the size of the
        // effect and never its sign: every other detector passes an absolute figure for exactly
        // this reason. A collapse carrying −7.45 marks itself urgent and then sorts behind every
        // other urgent finding on the page, which undoes the choice made two tests above. While
        // the one card shown was always the highest signed score this could only happen on a
        // period whose anomalies were all falls; now it is the ordinary case.
        self::assertSame(7.45, $this->detect('2026-06-01', '2026-06-14')[0]->weight);
    }

    #[Test]
    public function the_figures_say_which_direction_the_finding_is_in(): void
    {
        $this->fortnightWithASpikeAndACollapse();

        // The title says it in prose and the direction tints the card, but a reader comparing
        // two findings, or an export, needs it as a value rather than as a sentence to parse.
        self::assertSame(Anomaly::LOW, $this->detect('2026-06-01', '2026-06-14')[0]->figures['direction']);
    }

    #[Test]
    public function the_method_sentence_says_whether_a_season_was_removed(): void
    {
        $this->fortnightWithASpikeAndACollapse();

        $method = $this->detect('2026-06-01', '2026-06-14')[0]->method;

        self::assertNotNull($method);
        // A fortnight has two observations at each weekday and the stated minimum is three, so
        // this finding was judged against the median of the whole fortnight rather than
        // against other Saturdays. The card says which, because the two mean different things.
        self::assertStringContainsString('3 ', $method['en']);
        self::assertStringContainsString('not removed', $method['en']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $method['ar']);
    }

    #[Test]
    public function the_method_sentence_does_not_blame_a_short_count_when_the_count_is_not_short(): void
    {
        // Three weeks to the day, so every weekday carries exactly the stated minimum of three
        // observations and the count is not the reason. The season is still not removed: two of
        // the three Wednesdays took 1,400.000 and the third took 1,000.000, so the position's own
        // observations disagree about the offset by more than the positions differ from one
        // another and `seasonIsAgreedOn()` declines to call it a season. The sentence under the
        // card must say that, because "there are fewer than 3 observations at each position" is
        // now a false statement about this series and the reader would check it and find three.
        foreach (range(1, 21) as $day) {
            $date = sprintf('2026-06-%02d', $day);

            $this->order($date, in_array($day, [3, 5, 10], true) ? '1400.000' : '1000.000');
        }

        $method = $this->detect('2026-06-01', '2026-06-21')[0]->method;

        self::assertNotNull($method);
        self::assertStringContainsString('not removed', $method['en']);
        self::assertStringContainsString('do not agree on a season', $method['en']);
        self::assertStringNotContainsString('fewer than', $method['en']);
        self::assertStringContainsString('لا تتفق على موسم', $method['ar']);
        self::assertStringNotContainsString('لا يتوفّر', $method['ar']);
    }

    // -------------------------------------------------------------- fixtures

    /** Twelve ordinary days of 1,000.000, one at 1,400.000 and one at 200.000. */
    private function fortnightWithASpikeAndACollapse(): void
    {
        foreach (range(1, 14) as $day) {
            $date = sprintf('2026-06-%02d', $day);

            $this->order($date, match ($day) {
                5 => '1400.000',
                13 => '200.000',
                default => '1000.000',
            });
        }
    }

    /** @return list<Insight> */
    private function detect(string $start, string $end): array
    {
        $found = $this->detector($start, $end);

        self::assertIsArray($found, 'The detector reported unavailable: '.json_encode($found));

        return $found;
    }

    /** The detector's own answer, whichever of the two kinds it is. */
    private function detector(string $start, string $end): array|Unavailable
    {
        $user = $this->userWithEverything([$this->alpha->id]);
        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->alpha->id]),
            DateRange::of($start, $end),
            'KWD',
        );

        return app(AnomalousPeriod::class)->detect($context, $user);
    }

    private function order(string $date, string $net): void
    {
        static $n = 0;
        $n++;

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9000 + $n,
            'company_id' => $this->alpha->id,
            'name' => 'SO/'.(9000 + $n),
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

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 90000 + $n,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->alpha->id,
            'product_id' => $this->product->id,
            'product_odoo_id' => $this->product->odoo_id,
            'name' => $this->product->name,
            'product_uom_qty' => '1',
            'qty_delivered' => '1',
            'qty_invoiced' => '1',
            'price_unit' => $net,
            'discount' => '0',
            'price_subtotal' => $net,
            'price_tax' => '0',
            'price_total' => $net,
            'purchase_price' => '3.000',
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }
}
