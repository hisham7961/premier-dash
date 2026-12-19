<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\TaxPresentation;
use App\Models\Partner;
use App\Models\Shipment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §19 delivery performance and §16 supplier performance, over transfers countable by hand.
 *
 * The product could already say what was still outstanding — the deliveries screen answers that
 * against today, and says so. What it could not say was whether a transfer that did happen met the
 * day it was promised for, which is the question both sections actually ask. Both dates were in
 * the mirror: `shipments.scheduled_date` is the commitment, `shipments.date_done` is the event.
 *
 * Deliveries out, June 2026, all promised on a day in the month (times are UTC; the business
 * timezone is Asia/Kuwait, three hours ahead):
 *
 *   D1  Al Rayan          promised 03 Jun 06:00  done 03 Jun 13:00   same day        → on time
 *   D2  Al Rayan          promised 05 Jun 06:00  done 08 Jun 06:00   three days late
 *   D3  Al Rayan, Salmiya promised 10 Jun 06:00  done 09 Jun 06:00   a day early     → on time
 *   D4  Noor Clinic       promised 15 Jun 06:00  not done (ready)
 *   D5  Noor Clinic       promised 20 Jun 06:00  cancelled           → not a promise at all
 *   D6  Noor Clinic       promised 22 Jun 21:30  done 23 Jun 00:30   both 23 Jun locally → on time
 *   D7  — the other company's, promised 12 Jun, ten days late
 *   D8  — no picking type recorded, promised 14 Jun, ten days late
 *   D9  — done, with no promised day at all
 *
 *   Promised                D1 D2 D3 D4 D6            = 5
 *   Completed               D1 D2 D3 D6               = 4
 *   On time                 D1 D3 D6                  = 3
 *   Days late               D2 three, D3 nought       = 3
 *   On-time rate            3 / 4                     = 75.00%
 *   Completed share         4 / 5                     = 80.00%
 *   Average days late       3 / 4                     = 0.75
 *
 * Receipts in, the same month:
 *
 *   R1  Gulf Medical            due 04 Jun  arrived 04 Jun        → on time
 *   R2  Gulf Medical, warehouse due 09 Jun  arrived 16 Jun        seven days late
 *   R3  Delta Pharma            due 17 Jun  arrived 18 Jun        one day late
 *   R4  Delta Pharma            due 24 Jun  not arrived (waiting for stock)
 *
 *   Due 4, arrived 3, on time 1, days late 8, on-time rate 33.33%, arrived share 75.00%,
 *   average 8 / 3 = 2.67 days. By supplier: Gulf Medical 2 due, 2 arrived, 1 on time, 7 days
 *   late; Delta Pharma 2 due, 1 arrived, none on time, 1 day late.
 */
final class TransferPerformanceQueryTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    private User $user;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        // A customer and one of its own sites, which Odoo keys to the same commercial parent, and
        // a supplier with the same arrangement. Both are here to prove a branch does not read as a
        // separate counterparty with its own performance.
        $this->partner(2000, 'Al Rayan Trading', isCompany: true);
        $this->partner(2001, 'Al Rayan Salmiya', commercialParent: 2000);
        $this->partner(2500, 'Noor Clinic', isCompany: true);
        $this->partner(3000, 'Gulf Medical', isCompany: true);
        $this->partner(3001, 'Gulf Medical Warehouse', commercialParent: 3000);
        $this->partner(4000, 'Delta Pharma', isCompany: true);

        $this->transfer('WH/OUT/0001', 'outgoing', 2000, '2026-06-03 06:00:00', 'done', '2026-06-03 13:00:00');
        $this->transfer('WH/OUT/0002', 'outgoing', 2000, '2026-06-05 06:00:00', 'done', '2026-06-08 06:00:00');
        $this->transfer('WH/OUT/0003', 'outgoing', 2001, '2026-06-10 06:00:00', 'done', '2026-06-09 06:00:00');
        $this->transfer('WH/OUT/0004', 'outgoing', 2500, '2026-06-15 06:00:00', 'assigned');
        $this->transfer('WH/OUT/0005', 'outgoing', 2500, '2026-06-20 06:00:00', 'cancel');
        $this->transfer('WH/OUT/0006', 'outgoing', 2500, '2026-06-22 21:30:00', 'done', '2026-06-23 00:30:00');
        $this->transfer('WH/OUT/0007', 'outgoing', 2000, '2026-06-12 06:00:00', 'done', '2026-06-22 06:00:00', companyId: $this->otherCompanyId);
        $this->transfer('WH/OUT/0008', null, 2000, '2026-06-14 06:00:00', 'done', '2026-06-24 06:00:00');
        $this->transfer('WH/OUT/0009', 'outgoing', 2000, null, 'done', '2026-06-19 06:00:00');

        $this->transfer('WH/IN/0001', 'incoming', 3000, '2026-06-04 06:00:00', 'done', '2026-06-04 06:00:00');
        $this->transfer('WH/IN/0002', 'incoming', 3001, '2026-06-09 06:00:00', 'done', '2026-06-16 06:00:00');
        $this->transfer('WH/IN/0003', 'incoming', 4000, '2026-06-17 06:00:00', 'done', '2026-06-18 06:00:00');
        $this->transfer('WH/IN/0004', 'incoming', 4000, '2026-06-24 06:00:00', 'confirmed');

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    // ── The figures ────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_delivery_figures_are_the_ones_counted_by_hand(): void
    {
        $result = $this->ask([
            'deliveries_due', 'deliveries_completed', 'deliveries_on_time',
            'delivery_days_late', 'delivery_on_time_rate', 'delivery_completion_rate',
            'average_delivery_delay',
        ]);

        self::assertSame(5, $result->totals['deliveries_due']->value);
        self::assertSame(4, $result->totals['deliveries_completed']->value);
        self::assertSame(3, $result->totals['deliveries_on_time']->value);
        self::assertSame('3', $this->plain($result->totals['delivery_days_late']));
        self::assertSame('75.00', $this->plain($result->totals['delivery_on_time_rate']));
        self::assertSame('80.00', $this->plain($result->totals['delivery_completion_rate']));
        self::assertSame('0.75', $this->plain($result->totals['average_delivery_delay']));
    }

    #[Test]
    public function the_receipt_figures_are_the_ones_counted_by_hand(): void
    {
        $result = $this->ask([
            'receipts_due', 'receipts_completed', 'receipts_on_time',
            'receipt_days_late', 'receipt_on_time_rate', 'receipt_completion_rate',
            'average_receipt_delay',
        ]);

        self::assertSame(4, $result->totals['receipts_due']->value);
        self::assertSame(3, $result->totals['receipts_completed']->value);
        self::assertSame(1, $result->totals['receipts_on_time']->value);
        self::assertSame('8', $this->plain($result->totals['receipt_days_late']));
        self::assertSame('33.33', $this->plain($result->totals['receipt_on_time_rate']));
        self::assertSame('75.00', $this->plain($result->totals['receipt_completion_rate']));
        self::assertSame('2.67', $this->plain($result->totals['average_receipt_delay']));
    }

    // ── What counts as a promise ───────────────────────────────────────────────────────

    /**
     * A cancelled transfer is a promise withdrawn, not a promise broken.
     */
    #[Test]
    public function a_cancelled_transfer_is_not_a_missed_promise(): void
    {
        $before = $this->ask(['deliveries_due', 'delivery_completion_rate']);

        Shipment::withoutGlobalScopes()->where('name', 'WH/OUT/0005')->update(['state' => 'assigned']);

        $after = $this->ask(['deliveries_due', 'delivery_completion_rate']);

        self::assertSame(5, $before->totals['deliveries_due']->value);
        self::assertSame('80.00', $this->plain($before->totals['delivery_completion_rate']));

        // Un-cancelled, it becomes a sixth promise that has not been kept: 4 of 6.
        self::assertSame(6, $after->totals['deliveries_due']->value);
        self::assertSame('66.67', $this->plain($after->totals['delivery_completion_rate']));
    }

    /**
     * The one case that decides whether the comparison is between days or between instants.
     *
     * WH/OUT/0006 was promised at 21:30 UTC on the 22nd and went out at 00:30 UTC on the 23rd.
     * In UTC those are two different days and it is late. In Kuwait both are 23 June, and it met
     * its day. Odoo writes a time of day on `scheduled_date` that is usually a default, so the
     * day is the promise and the hour is not.
     */
    #[Test]
    public function a_transfer_promised_and_completed_on_the_same_local_day_is_on_time_whatever_the_clock_says(): void
    {
        $row = Shipment::withoutGlobalScopes()->where('name', 'WH/OUT/0006')->firstOrFail();

        self::assertSame('2026-06-22', $row->scheduled_date->format('Y-m-d'), 'the fixture must straddle midnight UTC');
        self::assertSame('2026-06-23', $row->date_done->format('Y-m-d'), 'the fixture must straddle midnight UTC');

        $narrow = $this->ask(['deliveries_due', 'deliveries_on_time', 'delivery_days_late'], range: DateRange::of('2026-06-22', '2026-06-24'));

        self::assertSame(1, $narrow->totals['deliveries_due']->value);
        self::assertSame(1, $narrow->totals['deliveries_on_time']->value, 'read in UTC this would be a day late');
        self::assertSame('0', $this->plain($narrow->totals['delivery_days_late']));
    }

    /** An early delivery is not credit against a late one. */
    #[Test]
    public function earliness_is_never_set_against_lateness(): void
    {
        // D3 went out a day early and D2 three days late. Signed arithmetic would make the total
        // two days and the average half a day, and would report a late fleet as nearly punctual.
        $result = $this->ask(['delivery_days_late', 'average_delivery_delay'], range: DateRange::of('2026-06-04', '2026-06-11'));

        self::assertSame('3', $this->plain($result->totals['delivery_days_late']));
        self::assertSame('1.50', $this->plain($result->totals['average_delivery_delay']), 'three days over two completed deliveries');
    }

    /** §58: never treat missing data as zero. Nought days late would read as everything on time. */
    #[Test]
    public function a_period_with_nothing_completed_reports_no_average_rather_than_nought(): void
    {
        // 15 June holds one delivery, still only ready to go.
        $result = $this->ask(
            ['deliveries_due', 'deliveries_completed', 'average_delivery_delay', 'delivery_on_time_rate'],
            range: DateRange::of('2026-06-15', '2026-06-15'),
        );

        self::assertSame(1, $result->totals['deliveries_due']->value);
        self::assertSame(0, $result->totals['deliveries_completed']->value);

        foreach (['average_delivery_delay', 'delivery_on_time_rate'] as $id) {
            self::assertFalse($result->totals[$id]->isAvailable(), "{$id} must not report a figure");
            self::assertSame(Unavailable::NO_ACTIVITY, $result->totals[$id]->reason, $id);
        }
    }

    /** Odoo leaves the column empty sometimes, and guessing a direction would be an invention. */
    #[Test]
    public function a_transfer_whose_direction_odoo_never_recorded_is_neither_a_delivery_nor_a_receipt(): void
    {
        // WH/OUT/0008 is ten days late and in neither figure, because nothing says which way it went.
        self::assertSame(5, $this->ask(['deliveries_due'])->totals['deliveries_due']->value);
        self::assertSame(4, $this->ask(['receipts_due'])->totals['receipts_due']->value);

        Shipment::withoutGlobalScopes()->where('name', 'WH/OUT/0008')->update(['picking_type_code' => 'outgoing']);

        $result = $this->ask(['deliveries_due', 'delivery_days_late']);

        self::assertSame(6, $result->totals['deliveries_due']->value);
        self::assertSame('13', $this->plain($result->totals['delivery_days_late']), 'its ten days join the three');
    }

    #[Test]
    public function a_transfer_promised_for_no_particular_day_has_no_promise_to_keep(): void
    {
        self::assertSame(5, $this->ask(['deliveries_due'])->totals['deliveries_due']->value);

        Shipment::withoutGlobalScopes()->where('name', 'WH/OUT/0009')->update(['scheduled_date' => '2026-06-19 06:00:00']);

        self::assertSame(6, $this->ask(['deliveries_due'])->totals['deliveries_due']->value);
    }

    #[Test]
    public function a_transfer_removed_from_odoo_stops_counting(): void
    {
        Shipment::withoutGlobalScopes()->where('name', 'WH/IN/0002')->update(['removed_at' => CarbonImmutable::now()]);

        $result = $this->ask(['receipts_due', 'receipt_days_late', 'receipt_on_time_rate']);

        self::assertSame(3, $result->totals['receipts_due']->value);
        self::assertSame('1', $this->plain($result->totals['receipt_days_late']), 'the seven days go with it');
        self::assertSame('50.00', $this->plain($result->totals['receipt_on_time_rate']), 'one on time of two arrived');
    }

    /** §7: the other company's transfers are not in these figures, and the query never saw them. */
    #[Test]
    public function another_company_transfers_are_not_in_these_figures(): void
    {
        self::assertSame(5, $this->ask(['deliveries_due'])->totals['deliveries_due']->value);

        $mine = Shipment::withoutGlobalScopes()->where('company_id', $this->companyId)->count();
        $theirs = Shipment::withoutGlobalScopes()->where('company_id', $this->otherCompanyId)->count();

        self::assertSame(12, $mine);
        self::assertSame(1, $theirs, 'the fixture must hold a transfer this user may not see');
    }

    // ── Per counterparty ───────────────────────────────────────────────────────────────

    /** §16 asks who to call, and a rate for the business as a whole does not say. */
    #[Test]
    public function receipt_performance_reads_per_supplier_and_a_branch_rolls_into_its_parent(): void
    {
        $result = $this->ask(
            ['receipts_due', 'receipts_completed', 'receipts_on_time', 'receipt_days_late', 'receipt_on_time_rate'],
            ['supplier'],
        );

        self::assertCount(2, $result->rows, 'the warehouse is not a third supplier');

        $gulf = $this->rowByLabel($result, 'supplier', 'Gulf Medical');
        self::assertSame(2, $gulf->metrics['receipts_due']->value);
        self::assertSame(2, $gulf->metrics['receipts_completed']->value);
        self::assertSame(1, $gulf->metrics['receipts_on_time']->value);
        self::assertSame('7', $this->plain($gulf->metrics['receipt_days_late']));
        self::assertSame('50.00', $this->plain($gulf->metrics['receipt_on_time_rate']));

        $delta = $this->rowByLabel($result, 'supplier', 'Delta Pharma');
        self::assertSame(2, $delta->metrics['receipts_due']->value);
        self::assertSame(1, $delta->metrics['receipts_completed']->value);
        self::assertSame(0, $delta->metrics['receipts_on_time']->value);
        self::assertSame('1', $this->plain($delta->metrics['receipt_days_late']));
        self::assertSame('0.00', $this->plain($delta->metrics['receipt_on_time_rate']));
    }

    #[Test]
    public function delivery_performance_reads_per_customer(): void
    {
        $result = $this->ask(['deliveries_due', 'deliveries_on_time', 'delivery_days_late'], ['customer']);

        $rayan = $this->rowByLabel($result, 'customer', 'Al Rayan Trading');
        self::assertSame(3, $rayan->metrics['deliveries_due']->value, 'the Salmiya site is the same customer');
        self::assertSame(2, $rayan->metrics['deliveries_on_time']->value);
        self::assertSame('3', $this->plain($rayan->metrics['delivery_days_late']));

        $noor = $this->rowByLabel($result, 'customer', 'Noor Clinic');
        self::assertSame(2, $noor->metrics['deliveries_due']->value, 'the cancelled one is not among them');
        self::assertSame(1, $noor->metrics['deliveries_on_time']->value);
    }

    /** A rate is recomputed from its parts at every level, never averaged across the rows. */
    #[Test]
    public function the_rate_in_the_totals_row_is_not_the_average_of_the_rows_above_it(): void
    {
        $result = $this->ask(['receipt_on_time_rate'], ['supplier']);

        // The two suppliers read 50.00% and 0.00%; their average is 25%. The answer is one
        // receipt on time out of three that arrived.
        self::assertSame('33.33', $this->plain($result->totals['receipt_on_time_rate']));
    }

    #[Test]
    public function the_transfer_status_dimension_says_what_the_outstanding_ones_are_waiting_on(): void
    {
        $result = $this->ask(['receipts_due'], ['transfer_status']);

        self::assertSame(3, $this->rowByLabel($result, 'transfer_status', 'done')->metrics['receipts_due']->value);
        self::assertSame(1, $this->rowByLabel($result, 'transfer_status', 'confirmed')->metrics['receipts_due']->value);

        // The words a reader sees, in both languages, rather than Odoo's codes.
        $labels = DimensionRegistry::get('transfer_status')->valueLabels;
        self::assertSame('Waiting for stock', $labels['confirmed']['en']);
        self::assertSame('بانتظار توفر المخزون', $labels['confirmed']['ar']);
    }

    // ── The boundary between the two sides ─────────────────────────────────────────────

    /**
     * Two sources, not one with a direction column.
     *
     * Were they one source, a user who may see sales could group it by counterparty and read the
     * business's suppliers out of a delivery report, because the rows a group is built from are
     * the source's and not the metric's. This is the structural half of that; the permissions on
     * the metrics are the other half.
     */
    #[Test]
    public function neither_side_of_the_trade_offers_the_other_side_counterparty(): void
    {
        self::assertContains('customer', DimensionRegistry::forSource(FactSource::DELIVERIES));
        self::assertNotContains('supplier', DimensionRegistry::forSource(FactSource::DELIVERIES));

        self::assertContains('supplier', DimensionRegistry::forSource(FactSource::RECEIPTS));
        self::assertNotContains('customer', DimensionRegistry::forSource(FactSource::RECEIPTS));
    }

    #[Test]
    public function no_figure_is_built_from_both_sides_at_once(): void
    {
        foreach (MetricRegistry::all() as $id => $metric) {
            if ($metric->source !== FactSource::DELIVERIES && $metric->source !== FactSource::RECEIPTS) {
                continue;
            }

            foreach ($metric->componentIds() as $component) {
                self::assertSame(
                    $metric->source,
                    MetricRegistry::get($component)->source,
                    "{$id} is built from a figure on the other side of the trade",
                );
            }
        }
    }

    #[Test]
    public function the_delivery_figures_are_read_under_sales_and_the_receipt_figures_under_purchases(): void
    {
        $both = ['delivery_on_time_rate', 'receipt_on_time_rate'];

        $buyer = $this->userWith([Permissions::PURCHASES_VIEW], [$this->companyId]);
        $offered = array_keys(MetricRegistry::permitted($buyer));

        self::assertContains('receipt_on_time_rate', $offered);
        self::assertNotContains('delivery_on_time_rate', $offered, 'a buyer is not offered the delivery figures');

        // And a buyer who names it anyway does not get it: a rate is recomputed from its
        // components, so the components' permission governs it too.
        self::assertSame(['receipt_on_time_rate'], MetricRegistry::readableBy($buyer, $both));

        $seller = $this->userWith([Permissions::SALES_VIEW], [$this->companyId]);
        $offered = array_keys(MetricRegistry::permitted($seller));

        self::assertContains('delivery_on_time_rate', $offered);
        self::assertNotContains('receipt_on_time_rate', $offered, 'a seller is not offered the receipt figures');
        self::assertSame(['delivery_on_time_rate'], MetricRegistry::readableBy($seller, $both));
    }

    /** A transfer carries no money, and the source says so rather than inventing a column. */
    #[Test]
    public function a_transfer_source_refuses_to_name_a_currency_column(): void
    {
        foreach ([FactSource::DELIVERIES, FactSource::RECEIPTS] as $source) {
            try {
                FactSource::currencyColumn($source);
                self::fail("{$source} named a currency column");
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('records no amounts', $e->getMessage());
            }
        }
    }

    // ── Helpers ────────────────────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $metrics
     * @param  list<string>  $dimensions
     */
    private function ask(array $metrics, array $dimensions = [], ?DateRange $range = null): QueryResult
    {
        $range ??= DateRange::of('2026-06-01', '2026-06-30');

        $query = AnalyticsQuery::fromArray([
            'metrics' => $metrics,
            'dimensions' => $dimensions,
            'limit' => 20,
            'tax' => TaxPresentation::EXCLUDING,
        ], $this->user, $range);

        return $this->engine->run(
            $query,
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
                $range,
                'KWD',
            ),
        );
    }

    /** A count, a share or a number of days — never money, on these two sources. */
    private function plain(Metric $metric): string
    {
        self::assertTrue($metric->isAvailable(), 'Expected a figure, got '.$metric->state.' ('.($metric->reason ?? '').').');

        return (string) $metric->value;
    }

    private function rowByLabel(QueryResult $result, string $dimension, string $label): ResultRow
    {
        foreach ($result->rows as $row) {
            if (($row->labels[$dimension] ?? null) === $label) {
                return $row;
            }
        }

        self::fail("No row labelled '{$label}' for dimension '{$dimension}'.");
    }

    private function partner(int $odooId, string $name, bool $isCompany = false, ?int $commercialParent = null): void
    {
        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'display_name' => $name,
            'is_company' => $isCompany,
            'commercial_partner_odoo_id' => $commercialParent,
            'is_customer' => true,
            'is_supplier' => true,
            'active' => true,
        ]);
    }

    private function transfer(
        string $number,
        ?string $kind,
        int $partnerOdooId,
        ?string $scheduled,
        string $state,
        ?string $done = null,
        ?int $companyId = null,
    ): Shipment {
        return Shipment::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $companyId ?? $this->companyId,
            'name' => $number,
            'partner_odoo_id' => $partnerOdooId,
            'partner_name' => 'Partner '.$partnerOdooId,
            'picking_type_code' => $kind,
            'state' => $state,
            'scheduled_date' => $scheduled === null ? null : CarbonImmutable::parse($scheduled),
            'date_done' => $done === null ? null : CarbonImmutable::parse($done),
            'synced_at' => now(),
        ]);
    }
}
