<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ResultRow;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * How far back the engine is allowed to draw a line.
 *
 * Filling the time axis is what turns "no rows in that month" into a point on a chart, and for a
 * money or count metric that point was `0.000` wearing every mark of a measurement. Over a window
 * older than the imported history that is a fabricated figure. The damage is not cosmetic: the
 * Outlook screen fits a projection on exactly this series, so a year nobody has read was being
 * fitted as a year of no trade, and the return to normal trading drawn as growth.
 *
 * The rule, and both halves of it matter equally:
 *
 *   - A bucket containing time the mirror never read has no figure. `before_coverage`, not zero.
 *   - A bucket wholly inside the imported history with nothing in it IS zero. A week the business
 *     did not trade is a measurement, and refusing it would be the same lie pointing the other way.
 *
 * The evidence is the backfill checkpoint. `backfill_complete` means the step has walked as far
 * back as Odoo goes; while it is still walking, `backfill_oldest_date` records where it has got to.
 */
final class CoverageHorizonTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $kuwait;

    private int $emirates;

    private User $user;

    private int $productId;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->kuwait = $first->id;
        $this->emirates = $second->id;

        $this->user = $this->userWithEverything([$this->kuwait, $this->emirates]);
        $this->engine = app(QueryEngine::class);

        $this->productId = Product::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 601, 'company_id' => null,
            'name' => 'Dates 1kg', 'default_code' => 'DAT-1K', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '100.000',
            'standard_price' => '60.000', 'currency_code' => 'KWD', 'active' => true,
            'synced_at' => now(),
        ])->id;

        // One order a month from March to June 2026, so the months on either side are empty and
        // the horizon decides what each of them means.
        foreach (['03', '04', '05', '06'] as $i => $month) {
            $this->order(3100 + $i, $this->kuwait, '100.000', "2026-{$month}-10 09:00:00");
        }
    }

    // ─── The horizon itself ───────────────────────────────────────────────────────────────

    #[Test]
    public function an_unfinished_backfill_reports_the_month_it_has_reached(): void
    {
        $this->checkpoint('sales_orders', 'sale.order', complete: false, oldest: '2026-03-01');

        $limit = HistoricalCoverage::importedFrom(['sales_orders'], $this->context());

        self::assertNotNull($limit);
        self::assertSame('2026-03-01', $limit->toDateString());
    }

    #[Test]
    public function the_horizon_is_the_start_of_that_day_in_business_time(): void
    {
        // Not merely the right date — the right instant. The application timezone is UTC, so
        // parsing '2026-03-01' without saying otherwise gives 03:00 in Kuwait, and the bucket
        // cursor this boundary is compared against runs in business time. Three hours is enough
        // to put the first bucket of the imported history on the wrong side of the line, so the
        // month the backfill actually reached was reported as a month nobody had read. A
        // `toDateString()` assertion cannot see that, which is why this one reads the instant.
        $this->checkpoint('sales_orders', 'sale.order', complete: false, oldest: '2026-03-01');

        $limit = HistoricalCoverage::importedFrom(['sales_orders'], $this->context());

        self::assertNotNull($limit);
        self::assertTrue(
            $limit->equalTo(CarbonImmutable::parse('2026-03-01', BusinessTime::zone())->startOfDay()),
            'The horizon was '.$limit->toIso8601String().', not the start of 1 March in business time.',
        );
    }

    #[Test]
    public function a_finished_backfill_imposes_no_limit_at_all(): void
    {
        $this->checkpoint('sales_orders', 'sale.order', complete: true, oldest: '2026-03-01');

        self::assertNull(HistoricalCoverage::importedFrom(['sales_orders'], $this->context()));
    }

    /**
     * No checkpoint is not evidence of a limit.
     *
     * Rows in the mirror are proof of a synchronisation whether or not a checkpoint survived to
     * describe it — the rule `NeverSyncedTest` already holds the engine to. A mirror nobody has
     * ever read is reported through `freshness.state`, which every analytics response carries.
     * Inventing a horizon from an absence would be the same error as inventing a zero.
     */
    #[Test]
    public function an_absent_checkpoint_is_not_turned_into_a_limit(): void
    {
        self::assertSame(0, SyncCheckpoint::query()->count());

        self::assertNull(HistoricalCoverage::importedFrom(['sales_orders'], $this->context()));
    }

    /**
     * A figure built over a join is only as deep as its shallower half.
     *
     * An invoice line is in the mirror only once the invoice step and the line step have each
     * reached that period, so the narrower of the two is what the figures can honestly claim.
     */
    #[Test]
    public function the_shallower_of_two_steps_is_the_one_that_counts(): void
    {
        $this->checkpoint('invoices', 'account.move', complete: false, oldest: '2025-01-01');
        $this->checkpoint('invoice_items', 'account.move.line', complete: false, oldest: '2026-04-01');

        $limit = HistoricalCoverage::importedFrom(['invoice_lines'], $this->context());

        self::assertNotNull($limit);
        self::assertSame('2026-04-01', $limit->toDateString());
    }

    /** A company the question is not about does not get to shorten its history. */
    #[Test]
    public function a_checkpoint_for_a_company_out_of_scope_does_not_bind_this_one(): void
    {
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'company_id' => $this->emirates,
            'model' => 'sale.order',
            'step_key' => 'sales_orders',
            'last_success_at' => now(),
            'last_attempt_at' => now(),
            'consecutive_failures' => 0,
            'backfill_complete' => false,
            'backfill_oldest_date' => '2026-05-01',
        ]);

        self::assertNull(HistoricalCoverage::importedFrom(['sales_orders'], $this->context([$this->kuwait])));

        $both = HistoricalCoverage::importedFrom(['sales_orders'], $this->context());
        self::assertNotNull($both);
        self::assertSame('2026-05-01', $both->toDateString());
    }

    // ─── What the series then says ────────────────────────────────────────────────────────

    #[Test]
    public function a_month_before_the_imported_history_is_refused_rather_than_zeroed(): void
    {
        $this->checkpoint('sales_orders', 'sale.order', complete: false, oldest: '2026-03-01');

        $rows = $this->monthlyRevenue();

        self::assertSame('2026-01-01 00:00:00', $rows[0]->bucket);
        self::assertFalse($rows[0]->metrics['revenue']->isAvailable());
        self::assertSame(Unavailable::BEFORE_COVERAGE, $rows[0]->metrics['revenue']->reason);
        self::assertNull($rows[0]->metrics['revenue']->jsonSerialize()['value']);

        self::assertSame(Unavailable::BEFORE_COVERAGE, $rows[1]->metrics['revenue']->reason);

        // And the months that were read keep their figures.
        self::assertSame('100.000', (string) $rows[2]->metrics['revenue']->decimal());
    }

    #[Test]
    public function the_refusal_says_why_in_both_languages(): void
    {
        $this->checkpoint('sales_orders', 'sale.order', complete: false, oldest: '2026-03-01');

        $payload = $this->monthlyRevenue()[0]->metrics['revenue']->jsonSerialize();

        self::assertSame('before_coverage', $payload['reason']);
        self::assertSame('The imported history does not reach back to this period.', $payload['detail']);
        self::assertSame('لا يمتد التاريخ المستورد إلى هذه الفترة.', $payload['detail_ar']);
    }

    /**
     * The other half of the rule, and the one a careless fix breaks.
     *
     * July 2026 is inside the imported history and holds no order. That is a month the business
     * did not trade, and the owner is entitled to see it as such.
     */
    #[Test]
    public function an_empty_month_inside_the_imported_history_is_a_real_zero(): void
    {
        $this->checkpoint('sales_orders', 'sale.order', complete: false, oldest: '2026-03-01');

        $rows = $this->monthlyRevenue('2026-03-01', '2026-07-31');

        self::assertCount(5, $rows);
        self::assertSame('2026-07-01 00:00:00', $rows[4]->bucket);
        self::assertTrue($rows[4]->metrics['revenue']->isAvailable());
        self::assertSame('0.000', (string) $rows[4]->metrics['revenue']->decimal());
    }

    /** With the backfill finished, an old empty month is a measurement again. */
    #[Test]
    public function a_finished_backfill_leaves_the_old_months_as_zeros(): void
    {
        $this->checkpoint('sales_orders', 'sale.order', complete: true, oldest: '2026-03-01');

        $rows = $this->monthlyRevenue();

        self::assertTrue($rows[0]->metrics['revenue']->isAvailable());
        self::assertSame('0.000', (string) $rows[0]->metrics['revenue']->decimal());
    }

    /**
     * A month before the horizon that nevertheless holds rows keeps them.
     *
     * The guard only speaks for buckets the engine had to invent. A row that came back from the
     * database is a measurement no matter what a checkpoint says about depth, and discarding it
     * would lose real trade.
     */
    #[Test]
    public function a_month_with_rows_keeps_them_however_shallow_the_checkpoint_claims_to_be(): void
    {
        $this->checkpoint('sales_orders', 'sale.order', complete: false, oldest: '2026-06-01');

        $rows = $this->monthlyRevenue();

        // March, April and May are all "before coverage" by the checkpoint, and all three have an
        // order in them.
        foreach ([2, 3, 4] as $i) {
            self::assertTrue($rows[$i]->metrics['revenue']->isAvailable(), (string) $rows[$i]->bucket);
            self::assertSame('100.000', (string) $rows[$i]->metrics['revenue']->decimal());
        }

        self::assertSame(Unavailable::BEFORE_COVERAGE, $rows[0]->metrics['revenue']->reason);
    }

    // ─── Fixtures ─────────────────────────────────────────────────────────────────────────

    /** @param list<int>|null $companies */
    private function context(?array $companies = null): MetricContext
    {
        $companies ??= [$this->kuwait, $this->emirates];

        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, $companies),
            DateRange::of('2026-01-01', '2026-06-30'),
            'KWD',
        );
    }

    /**
     * The monthly revenue series, oldest first.
     *
     * The engine answers newest-first by default, as the screens want it; these assertions read
     * chronologically, so the question is asked ascending rather than the rows reversed after.
     *
     * @return list<ResultRow>
     */
    private function monthlyRevenue(string $start = '2026-01-01', string $end = '2026-06-30'): array
    {
        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->kuwait, $this->emirates]),
            DateRange::of($start, $end),
            'KWD',
        );

        $result = $this->engine->run(
            AnalyticsQuery::fromArray(
                ['metrics' => ['revenue'], 'grain' => 'month', 'direction' => 'asc'],
                $this->user,
                $context->range,
            ),
            $context,
        );

        return is_array($result->rows) ? $result->rows : iterator_to_array($result->rows);
    }

    private function checkpoint(string $stepKey, string $model, bool $complete, ?string $oldest): void
    {
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => $model,
            'step_key' => $stepKey,
            'last_success_at' => now(),
            'last_attempt_at' => now(),
            'consecutive_failures' => 0,
            'backfill_complete' => $complete,
            'backfill_oldest_date' => $oldest,
        ]);
    }

    private function order(int $odooId, int $companyId, string $amount, string $date): void
    {
        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => $companyId,
            'name' => 'SO/'.$odooId, 'partner_odoo_id' => 500, 'commercial_partner_odoo_id' => 500,
            'partner_name' => 'Customer', 'date_order' => $date, 'state' => 'sale',
            'invoice_status' => 'to invoice', 'delivery_status' => 'full',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => $amount, 'amount_tax' => '0', 'amount_total' => $amount,
            'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId * 10,
            'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id,
            'company_id' => $companyId, 'product_id' => $this->productId, 'product_odoo_id' => 601,
            'name' => 'Dates 1kg', 'product_uom_qty' => '1', 'qty_delivered' => '1',
            'qty_invoiced' => '0', 'price_unit' => $amount, 'discount' => '0',
            'price_subtotal' => $amount, 'price_total' => $amount, 'price_tax' => '0',
            'purchase_price' => '60.000', 'currency_code' => 'KWD', 'sequence' => 10,
            'order_date' => $date, 'synced_at' => now(),
        ]);
    }
}
