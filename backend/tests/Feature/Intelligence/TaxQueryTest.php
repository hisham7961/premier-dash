<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\TaxPresentation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The tax metrics, checked against a ledger small enough to add up by hand.
 *
 * Every figure below is a tax line Odoo posted, in the company's own currency (KWD, three
 * decimals). Nothing here applies a rate to anything: the amounts are what the fixture says
 * Odoo recorded, and the engine's job is to add them up with the right signs and leave them
 * otherwise alone.
 *
 *   INV-1     out_invoice  5 Jun  VAT 5%            base 1,000.000  tax  50.000  sign +1
 *   INV-2a    out_invoice  9 Jun  VAT 5%            base   400.000  tax  20.000  sign +1
 *   INV-2b    out_invoice  9 Jun  VAT 0% (Export)   base   600.000  tax   0.000  sign +1
 *   CN-1      out_refund  14 Jun  VAT 5%            base   200.000  tax  10.000  sign -1
 *   BILL-1    in_invoice  11 Jun  VAT 5% Purchases  base   500.000  tax  25.000  sign +1
 *   BILL-CN-1 in_refund   18 Jun  VAT 5% Purchases  base   100.000  tax   5.000  sign -1
 *
 *   DRAFT-1   out_invoice 20 Jun  VAT 5%            base 9,000.000  tax 999.000  NOT POSTED
 *   LATE-1    out_invoice  5 Jul  VAT 5%            base 7,000.000  tax 777.000  OUT OF RANGE
 *
 *   Tax collected    50 + 20 + 0 - 10          =    60.000
 *   Tax paid         25 - 5                    =    20.000
 *   Net position     60 - 20                   =    40.000
 *   Taxable base     1000 + 400 + 600 - 200    = 1,800.000 on the sales side
 *                    500 - 100                 =   400.000 on the purchase side
 *                                              = 2,200.000 across both
 *   Tax lines                                  =         6
 *
 * Odoo stores a credit note's amounts positive and tells it apart by move_type; the mirror
 * keeps that convention and carries the direction in `sign`, so the credit note is subtracted
 * here exactly once.
 */
final class TaxQueryTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $connectionId;

    private int $standardTax;

    private int $zeroTax;

    private int $purchaseTax;

    private User $user;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->companyId = $first->id;
        $this->connectionId = $connection->id;

        $group = $this->taxGroup(400, 'VAT');

        $this->standardTax = $this->tax(410, 'VAT 5%', 'sale', '5.0000', 'rated', $group);
        $this->zeroTax = $this->tax(411, 'VAT 0% (Export)', 'sale', '0.0000', 'zero_or_exempt', $group);
        $this->purchaseTax = $this->tax(412, 'VAT 5% (Purchases)', 'purchase', '5.0000', 'rated', $group);

        $domestic = $this->fiscalPosition(420, 'Domestic (Kuwait)');
        $export = $this->fiscalPosition(421, 'Export');

        $inv1 = $this->invoice(9001, 'INV-1', 'out_invoice', '2026-06-05', 'posted', $domestic);
        $this->taxLine($inv1, 9001, $this->standardTax, $group, 'VAT 5%', '1000.000000', '50.000000', 'out_invoice', 'posted', '2026-06-05', 1);

        $inv2 = $this->invoice(9002, 'INV-2', 'out_invoice', '2026-06-09', 'posted', $export);
        $this->taxLine($inv2, 9002, $this->standardTax, $group, 'VAT 5%', '400.000000', '20.000000', 'out_invoice', 'posted', '2026-06-09', 1);
        $this->taxLine($inv2, 9002, $this->zeroTax, $group, 'VAT 0% (Export)', '600.000000', '0.000000', 'out_invoice', 'posted', '2026-06-09', 1);

        $cn1 = $this->invoice(9003, 'CN-1', 'out_refund', '2026-06-14', 'posted', $domestic);
        $this->taxLine($cn1, 9003, $this->standardTax, $group, 'VAT 5%', '200.000000', '10.000000', 'out_refund', 'posted', '2026-06-14', -1);

        $bill = $this->invoice(9004, 'BILL-1', 'in_invoice', '2026-06-11', 'posted', null);
        $this->taxLine($bill, 9004, $this->purchaseTax, $group, 'VAT 5% (Purchases)', '500.000000', '25.000000', 'in_invoice', 'posted', '2026-06-11', 1);

        $billCn = $this->invoice(9005, 'BILL-CN-1', 'in_refund', '2026-06-18', 'posted', null);
        $this->taxLine($billCn, 9005, $this->purchaseTax, $group, 'VAT 5% (Purchases)', '100.000000', '5.000000', 'in_refund', 'posted', '2026-06-18', -1);

        // Two documents that must not reach any figure: one never posted, one outside the period.
        $draft = $this->invoice(9006, 'DRAFT-1', 'out_invoice', '2026-06-20', 'draft', $domestic);
        $this->taxLine($draft, 9006, $this->standardTax, $group, 'VAT 5%', '9000.000000', '999.000000', 'out_invoice', 'draft', '2026-06-20', 1);

        $late = $this->invoice(9007, 'LATE-1', 'out_invoice', '2026-07-05', 'posted', $domestic);
        $this->taxLine($late, 9007, $this->standardTax, $group, 'VAT 5%', '7000.000000', '777.000000', 'out_invoice', 'posted', '2026-07-05', 1);

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    // ---------------------------------------------------------------- totals

    #[Test]
    public function the_tax_totals_are_the_ones_added_up_by_hand(): void
    {
        $result = $this->ask(['tax_collected', 'tax_paid', 'tax_net', 'taxable_base', 'tax_line_count']);

        self::assertSame('60.000', $this->money($result->totals['tax_collected']));
        self::assertSame('20.000', $this->money($result->totals['tax_paid']));
        self::assertSame('40.000', $this->money($result->totals['tax_net']));
        self::assertSame('2200.000', $this->money($result->totals['taxable_base']));
        self::assertSame(6, $result->totals['tax_line_count']->value);
    }

    #[Test]
    public function the_net_position_is_collected_less_paid_and_not_a_separate_calculation(): void
    {
        $result = $this->ask(['tax_collected', 'tax_paid', 'tax_net']);

        self::assertSame(
            $result->totals['tax_net']->money()->toResponseString(),
            $result->totals['tax_collected']->money()
                ->minus($result->totals['tax_paid']->money())
                ->toResponseString(),
            'The net position must reconcile to the two sides it is made of.',
        );
    }

    #[Test]
    public function a_credit_note_reverses_the_tax_it_cancelled_instead_of_adding_to_it(): void
    {
        $result = $this->ask(['tax_collected']);

        // 50 + 20 + 0 + 10 would be 80.000 if the credit note were added rather than reversed.
        self::assertNotSame('80.000', $this->money($result->totals['tax_collected']));
        self::assertSame('60.000', $this->money($result->totals['tax_collected']));
    }

    #[Test]
    public function an_unposted_document_contributes_nothing(): void
    {
        $result = $this->ask(['tax_collected', 'tax_line_count']);

        // The draft carries 999.000 of tax. Posted tax alone is 60.000.
        self::assertSame('60.000', $this->money($result->totals['tax_collected']));
        self::assertSame(6, $result->totals['tax_line_count']->value, 'The draft line must not even be counted.');
    }

    #[Test]
    public function a_document_dated_outside_the_period_contributes_nothing(): void
    {
        $result = $this->ask(['tax_collected']);

        self::assertSame('60.000', $this->money($result->totals['tax_collected']));

        $wider = $this->engine->run(
            $this->analyticsQuery(['tax_collected'], range: DateRange::of('2026-06-01', '2026-07-31')),
            $this->context(DateRange::of('2026-06-01', '2026-07-31')),
        );

        // 60.000 + the July invoice's 777.000.
        self::assertSame('837.000', $this->money($wider->totals['tax_collected']));
    }

    // ------------------------------------------------------- the switch's limits

    #[Test]
    public function the_tax_presentation_switch_does_not_move_a_tax_figure(): void
    {
        $excluding = $this->ask(['tax_collected', 'tax_net'], tax: TaxPresentation::EXCLUDING);
        $including = $this->ask(['tax_collected', 'tax_net'], tax: TaxPresentation::INCLUDING);
        $taxOnly = $this->ask(['tax_collected', 'tax_net'], tax: TaxPresentation::TAX_ONLY);

        foreach (['tax_collected' => '60.000', 'tax_net' => '40.000'] as $metric => $expected) {
            self::assertSame($expected, $this->money($excluding->totals[$metric]));
            self::assertSame($expected, $this->money($including->totals[$metric]), 'Asking to see sales including tax cannot change the tax itself.');
            self::assertSame($expected, $this->money($taxOnly->totals[$metric]));
        }
    }

    // ------------------------------------------------------------- dimensions

    #[Test]
    public function the_two_directions_separate_and_still_add_back_to_the_total(): void
    {
        $result = $this->ask(['tax_collected', 'tax_paid', 'taxable_base'], dimensions: ['tax_direction']);

        $collected = $this->rowByLabel($result, 'tax_direction', 'collected');
        $paid = $this->rowByLabel($result, 'tax_direction', 'paid');

        self::assertSame('60.000', $this->money($collected->metrics['tax_collected']));
        self::assertSame('0.000', $this->money($collected->metrics['tax_paid']));
        self::assertSame('1800.000', $this->money($collected->metrics['taxable_base']));

        self::assertSame('0.000', $this->money($paid->metrics['tax_collected']));
        self::assertSame('20.000', $this->money($paid->metrics['tax_paid']));
        self::assertSame('400.000', $this->money($paid->metrics['taxable_base']));
    }

    #[Test]
    public function grouping_by_rate_names_each_tax_odoo_posted(): void
    {
        $result = $this->ask(['tax_collected', 'tax_paid', 'taxable_base'], dimensions: ['tax']);

        $standard = $this->rowByLabel($result, 'tax', 'VAT 5%');
        $zero = $this->rowByLabel($result, 'tax', 'VAT 0% (Export)');
        $purchase = $this->rowByLabel($result, 'tax', 'VAT 5% (Purchases)');

        self::assertSame('60.000', $this->money($standard->metrics['tax_collected']));
        self::assertSame('1200.000', $this->money($standard->metrics['taxable_base']));

        self::assertSame('0.000', $this->money($zero->metrics['tax_collected']));
        self::assertSame('600.000', $this->money($zero->metrics['taxable_base']));

        self::assertSame('20.000', $this->money($purchase->metrics['tax_paid']));
        self::assertSame('400.000', $this->money($purchase->metrics['taxable_base']));
    }

    #[Test]
    public function a_zero_rated_sale_keeps_its_base_rather_than_disappearing(): void
    {
        $result = $this->ask(['tax_collected', 'taxable_base', 'tax_line_count'], dimensions: ['tax_classification']);

        $zero = $this->rowByLabel($result, 'tax_classification', 'zero_or_exempt');

        self::assertSame('0.000', $this->money($zero->metrics['tax_collected']));
        self::assertSame('600.000', $this->money($zero->metrics['taxable_base']), 'A zero rate still has a base, and a return asks for it.');
        self::assertSame(1, $zero->metrics['tax_line_count']->value);
    }

    #[Test]
    public function a_tax_the_owner_has_not_categorised_groups_as_unknown_until_they_do(): void
    {
        $before = $this->ask(['tax_collected'], dimensions: ['tax_category']);

        self::assertSame(
            ['unknown'],
            array_values(array_unique(array_map(static fn (ResultRow $row): string => (string) $row->labels['tax_category'], $before->rows))),
            'Nothing is categorised yet, so everything must read as unknown.',
        );

        DB::table('tax_category_assignments')->insert([
            'company_id' => $this->companyId,
            'tax_id' => $this->standardTax,
            'category' => 'standard',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $after = $this->ask(['tax_collected'], dimensions: ['tax_category']);

        self::assertSame('60.000', $this->money($this->rowByLabel($after, 'tax_category', 'standard')->metrics['tax_collected']));
        self::assertSame('0.000', $this->money($this->rowByLabel($after, 'tax_category', 'unknown')->metrics['tax_collected']));
    }

    #[Test]
    public function grouping_by_fiscal_position_separates_the_export_documents(): void
    {
        $result = $this->ask(['tax_collected', 'taxable_base'], dimensions: ['fiscal_position']);

        $domestic = $this->rowByLabel($result, 'fiscal_position', 'Domestic (Kuwait)');
        $export = $this->rowByLabel($result, 'fiscal_position', 'Export');
        $none = $this->rowByLabel($result, 'fiscal_position', 'None recorded');

        // INV-1 less CN-1.
        self::assertSame('40.000', $this->money($domestic->metrics['tax_collected']));
        self::assertSame('800.000', $this->money($domestic->metrics['taxable_base']));

        // INV-2's two lines.
        self::assertSame('20.000', $this->money($export->metrics['tax_collected']));
        self::assertSame('1000.000', $this->money($export->metrics['taxable_base']));

        // The two supplier documents carry no position, which is reported as such.
        self::assertSame('400.000', $this->money($none->metrics['taxable_base']));
    }

    #[Test]
    public function the_rows_of_an_additive_tax_metric_add_up_to_its_total(): void
    {
        $grouped = $this->ask(['tax_collected', 'tax_paid', 'taxable_base'], dimensions: ['tax']);
        $total = $this->ask(['tax_collected', 'tax_paid', 'taxable_base']);

        foreach (['tax_collected', 'tax_paid', 'taxable_base'] as $metric) {
            $sum = null;

            foreach ($grouped->rows as $row) {
                $value = $row->metrics[$metric]->money();
                $sum = $sum === null ? $value : $sum->plus($value);
            }

            self::assertNotNull($sum);
            self::assertSame(
                $total->totals[$metric]->money()->toResponseString(),
                $sum->toResponseString(),
                $metric.' is additive, so its rows must add to its total.',
            );
        }
    }

    // ----------------------------------------------------------- permissions

    #[Test]
    public function a_reader_without_the_finance_permission_cannot_ask_for_tax(): void
    {
        $reader = $this->userWith(['dashboard.view', 'sales.view'], [$this->companyId]);

        try {
            $this->analyticsQuery(['tax_collected'], user: $reader);
            self::fail('Expected the tax metric to be refused for a reader with no finance permission.');
        } catch (InvalidAnalyticsQuery $e) {
            self::assertSame(403, $e->status);
            self::assertStringContainsString('tax_collected', $e->getMessage());
        }
    }

    // --------------------------------------------------------------- helpers

    /** @param list<string> $metrics @param list<string> $dimensions */
    private function ask(
        array $metrics,
        array $dimensions = [],
        string $tax = TaxPresentation::EXCLUDING,
    ): QueryResult {
        return $this->engine->run(
            $this->analyticsQuery($metrics, $dimensions, $tax),
            $this->context($this->range()),
        );
    }

    /** @param list<string> $metrics @param list<string> $dimensions */
    private function analyticsQuery(
        array $metrics,
        array $dimensions = [],
        string $tax = TaxPresentation::EXCLUDING,
        ?User $user = null,
        ?DateRange $range = null,
    ): AnalyticsQuery {
        return AnalyticsQuery::fromArray([
            'metrics' => $metrics,
            'dimensions' => $dimensions,
            'limit' => 50,
            'tax' => $tax,
        ], $user ?? $this->user, $range ?? $this->range());
    }

    private function context(DateRange $range): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
            $range,
            'KWD',
        );
    }

    private function range(): DateRange
    {
        return DateRange::of('2026-06-01', '2026-06-30');
    }

    private function money(Metric $metric): string
    {
        self::assertNotNull($metric->money(), 'Expected a money figure, got '.$metric->state.'.');

        return $metric->money()->toResponseString();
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

    private function taxGroup(int $odooId, string $name): int
    {
        return (int) DB::table('tax_groups')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'country_code' => 'KW',
            'sequence' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function tax(int $odooId, string $name, string $use, string $amount, string $classification, int $groupId): int
    {
        return (int) DB::table('taxes')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'type_tax_use' => $use,
            'amount_type' => 'percent',
            'amount' => $amount,
            'tax_group_id' => $groupId,
            'tax_group_odoo_id' => 400,
            'classification' => $classification,
            'country_code' => 'KW',
            'active' => true,
            'sequence' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function fiscalPosition(int $odooId, string $name): int
    {
        return (int) DB::table('fiscal_positions')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'country_code' => 'KW',
            'auto_apply' => true,
            'vat_required' => false,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function invoice(int $odooId, string $name, string $type, string $date, string $state, ?int $fiscalPositionId): int
    {
        return (int) DB::table('invoices')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'move_type' => $type,
            'state' => $state,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'invoice_date' => $date,
            'date' => $date,
            'fiscal_position_id' => $fiscalPositionId,
            'fiscal_position_odoo_id' => $fiscalPositionId === null ? null : 420,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function taxLine(
        int $invoiceId,
        int $moveOdooId,
        int $taxId,
        int $groupId,
        string $name,
        string $base,
        string $amount,
        string $moveType,
        string $moveState,
        string $date,
        int $sign,
    ): void {
        static $odooId = 70000;

        DB::table('invoice_taxes')->insert([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$odooId,
            'invoice_id' => $invoiceId,
            'move_odoo_id' => $moveOdooId,
            'company_id' => $this->companyId,
            'tax_id' => $taxId,
            'tax_odoo_id' => $taxId,
            'tax_group_id' => $groupId,
            'tax_group_odoo_id' => 400,
            'name' => $name,
            'base_amount_company' => $base,
            'tax_amount_company' => $amount,
            'tax_amount' => $amount,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'move_type' => $moveType,
            'move_state' => $moveState,
            'invoice_date' => $date,
            'sign' => $sign,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
