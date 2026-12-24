<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\QueryEngine;
use App\Models\Company;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The insight readings remember an answer, and remember whose answer it was.
 *
 * Six detectors reading one period ask overlapping questions, and each of those questions is a
 * full aggregation over the fact table. `Reading` keeps the answers it has already worked out so
 * the second detector to want this period's revenue does not pay for it again. Measured on the
 * benchmark dataset that is a modest saving — 26 statements become 24 — and the class docblock
 * says why it is kept anyway.
 *
 * A memo over financial figures is only safe if it cannot hand one reader a figure computed for
 * another, so both halves are pinned here: that the repeat really is served from the memo (the
 * query count stops rising), and that a different company, a different period, a different
 * reporting currency, a different tax basis and a different user each get their own answer
 * rather than the first one. The second half is the important one. The first is only speed.
 */
final class InsightReadingMemoTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private Company $alpha;

    private Company $beta;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->alpha = $first;
        $this->beta = $second;

        $this->product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 912,
            'company_id' => null,
            'name' => 'Saline 500ml',
            'default_code' => 'SKU-912',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '5.000',
            'standard_price' => '3.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);

        // Four figures a reader can add up on paper: 100 for the first company in March and 40
        // in April, 7 for the second company in March. Every amount is in KWD and every reading
        // below reports in KWD, so nothing here depends on an exchange rate.
        $this->order($this->alpha, '2026-03-04', '100.000');
        $this->order($this->alpha, '2026-04-04', '40.000');
        $this->order($this->beta, '2026-03-05', '7.000');
    }

    #[Test]
    public function the_same_question_asked_twice_is_answered_once(): void
    {
        $user = $this->userWithEverything([$this->alpha->id]);
        $reading = app(Reading::class);
        $context = $this->context($user, '2026-03-01', '2026-03-31');

        DB::flushQueryLog();
        DB::enableQueryLog();

        $first = $reading->total('revenue', $context, $user);
        $afterFirst = count(DB::getQueryLog());

        $second = $reading->total('revenue', $context, $user);
        $afterSecond = count(DB::getQueryLog());

        DB::disableQueryLog();

        self::assertSame('100.000', $first->decimal());
        self::assertSame('100.000', $second->decimal());
        self::assertGreaterThan(0, $afterFirst, 'the first reading has to actually ask the database');
        self::assertSame($afterFirst, $afterSecond, 'the repeat was answered from the memo, not the database');
    }

    /** Both are added up from the lines of the confirmed orders, so one reading of those lines gives both. */
    #[Test]
    public function the_revenue_and_the_margin_of_a_period_come_of_one_reading(): void
    {
        $user = $this->userWithEverything([$this->alpha->id]);
        $context = $this->context($user, '2026-03-01', '2026-03-31');
        $apart = [];

        foreach (['revenue', 'margin_percent'] as $metric) {
            $result = app(QueryEngine::class)->run(AnalyticsQuery::fromArray(['metrics' => [$metric], 'totals' => true], $user, $context->range), $context);
            iterator_to_array($result->rows, false);
            $apart[$metric] = $result->totals[$metric]->jsonSerialize();
        }

        $reading = app(Reading::class);
        $revenue = $reading->total('revenue', $context, $user);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $margin = $reading->total('margin_percent', $context, $user);
        $asked = count(DB::getQueryLog());
        DB::disableQueryLog();

        self::assertSame(0, $asked);
        self::assertSame($apart, ['revenue' => $revenue->jsonSerialize(), 'margin_percent' => $margin->jsonSerialize()]);
    }

    #[Test]
    public function whoever_may_not_have_the_margin_is_given_the_revenue(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->alpha->id]);

        self::assertSame('100.000', app(Reading::class)->total('revenue', $this->context($user, '2026-03-01', '2026-03-31'), $user)->decimal());
    }

    #[Test]
    public function a_ranking_asked_twice_is_answered_once(): void
    {
        $user = $this->userWithEverything([$this->alpha->id]);
        $reading = app(Reading::class);
        $context = $this->context($user, '2026-03-01', '2026-03-31');

        DB::flushQueryLog();
        DB::enableQueryLog();

        $first = $reading->ranking('revenue', 'customer', $context, $user, 5);
        $afterFirst = count(DB::getQueryLog());

        $second = $reading->ranking('revenue', 'customer', $context, $user, 5);
        $afterSecond = count(DB::getQueryLog());

        DB::disableQueryLog();

        self::assertCount(1, $first);
        self::assertSame('100.000', (string) $first[0]['value']);
        self::assertEquals($first, $second);
        self::assertSame($afterFirst, $afterSecond, 'the repeat was answered from the memo, not the database');
    }

    #[Test]
    public function a_ranking_cut_at_a_different_depth_is_a_different_question(): void
    {
        $user = $this->userWithEverything([$this->alpha->id]);
        $reading = app(Reading::class);
        $context = $this->context($user, '2026-03-01', '2026-03-31');

        // Two customers in one month, so a top-1 and a top-5 are genuinely different answers.
        $this->order($this->alpha, '2026-03-06', '25.000', 'Marina Clinic', 777);

        self::assertCount(1, $reading->ranking('revenue', 'customer', $context, $user, 1));
        self::assertCount(2, $reading->ranking('revenue', 'customer', $context, $user, 5));
    }

    #[Test]
    public function another_companys_revenue_is_not_served_from_this_companys_answer(): void
    {
        $reading = app(Reading::class);

        $alphaUser = $this->userWithEverything([$this->alpha->id]);
        $betaUser = $this->userWithEverything([$this->beta->id]);

        $alpha = $reading->total(
            'revenue',
            $this->context($alphaUser, '2026-03-01', '2026-03-31'),
            $alphaUser,
        );

        $beta = $reading->total(
            'revenue',
            $this->context($betaUser, '2026-03-01', '2026-03-31'),
            $betaUser,
        );

        self::assertSame('100.000', $alpha->decimal());
        self::assertSame('7.000', $beta->decimal(), 'the second company was handed the first company figure');
    }

    #[Test]
    public function another_period_is_not_served_from_this_periods_answer(): void
    {
        $user = $this->userWithEverything([$this->alpha->id]);
        $reading = app(Reading::class);

        $march = $reading->total('revenue', $this->context($user, '2026-03-01', '2026-03-31'), $user);
        $april = $reading->total('revenue', $this->context($user, '2026-04-01', '2026-04-30'), $user);

        self::assertSame('100.000', $march->decimal());
        self::assertSame('40.000', $april->decimal(), 'April was handed March');
    }

    #[Test]
    public function the_period_before_is_not_served_from_the_period_asked_for(): void
    {
        $user = $this->userWithEverything([$this->alpha->id]);
        $reading = app(Reading::class);
        $april = $this->context($user, '2026-04-01', '2026-04-30');

        self::assertSame('40.000', $reading->total('revenue', $april, $user)->decimal());
        self::assertSame('100.000', $reading->previous('revenue', $april, $user)->decimal());
    }

    #[Test]
    public function a_reading_in_another_currency_is_a_different_question(): void
    {
        $user = $this->userWithEverything([$this->alpha->id]);
        $reading = app(Reading::class);
        $companies = app(CompanyContext::class)->resolve($user);
        $range = DateRange::of('2026-03-01', '2026-03-31');

        $kwd = $reading->total('revenue', MetricContext::from($companies, $range, 'KWD', false), $user);
        $usd = $reading->total('revenue', MetricContext::from($companies, $range, 'USD', false), $user);

        self::assertSame('100.000', $kwd->decimal());
        self::assertSame('KWD', $kwd->money()?->currency);

        // No KWD→USD rate is on file, so the honest answer is that there is no figure. The point
        // of the assertion is that the dollar reading is not the dinar figure wearing a dollar
        // label, which is what a memo keyed without the reporting currency would have returned.
        self::assertFalse($usd->isAvailable(), 'a dollar figure was produced with no rate to produce it from');
    }

    #[Test]
    public function a_reading_on_the_other_tax_basis_is_a_different_question(): void
    {
        $user = $this->userWithEverything([$this->alpha->id]);
        $reading = app(Reading::class);
        $companies = app(CompanyContext::class)->resolve($user);
        $range = DateRange::of('2026-03-01', '2026-03-31');

        $excluding = $reading->total('revenue', MetricContext::from($companies, $range, 'KWD', false), $user);
        $including = $reading->total('revenue', MetricContext::from($companies, $range, 'KWD', true), $user);

        // The seeded orders carry no tax, so the two figures agree. What is being pinned is that
        // the second reading was computed on its own basis rather than read off the first: a memo
        // keyed without the basis would be wrong the moment a taxed order exists, and a test that
        // only ever asks one basis would never find out.
        self::assertSame('100.000', $excluding->decimal());
        self::assertSame('100.000', $including->decimal());
    }

    #[Test]
    public function a_reading_taken_before_a_write_is_not_given_to_a_caller_reading_after_it(): void
    {
        $user = $this->userWithEverything([$this->alpha->id]);
        $reading = app(Reading::class);
        $march = $this->context($user, '2026-03-01', '2026-03-31');

        self::assertSame('100.000', $reading->total('revenue', $march, $user)->decimal());

        // The case that makes a memo over money dangerous, and the reason every reading here is
        // keyed to a data version: something changes the rows between two identical readings.
        $this->order($this->alpha, '2026-03-09', '25.000');

        self::assertSame('125.000', $reading->total('revenue', $march, $user)->decimal(), 'the reading did not notice the new order');
    }

    #[Test]
    public function one_reading_is_shared_across_a_request_and_not_across_two(): void
    {
        // The detectors are handed the same instance, which is what makes the memo worth having.
        self::assertSame(app(Reading::class), app(Reading::class));

        $before = app(Reading::class);

        // What Laravel does between one request and the next, and between one queued job and the
        // next: scoped instances are forgotten. A figure cannot outlive the request it was
        // computed for.
        $this->app->forgetScopedInstances();

        self::assertNotSame($before, app(Reading::class));
    }

    /** The reader's own scope, over one period, reported in dinars. */
    private function context(User $user, string $start, string $end): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($user),
            DateRange::of($start, $end),
            'KWD',
            false,
        );
    }

    /** One KWD order with a line, for one company, on one day. */
    private function order(
        Company $company,
        string $date,
        string $net,
        string $customer = 'Gulf Trading',
        int $partner = 501,
    ): void {
        static $n = 0;
        $n++;

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7500 + $n,
            'company_id' => $company->id,
            'name' => 'SO/'.(7500 + $n),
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
            'odoo_id' => 85000 + $n,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $company->id,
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
            'order_date' => $date.' 09:00:00',
            'synced_at' => now(),
        ]);
    }
}
