<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\CounterpartyKey;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Segmentation\RfmSegmentation;
use App\Domain\Intelligence\Segmentation\RfmSettings;
use App\Models\Partner;
use App\Models\SalesOrder;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Segmentation, against customers whose scores can be read off the fixture.
 *
 * Today is frozen at 2026-06-15, so the default window runs 2025-06-16 to 2026-06-15, and the
 * default thresholds apply: recency 30/60/120/240 days, frequency above 1/2/4/8 orders,
 * monetary above 1,000/5,000/20,000/50,000 KWD.
 *
 *   Gulf Hospital    9 orders, last 2026-06-10 (5 days), 63,000 KWD  → R5 F5 M5 → Champions
 *                    — four of those orders sit on a CONTACT under the same commercial parent
 *   City Clinic      1 order,  last 2026-06-01 (14 days),    800 KWD → R5 F1 M1 → New
 *   Desert Trading   5 orders, last 2025-09-01 (287 days), 80,000 KWD → R1 F4 M5 → Cannot lose
 *   Oasis Supplies   2 orders, last 2026-02-01 (134 days),  3,000 KWD → R2 F2 M2 → Hibernating
 *   Far Horizon      1 order on 2025-01-01, before the window         → not scored
 *   Mountain Group   1 order in USD with no rate on the day           → not scorable
 */
final class RfmSegmentationTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private MetricContext $context;

    private RfmSegmentation $segmentation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00:00', 'Asia/Kuwait'));

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($user);

        $this->context = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->companyId]),
            DateRange::of('2026-06-01', '2026-06-15'),
            'KWD',
        );

        $this->segmentation = app(RfmSegmentation::class);

        $this->partner(9001, 'Gulf Hospital', true);
        $this->partner(9011, 'Gulf Hospital — Pharmacy', false, 9001);
        $this->partner(9002, 'City Clinic', true);
        $this->partner(9003, 'Desert Trading', true);
        $this->partner(9004, 'Oasis Supplies', true);
        $this->partner(9005, 'Far Horizon', true);
        $this->partner(9006, 'Mountain Group', true);

        foreach (['2025-08-01', '2025-11-01', '2026-02-10', '2026-04-01', '2026-06-10'] as $i => $date) {
            $this->order('GH-'.$i, 9001, '7000', $date, 9001);
        }

        foreach (['2025-09-10', '2025-12-10', '2026-03-10', '2026-05-10'] as $i => $date) {
            // Placed by the pharmacy contact, which belongs to the hospital.
            $this->order('GHP-'.$i, 9011, '7000', $date, 9001);
        }

        $this->order('CC-1', 9002, '800', '2026-06-01', 9002);

        foreach (['2025-07-01', '2025-07-15', '2025-08-01', '2025-08-15', '2025-09-01'] as $i => $date) {
            $this->order('DT-'.$i, 9003, '16000', $date, 9003);
        }

        $this->order('OS-1', 9004, '1500', '2025-12-01', 9004);
        $this->order('OS-2', 9004, '1500', '2026-02-01', 9004);

        $this->order('FH-1', 9005, '9000', '2025-01-01', 9005);
        $this->order('MG-1', 9006, '4000', '2026-05-01', 9006, 'USD');
    }

    #[Test]
    public function each_customer_lands_in_the_segment_their_three_scores_imply(): void
    {
        $result = $this->segmentation->run($this->context);

        self::assertSame('ok', $result['state']);

        $byId = collect($result['customers'])->keyBy('id');

        self::assertSame('champions', $byId[$this->identity(9001)]['segment']);
        self::assertSame(['recency' => 5, 'frequency' => 5, 'monetary' => 5], $byId[$this->identity(9001)]['scores']);

        self::assertSame('new', $byId[$this->identity(9002)]['segment']);
        self::assertSame(['recency' => 5, 'frequency' => 1, 'monetary' => 1], $byId[$this->identity(9002)]['scores']);

        self::assertSame('cannot_lose', $byId[$this->identity(9003)]['segment']);
        self::assertSame(['recency' => 1, 'frequency' => 4, 'monetary' => 5], $byId[$this->identity(9003)]['scores']);

        self::assertSame('hibernating', $byId[$this->identity(9004)]['segment']);
        self::assertSame(['recency' => 2, 'frequency' => 2, 'monetary' => 2], $byId[$this->identity(9004)]['scores']);
    }

    #[Test]
    public function a_contact_under_a_commercial_parent_is_the_same_customer_not_another_one(): void
    {
        $result = $this->segmentation->run($this->context);
        $ids = array_column($result['customers'], 'id');

        self::assertContains($this->identity(9001), $ids);
        self::assertNotContains($this->identity(9011), $ids, 'The pharmacy contact was counted as a customer of its own.');

        $hospital = collect($result['customers'])->firstWhere('id', $this->identity(9001));

        // Five orders on the parent and four on the contact: nine, not five, and the revenue
        // is all nine. Counting them apart would have made two hibernators out of one champion.
        self::assertSame(9, $hospital['orders']);
        self::assertSame('63000.000', $hospital['revenue']);
    }

    #[Test]
    public function the_evidence_names_the_measurement_and_the_band_it_fell_into(): void
    {
        $hospital = collect($this->segmentation->run($this->context)['customers'])->firstWhere('id', $this->identity(9001));
        $evidence = $hospital['evidence'];

        self::assertSame('2026-06-10', $evidence['last_order_at']);
        self::assertSame(5, $evidence['days_since_order']);
        self::assertSame(9, $evidence['orders']);
        self::assertSame('63000.000', $evidence['revenue']);
        self::assertSame('KWD', $evidence['currency']);

        self::assertSame(['score' => 5, 'from' => '0', 'to' => '30', 'unit' => 'days', 'from_exclusive' => false], $evidence['recency_band']);
        self::assertSame('8', $evidence['frequency_band']['from']);
        self::assertSame('50000', $evidence['monetary_band']['from']);

        self::assertSame('R 4–5 and F 4–5 and M 4–5', $hospital['rule']);
        self::assertSame('حداثة 4–5 وتكرار 4–5 وقيمة 4–5', $hospital['rule_ar']);
    }

    /**
     * The monetary band does not move when a reader flips the tax switch.
     *
     * `RfmSettings` already says the cut points are declared in a named CURRENCY rather than the
     * reader's, "because a band that means 50,000 to one reader and 50,000 of a different unit to
     * another is not a threshold, it is a coincidence". The monetary leg read
     * `$context->includeTax` all the same, so the same customer against the same unchanged cut
     * points was a Champion on one request and Loyal on the next — and the label is the thing the
     * owner acts on.
     */
    #[Test]
    public function the_monetary_band_does_not_follow_the_readers_tax_basis(): void
    {
        // Untaxed revenue just under a cut point, taxed revenue just over it.
        $this->partner(9100, 'Band Edge Clinic', true);

        for ($i = 1; $i <= 9; $i++) {
            $this->taxedOrder('SO-EDGE-'.$i, 9100, '5400.000', '600.000', '2026-06-0'.min($i, 9), 9100);
        }

        $excluding = $this->bandOf($this->identity(9100), includeTax: false);
        $including = $this->bandOf($this->identity(9100), includeTax: true);

        self::assertSame(
            $excluding,
            $including,
            'the band a customer falls into cannot depend on a presentation switch',
        );
    }

    /**
     * The monetary band for one identity, under a given tax basis.
     *
     * @return array<string, mixed>
     */
    private function bandOf(string $identity, bool $includeTax): array
    {
        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($this->context->user, [$this->companyId]),
            DateRange::of('2026-06-01', '2026-06-15'),
            'KWD',
            $includeTax,
        );

        $row = collect($this->segmentation->run($context)['customers'])->firstWhere('id', $identity);

        self::assertNotNull($row, 'the customer has to be scored for the band to mean anything');

        return $row['evidence']['monetary_band'];
    }

    private function taxedOrder(
        string $number,
        int $partnerOdooId,
        string $untaxed,
        string $tax,
        string $date,
        int $commercialParent,
    ): void {
        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $this->companyId,
            'name' => $number,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $commercialParent,
            'state' => 'sale',
            'date_order' => CarbonImmutable::parse($date.' 09:00:00'),
            'amount_untaxed' => $untaxed,
            'amount_tax' => $tax,
            'amount_total' => (string) BigDecimal::of($untaxed)->plus($tax),
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'invoice_status' => 'invoiced',
        ]);
    }

    #[Test]
    public function an_order_before_the_window_does_not_score_the_customer_at_all(): void
    {
        $result = $this->segmentation->run($this->context);

        self::assertNotContains(9005, array_column($result['customers'], 'id'));
        self::assertSame('no_orders_in_window', $this->segmentation->forCustomer($this->context, CounterpartyKey::of($this->connectionId, 9005))['state']);
    }

    #[Test]
    public function a_customer_whose_revenue_cannot_be_converted_is_set_aside_rather_than_scored_as_zero(): void
    {
        $result = $this->segmentation->run($this->context);

        self::assertNotContains(9006, array_column($result['customers'], 'id'));
        self::assertSame(1, $result['coverage']['excluded_no_convertible_revenue']);
        self::assertSame('revenue_unavailable', $this->segmentation->forCustomer($this->context, CounterpartyKey::of($this->connectionId, 9006))['state']);
    }

    #[Test]
    public function the_window_and_the_thresholds_that_produced_the_answer_travel_with_it(): void
    {
        $result = $this->segmentation->run($this->context);

        self::assertSame('2025-06-16', $result['window']['start']);
        self::assertSame('2026-06-15', $result['window']['end']);
        self::assertSame(365, $result['window']['days']);
        self::assertSame([30, 60, 120, 240], $result['settings']->recencyDays);
        self::assertSame('KWD', $result['settings']->currency);
    }

    #[Test]
    public function changing_a_threshold_changes_the_segment(): void
    {
        $raised = RfmSettings::fromArray([
            'monetary_amounts' => ['100000', '200000', '300000', '400000'],
        ]);

        $result = $this->segmentation->run($this->context, $raised);
        $hospital = collect($result['customers'])->firstWhere('id', $this->identity(9001));

        // 63,000 is no longer a top band, so the same nine recent orders read as loyal
        // rather than champion. Nothing was recalculated but the comparison.
        self::assertSame(1, $hospital['scores']['monetary']);
        self::assertSame('loyal', $hospital['segment']);
        self::assertSame('100000', $result['settings']->monetaryAmounts[0]);
    }

    #[Test]
    public function every_segment_appears_in_the_distribution_including_the_empty_ones(): void
    {
        $result = $this->segmentation->run($this->context);
        $byId = collect($result['segments'])->keyBy('id');

        self::assertCount(10, $result['segments']);
        self::assertSame(1, $byId['champions']['customers']);
        self::assertSame('63000.000', $byId['champions']['revenue']);
        self::assertSame(0, $byId['at_risk']['customers']);
        self::assertSame('0', $byId['at_risk']['revenue']);
    }

    #[Test]
    public function the_rule_table_is_published_with_the_answer(): void
    {
        $rules = $this->segmentation->run($this->context)['rules'];

        self::assertCount(10, $rules);
        self::assertSame('champions', $rules[0]['id']);
        self::assertSame('R 4–5 and F 4–5 and M 4–5', $rules[0]['condition']);
        self::assertNotSame('', $rules[0]['description_ar']);
    }

    #[Test]
    public function a_reader_without_the_customer_permission_gets_no_customers_and_a_reason(): void
    {
        $user = $this->userWith(['dashboard.view'], [$this->companyId]);
        $this->actingAs($user);

        $result = $this->segmentation->run(MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->companyId]),
            DateRange::of('2026-06-01', '2026-06-15'),
            'KWD',
        ));

        self::assertSame('unavailable', $result['state']);
        self::assertSame('not_permitted', $result['reason']);
        self::assertSame([], $result['customers']);
    }

    /**
     * A counterparty identity as the platform spells it: `<connectionId>:<odooId>`.
     *
     * The identity was the bare Odoo commercial-partner id until it became a pair. An assertion
     * on that bare id could not fail on a cross-account merge, because the merged answer carried
     * the same id as the correct one — naming the account is what makes it able to.
     */
    private function identity(int $odooId): string
    {
        return $this->connectionId.':'.$odooId;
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
            'is_supplier' => false,
            'active' => true,
        ]);
    }

    private function order(string $number, int $partnerOdooId, string $amount, string $date, int $commercialParent, string $currency = 'KWD'): void
    {
        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $this->companyId,
            'name' => $number,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $commercialParent,
            'state' => 'sale',
            'date_order' => CarbonImmutable::parse($date.' 09:00:00'),
            'amount_untaxed' => $amount,
            'amount_tax' => '0.000',
            'amount_total' => $amount,
            'currency_code' => $currency,
            'company_currency_code' => 'KWD',
            'invoice_status' => 'invoiced',
        ]);
    }
}
