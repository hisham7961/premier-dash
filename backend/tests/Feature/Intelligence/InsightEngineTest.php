<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\InsightEngine;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\Company;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The insight engine, against figures worked out by hand.
 *
 * Every expected number below is calculable on paper from the orders the test writes, which is
 * the only way an insight engine can be trusted: if the arithmetic is only checkable by running
 * the code that produced it, the test proves the code is consistent, not that it is right.
 *
 * The distinction the whole suite turns on is the one the brief draws between **nothing found**
 * and **not looked at**. An empty insight list on a screen reads as reassurance, so a detector
 * that cannot run has to say so, and several of these tests check exactly that sentence.
 */
final class InsightEngineTest extends TestCase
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
            'odoo_id' => 911,
            'company_id' => null,
            'name' => 'Saline 500ml',
            'default_code' => 'SKU-911',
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

    private function engine(): InsightEngine
    {
        return app(InsightEngine::class);
    }

    /**
     * No figure that bidi would reorder may sit in Arabic prose without an isolate.
     *
     * Two forms paint wrongly and both are checked. A percentage is digits followed by a sign,
     * and in right-to-left prose the sign migrates to the other end. An ISO date is three runs
     * of digits joined by hyphens, and bidi reorders the runs: 2025-12-29 renders as 29-12-2025,
     * which is a readable date and the wrong one.
     *
     * The check is by subtraction — everything between an opening isolate and its close is
     * removed, and then neither form may remain — so it holds for a figure written anywhere in
     * the sentence and for call sites that do not exist yet. A bare count is deliberately
     * allowed: a lone run of digits between Arabic words is not reordered, and demanding an
     * isolate around every integer would be noise rather than correctness.
     */
    private function assertArabicFiguresAreIsolated(string $arabic, string $where): void
    {
        $outside = preg_replace('/[\x{2066}\x{2068}][^\x{2069}]*\x{2069}/u', '', $arabic);

        self::assertStringNotContainsString(
            '%',
            (string) $outside,
            "A per-cent sign outside an isolate in {$where}: {$arabic}",
        );

        self::assertDoesNotMatchRegularExpression(
            '/\d+-\d+-\d+/',
            (string) $outside,
            "A date outside an isolate in {$where}: {$arabic}",
        );

        self::assertSame(
            substr_count($arabic, "\u{2066}") + substr_count($arabic, "\u{2068}"),
            substr_count($arabic, "\u{2069}"),
            "An isolate is opened and not closed in {$where}: {$arabic}",
        );
    }

    private function owner(array $permissions = []): User
    {
        return $permissions === []
            ? $this->userWithEverything([$this->alpha->id])
            : $this->userWith($permissions, [$this->alpha->id]);
    }

    private function context(User $user, string $start, string $end): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($user),
            DateRange::of($start, $end),
            'KWD',
            false,
        );
    }

    /** One order, dated, with a cost so margin is readable. */
    private function order(string $date, string $net, string $customer = 'Gulf Trading', int $partner = 501, string $cost = '3.000'): void
    {
        static $n = 0;
        $n++;

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7000 + $n,
            'company_id' => $this->alpha->id,
            'name' => 'SO/'.(7000 + $n),
            'partner_odoo_id' => $partner,
            'commercial_partner_odoo_id' => $partner,
            'partner_name' => $customer,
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
            'odoo_id' => 80000 + $n,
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
            'purchase_price' => $cost,
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }

    private function synced(string $when = '-10 minutes'): void
    {
        SyncCheckpoint::query()->updateOrCreate(
            ['odoo_connection_id' => $this->connectionId, 'company_id' => $this->alpha->id, 'step_key' => 'sale.order'],
            ['model' => 'sale.order', 'last_success_at' => now()->modify($when)],
        );
    }

    /** @param array{insights: list<Insight>, unavailable: array<string, Unavailable>, withheld: list<string>, ran: list<string>} $found */
    private function kinds(array $found): array
    {
        return array_map(static fn (Insight $i): string => $i->kind, $found['insights']);
    }

    private function only(array $found, string $kind): Insight
    {
        foreach ($found['insights'] as $insight) {
            if ($insight->kind === $kind) {
                return $insight;
            }
        }

        $this->fail('No '.$kind.' insight. Found: '.implode(', ', $this->kinds($found))
            .'. Unavailable: '.implode(', ', array_keys($found['unavailable'])));
    }

    // ─── Revenue, by hand ─────────────────────────────────────────────────────────────────

    #[Test]
    public function a_fall_in_revenue_is_reported_with_both_totals(): void
    {
        $this->synced();

        // Previous period: 1–10 June, 1,000.000. This period: 11–20 June, 700.000.
        // A fall of 300 on 1,000 is 30.0%.
        $this->order('2026-06-03', '600.000');
        $this->order('2026-06-07', '400.000');
        $this->order('2026-06-14', '700.000');

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);
        $insight = $this->only($found, 'revenue_shift');

        $this->assertSame(Insight::URGENT, $insight->severity);
        $this->assertSame(Insight::DOWN, $insight->direction);
        // Figures carry their unit, and their thousands: evidence a reader has to interpret,
        // or count the digits of, is weaker evidence.
        $this->assertSame('700.000 KWD', $insight->figures['current']);
        $this->assertSame('1,000.000 KWD', $insight->figures['previous']);
        $this->assertSame('30.0%', $insight->figures['change_percent']);
        $this->assertStringContainsString('30.0%', $insight->title['en']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $insight->title['ar']);

        // A structured figure stays a clean string — a typed client reads it, and nothing
        // invisible should travel in a field somebody might compare or export.
        foreach ($insight->figures as $figure) {
            $this->assertSame($figure, preg_replace('/[\x{2066}-\x{2069}]/u', '', (string) $figure));
        }
    }

    #[Test]
    public function a_figure_inside_an_arabic_sentence_is_isolated(): void
    {
        $this->synced();

        $this->order('2026-06-03', '1000.000');
        $this->order('2026-06-14', '700.000');

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);
        $insight = $this->only($found, 'revenue_shift');

        // Arabic prose runs right to left and "1,000.000 KWD" runs left to right. Without an
        // isolate the bidirectional algorithm reorders the two runs and the sentence renders
        // as "KWD 1,000.000" — the code at the wrong end, which reads as a different
        // convention and looks like a defect. U+2066 opens the isolate, U+2069 closes it.
        $this->assertStringContainsString("\u{2066}1,000.000 KWD\u{2069}", $insight->body['ar']);
        $this->assertStringContainsString("\u{2066}700.000 KWD\u{2069}", $insight->body['ar']);

        // Every opened isolate is closed, in both languages: an unbalanced one leaks into the
        // rest of the paragraph.
        foreach (['en', 'ar'] as $locale) {
            $this->assertSame(
                substr_count($insight->body[$locale], "\u{2066}"),
                substr_count($insight->body[$locale], "\u{2069}"),
            );
        }
    }

    #[Test]
    public function no_percentage_or_date_lands_outside_an_isolate_in_arabic_prose(): void
    {
        $this->synced();

        // Two branches of one customer and a third customer, over a period that also fell
        // against the one before it — so this one scenario fires more than one detector and
        // the property is asserted across whatever comes back rather than against one card.
        $this->order('2026-06-02', '4000.000');
        $this->order('2026-06-12', '300.000', 'Gulf Trading — Salmiya', 501);
        $this->order('2026-06-13', '300.000', 'Gulf Trading — Jahra', 501);
        $this->order('2026-06-14', '400.000', 'Desert Supplies', 777);

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);

        self::assertNotEmpty(
            $found['insights'],
            'This scenario is meant to produce something to inspect. Found: '
            .implode(', ', $this->kinds($found)),
        );

        foreach ($found['insights'] as $insight) {
            foreach (['title', 'body', 'method'] as $part) {
                $this->assertArabicFiguresAreIsolated($insight->{$part}['ar'] ?? '', $insight->kind.'.'.$part);
            }
        }
    }

    #[Test]
    public function a_rise_is_reported_too_and_is_not_urgent(): void
    {
        $this->synced();

        // 500 → 800 is a rise of 60.0%.
        $this->order('2026-06-05', '500.000');
        $this->order('2026-06-15', '800.000');

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);
        $insight = $this->only($found, 'revenue_shift');

        $this->assertSame(Insight::NOTABLE, $insight->severity);
        $this->assertSame(Insight::UP, $insight->direction);
        $this->assertSame('60.0%', $insight->figures['change_percent']);
    }

    #[Test]
    public function a_change_below_the_threshold_is_not_reported_at_all(): void
    {
        $this->synced();

        // 1,000 → 1,050 is 5%, below the 10% line.
        $this->order('2026-06-05', '1000.000');
        $this->order('2026-06-15', '1050.000');

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);

        $this->assertNotContains('revenue_shift', $this->kinds($found));
        // And it ran: this is "nothing found", not "not checked".
        $this->assertContains('revenue_shift', $found['ran']);
        $this->assertArrayNotHasKey('revenue_shift', $found['unavailable']);
    }

    #[Test]
    public function a_period_after_no_sales_at_all_states_the_figure_and_not_a_multiple(): void
    {
        $this->synced();

        // Nothing in the previous period. There is no percentage to state.
        $this->order('2026-06-15', '800.000');

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);

        $this->assertNotContains('revenue_shift', $this->kinds($found));

        // And nothing else claims a change either: a change against nothing is not a change.
        foreach ($found['insights'] as $insight) {
            $this->assertArrayNotHasKey('change_percent', $insight->figures);
        }
    }

    // ─── Margin, in points ────────────────────────────────────────────────────────────────

    #[Test]
    public function margin_is_compared_in_points_and_recalculated_from_totals(): void
    {
        $this->synced();

        // Previous: sells 1,000 at cost 3.000 → margin (1000-3)/1000 = 99.7%.
        // This period: sells 100 at cost 50.000 → margin (100-50)/100 = 50.0%.
        // A fall of 49.7 points.
        $this->order('2026-06-05', '1000.000', cost: '3.000');
        $this->order('2026-06-15', '100.000', cost: '50.000');

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);
        $insight = $this->only($found, 'margin_compression');

        $this->assertSame(Insight::URGENT, $insight->severity);
        $this->assertSame('50.0%', $insight->figures['current_percent']);
        $this->assertSame('99.7%', $insight->figures['previous_percent']);
        $this->assertSame('-49.7', $insight->figures['points']);
        $this->assertStringContainsString('points', $insight->title['en']);
    }

    #[Test]
    public function the_margin_insight_names_which_of_the_two_margins_moved(): void
    {
        $this->synced();

        $this->order('2026-06-05', '1000.000', cost: '3.000');
        $this->order('2026-06-15', '100.000', cost: '50.000');

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);
        $insight = $this->only($found, 'margin_compression');

        // This detector reads `margin_percent`, which is the BI engine's margin â revenue and
        // cost on confirmed sales lines. The dashboard's own margin is the ledger's, and the two
        // legitimately differ (docs/v2/PROFIT.md). The title has to say which one moved, because
        // the title is what a push notification carries: a reader who is told "gross margin fell"
        // and then finds the dashboard's margin unchanged has been given two figures under one
        // name, which is the defect MET-02 was about.
        $this->assertStringContainsString('(orders)', $insight->title['en']);
        $this->assertStringContainsString("\u{0623}\u{0648}\u{0627}\u{0645}\u{0631} \u{0627}\u{0644}\u{0628}\u{064a}\u{0639}", $insight->title['ar']);

        // And the method block says it in full, in both languages.
        $this->assertStringContainsString('confirmed sales lines', $insight->method['en']);
        $this->assertStringContainsString("\u{0633}\u{0637}\u{0648}\u{0631} \u{0627}\u{0644}\u{0645}\u{0628}\u{064a}\u{0639}\u{0627}\u{062a}", $insight->method['ar']);
    }

    #[Test]
    public function a_reader_who_may_not_see_margin_is_not_told_what_it_is(): void
    {
        $this->synced();
        $this->order('2026-06-05', '1000.000', cost: '3.000');
        $this->order('2026-06-15', '100.000', cost: '50.000');

        $user = $this->owner([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW]);
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);

        $this->assertContains('margin_compression', $found['withheld']);
        $this->assertNotContains('margin_compression', $this->kinds($found));
        $this->assertNotContains('margin_compression', $found['ran']);

        // Nothing about margin reached this reader by any route.
        $this->assertStringNotContainsString('margin', json_encode(array_map(
            static fn (Insight $i): array => $i->jsonSerialize(),
            $found['insights'],
        )));
    }

    /**
     * The same rule for §27's subscription key, which the three recurring-revenue cards moved onto.
     *
     * They sat on the broad `sales.view` because `sales.view_subscriptions` did not exist when they
     * were written, and the report and the metrics behind the same figures had already moved. A key
     * that withholds the subscription report while the home screen announces the same monthly
     * recurring revenue in a card withholds nothing, so this asserts the engine withholds all three
     * from a reader who reads sales without the subscription grant — and that the grant is what
     * brings them back, rather than their absence being some other state of the business.
     */
    #[Test]
    public function a_reader_without_the_subscription_grant_is_told_nothing_of_the_recurring_book(): void
    {
        $this->synced();

        $keys = ['recurring_revenue_shift', 'upcoming_renewals', 'churn_rising'];

        $without = $this->owner([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW]);
        $found = $this->engine()->detect($this->context($without, '2026-06-11', '2026-06-20'), $without);

        foreach ($keys as $key) {
            $this->assertContains($key, $found['withheld'], $key.' was not withheld');
            $this->assertNotContains($key, $this->kinds($found));
            $this->assertNotContains($key, $found['ran'], $key.' was computed for a reader who may not have it');
        }

        // And with the grant the engine runs them, so the three above are a permission decision and
        // not three detectors that never run in this fixture.
        $with = $this->owner([
            Permissions::DASHBOARD_VIEW,
            Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_SUBSCRIPTIONS,
        ]);
        $ran = $this->engine()->detect($this->context($with, '2026-06-11', '2026-06-20'), $with);

        foreach ($keys as $key) {
            $this->assertNotContains($key, $ran['withheld'], $key.' is still withheld from a reader holding the grant');
            $this->assertContains($key, $ran['ran'], $key.' did not run even with the grant');
        }
    }

    // ─── Concentration, grouped by buying entity ──────────────────────────────────────────

    #[Test]
    public function one_customer_in_two_branches_counts_once(): void
    {
        $this->synced();

        // 600 from two branches of the same commercial partner, 400 from another customer.
        // 600 of 1,000 is 60.0% — reportable only if the branches are treated as one.
        $this->order('2026-06-12', '300.000', 'Gulf Trading — Salmiya', 501);
        $this->order('2026-06-13', '300.000', 'Gulf Trading — Jahra', 501);
        $this->order('2026-06-14', '400.000', 'Desert Supplies', 777);

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);
        $insight = $this->only($found, 'customer_concentration');

        $this->assertSame('60.0%', $insight->figures['share_percent']);
        $this->assertSame(Insight::URGENT, $insight->severity);
    }

    #[Test]
    public function an_evenly_spread_period_reports_no_concentration(): void
    {
        $this->synced();

        // Five customers at 200 each: 20% apiece, below the 25% line.
        foreach ([501, 502, 503, 504, 505] as $i => $partner) {
            $this->order('2026-06-1'.($i + 2), '200.000', 'Customer '.$partner, $partner);
        }

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);

        $this->assertNotContains('customer_concentration', $this->kinds($found));
        $this->assertContains('customer_concentration', $found['ran']);
    }

    // ─── Nothing found, versus not looked at ──────────────────────────────────────────────

    #[Test]
    public function too_little_history_for_an_anomaly_scan_says_so_rather_than_nothing(): void
    {
        $this->synced();

        // Three days of sales. The scan needs eight buckets.
        $this->order('2026-06-12', '100.000');
        $this->order('2026-06-13', '100.000');
        $this->order('2026-06-14', '900.000');

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);

        $this->assertArrayHasKey('anomalous_period', $found['unavailable']);
        $why = $found['unavailable']['anomalous_period'];
        $this->assertSame(Unavailable::TOO_LITTLE_HISTORY, $why->reason);
        $this->assertSame(8, $why->needs);
        $this->assertSame(3, $why->has);
        $this->assertStringContainsString('Not enough history', $why->said['en']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $why->said['ar']);

        // Eight of what. The English sentence names the unit, so the Arabic one does too:
        // "8 are needed" on its own leaves the reader to guess at the bucket.
        $this->assertStringContainsString('day buckets with sales', $why->said['en']);
        $this->assertStringContainsString('يوم', $why->said['ar']);
        $this->assertStringContainsString('مبيعات', $why->said['ar']);
    }

    #[Test]
    public function an_unusual_day_is_found_once_there_is_enough_history(): void
    {
        $this->synced();

        // Ten quiet days and one that is nine times the rest.
        foreach (range(1, 10) as $day) {
            $this->order(sprintf('2026-06-%02d', $day), '100.000');
        }
        $this->order('2026-06-11', '900.000');

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-01', '2026-06-11'), $user);
        $insight = $this->only($found, 'anomalous_period');

        // A date, not a timestamp: the card is read by a person and the key travels in the link.
        $this->assertSame('2026-06-11', $insight->figures['bucket']);
        $this->assertStringStartsWith('2026-06-11', (string) $insight->where['query']['bucket']);
        $this->assertStringContainsString('2026-06-11', $insight->title['en']);
        $this->assertSame(Insight::UP, $insight->direction);
        $this->assertStringContainsString('Z-score', $insight->method['en']);
    }

    // ─── Freshness decides what the rest is worth ─────────────────────────────────────────

    #[Test]
    public function nothing_synchronised_is_reported_as_empty_and_not_as_zero(): void
    {
        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);
        $insight = $this->only($found, 'stale_data');

        $this->assertSame(Insight::URGENT, $insight->severity);
        $this->assertStringContainsString('empty rather than zero', $insight->body['en']);
        // And it sorts first, because it decides what every other figure means.
        $this->assertSame('stale_data', $this->kinds($found)[0]);
    }

    #[Test]
    public function a_day_old_mirror_is_reported_with_the_time_of_the_last_read(): void
    {
        $this->synced('-50 hours');
        $this->order('2026-06-15', '800.000');

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);
        $insight = $this->only($found, 'stale_data');

        $this->assertSame(50, $insight->figures['hours']);
        $this->assertStringContainsString('2 days old', $insight->title['en']);
        $this->assertSame('sale.order', $insight->figures['dataset']);
    }

    #[Test]
    public function a_fresh_mirror_produces_no_freshness_insight(): void
    {
        $this->synced('-10 minutes');

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);

        $this->assertNotContains('stale_data', $this->kinds($found));
    }

    /**
     * The shape the real synchroniser actually writes.
     *
     * `odoo:sync` runs per connection, so almost every checkpoint carries no company at all —
     * on the demo mirror, all 28 of them. A detector that scoped on the company list alone
     * matched none of those rows and announced "no data has been synchronised yet" over a
     * mirror that had just read 24 datasets. The fixtures above all named a company, so the
     * suite agreed with it. This test writes what the synchroniser writes.
     */
    #[Test]
    public function a_connection_level_checkpoint_counts_as_synchronised(): void
    {
        SyncCheckpoint::query()->updateOrCreate(
            ['odoo_connection_id' => $this->connectionId, 'company_id' => null, 'step_key' => 'sale.order'],
            ['model' => 'sale.order', 'last_success_at' => now()->modify('-10 minutes')],
        );

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);

        $this->assertNotContains('stale_data', $this->kinds($found));
    }

    #[Test]
    public function a_stale_connection_level_checkpoint_is_still_reported(): void
    {
        SyncCheckpoint::query()->updateOrCreate(
            ['odoo_connection_id' => $this->connectionId, 'company_id' => null, 'step_key' => 'sale.order'],
            ['model' => 'sale.order', 'last_success_at' => now()->modify('-50 hours')],
        );

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);
        $insight = $this->only($found, 'stale_data');

        $this->assertSame(50, $insight->figures['hours']);
        $this->assertSame('sale.order', $insight->figures['dataset']);
    }

    // ─── Order and shape ──────────────────────────────────────────────────────────────────

    #[Test]
    public function urgent_findings_sort_before_notable_ones(): void
    {
        $this->synced();

        // A rise in revenue (notable) and a fall in margin (urgent) in one period.
        $this->order('2026-06-05', '500.000', cost: '3.000');
        $this->order('2026-06-15', '800.000', cost: '400.000');

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);

        $ranks = array_map(static fn (Insight $i): int => $i->rank(), $found['insights']);
        $sorted = $ranks;
        sort($sorted);

        $this->assertSame($sorted, $ranks, 'severities are out of order: '.implode(', ', $this->kinds($found)));
        $this->assertSame(Insight::URGENT, $found['insights'][0]->severity);
        $this->assertSame(Insight::NOTABLE, $this->only($found, 'revenue_shift')->severity);

        // Within one severity, the bigger effect first.
        $urgent = array_values(array_filter(
            $found['insights'],
            static fn (Insight $i): bool => $i->severity === Insight::URGENT,
        ));

        for ($i = 1; $i < count($urgent); $i++) {
            $this->assertGreaterThanOrEqual($urgent[$i]->weight, $urgent[$i - 1]->weight);
        }
    }

    #[Test]
    public function every_insight_carries_its_figures_and_its_method_in_both_languages(): void
    {
        $this->synced('-50 hours');
        $this->order('2026-06-05', '1000.000', cost: '3.000');
        $this->order('2026-06-15', '100.000', cost: '50.000');

        $user = $this->owner();
        $found = $this->engine()->detect($this->context($user, '2026-06-11', '2026-06-20'), $user);

        $this->assertNotSame([], $found['insights']);

        foreach ($found['insights'] as $insight) {
            $this->assertContains($insight->severity, Insight::SEVERITIES, $insight->kind);
            $this->assertNotSame('', $insight->title['en'], $insight->kind);
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $insight->title['ar'], $insight->kind);
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $insight->body['ar'], $insight->kind);
            $this->assertNotNull($insight->method, $insight->kind);
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $insight->method['ar'], $insight->kind);
            $this->assertNotSame([], $insight->figures, $insight->kind);
            $this->assertSame([$this->alpha->id], $insight->companyIds, $insight->kind);
        }
    }

    #[Test]
    public function the_same_data_produces_the_same_findings_in_the_same_order(): void
    {
        $this->synced('-50 hours');
        $this->order('2026-06-05', '1000.000', cost: '3.000');
        $this->order('2026-06-15', '100.000', cost: '50.000');

        $user = $this->owner();
        $context = $this->context($user, '2026-06-11', '2026-06-20');

        $first = $this->engine()->detect($context, $user);
        $second = $this->engine()->detect($context, $user);

        $this->assertSame($this->kinds($first), $this->kinds($second));
        $this->assertSame(
            json_encode(array_map(static fn (Insight $i): array => $i->jsonSerialize(), $first['insights'])),
            json_encode(array_map(static fn (Insight $i): array => $i->jsonSerialize(), $second['insights'])),
        );
    }
}
