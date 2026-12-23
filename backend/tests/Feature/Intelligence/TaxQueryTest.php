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
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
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
        $result = $this->ask([
            'tax_collected', 'tax_paid', 'tax_net',
            'taxable_base', 'taxable_base_collected', 'taxable_base_paid',
            'tax_line_count',
        ]);

        self::assertSame('60.000', $this->money($result->totals['tax_collected']));
        self::assertSame('20.000', $this->money($result->totals['tax_paid']));
        self::assertSame('40.000', $this->money($result->totals['tax_net']));
        self::assertSame(6, $result->totals['tax_line_count']->value);

        /*
         * Three bases, and only two of them are the base of anything.
         *
         * Sales: 1,000 + 400 + 600 - 200 = 1,800. Purchases: 500 - 100 = 400. The engine still
         * serves the undirected sum, because a reader exploring volume may legitimately ask
         * for it and the metric's own description says what it is; what changed is that no
         * *report* prints it beside both sides at once, where 2,200 reads as the base the 60
         * of collected tax was charged on and implies a rate of 2.7% that no document carried.
         *
         * The identity is worth pinning: the two sides add to the whole, so neither directional
         * expression is quietly dropping a document type the undirected one picks up.
         */
        self::assertSame('1800.000', $this->money($result->totals['taxable_base_collected']));
        self::assertSame('400.000', $this->money($result->totals['taxable_base_paid']));
        self::assertSame('2200.000', $this->money($result->totals['taxable_base']));
    }

    /**
     * A tax that goes to two accounts, and one the buyer owes and recovers, are posted in parts, and Odoo
     * writes the whole base on every one of them.
     */
    #[Test]
    public function a_tax_posted_in_parts_is_charged_on_its_base_once(): void
    {
        $group = (int) DB::table('tax_groups')->where('odoo_id', 400)->value('id');
        $bases = ['taxable_base_collected', 'taxable_base_paid', 'taxable_base', 'tax_paid'];
        self::assertSame(['1800.000', '400.000', '2200.000', '20.000'], $this->each($bases));

        // Half of it may be recovered. The other half stays with the two expenses, each with its own share.
        $bill = $this->invoice(9010, 'BILL-2', 'in_invoice', '2026-06-22', 'posted', null);
        $on = fn (string $base, string $amount, int $part): int => $this->taxLine(
            $bill, 9010, $this->purchaseTax, $group, 'VAT 5% (Purchases)', $base, $amount, 'in_invoice', 'posted', '2026-06-22', 1, $part,
        );
        $first = $on('1000.000000', '25.000000', 71);
        $on('600.000000', '15.000000', 72);
        $on('400.000000', '10.000000', 72);
        self::assertSame(['1800.000', '1400.000', '3200.000', '70.000'], $this->each($bases));

        // The part that counts is every line of it. Without the first, the shares of the second add up to the same.
        DB::table('invoice_taxes')->where('id', $first)->update(['removed_at' => now()]);
        self::assertSame(['1800.000', '1400.000', '3200.000', '45.000'], $this->each($bases));

        // Owed and recovered: nothing is paid, on a base that is there once.
        $abroad = $this->invoice(9011, 'BILL-3', 'in_invoice', '2026-06-23', 'posted', null);
        $this->taxLine($abroad, 9011, $this->purchaseTax, $group, 'VAT 5% (Purchases)', '300.000000', '15.000000', 'in_invoice', 'posted', '2026-06-23', 1, 81);
        $this->taxLine($abroad, 9011, $this->purchaseTax, $group, 'VAT 5% (Purchases)', '300.000000', '-15.000000', 'in_invoice', 'posted', '2026-06-23', 1, 82);
        self::assertSame(['1800.000', '1700.000', '3500.000', '45.000'], $this->each($bases));

        // Two taxes on one document are two, each on a base of its own.
        $sale = $this->invoice(9012, 'INV-3', 'out_invoice', '2026-06-24', 'posted', null);
        $this->taxLine($sale, 9012, $this->standardTax, $group, 'VAT 5%', '50.000000', '2.500000', 'out_invoice', 'posted', '2026-06-24', 1, 91);
        $this->taxLine($sale, 9012, $this->zeroTax, $group, 'VAT 0% (Export)', '50.000000', '0.000000', 'out_invoice', 'posted', '2026-06-24', 1, 92);
        self::assertSame(['1900.000', '1700.000', '3600.000', '45.000'], $this->each($bases));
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

    /**
     * The same reconciliation where two currencies are converted into one.
     *
     * This is the case that made the figure worth deriving rather than summing. Each side is
     * converted from the currency it was posted in and rounded to the dinar's three places;
     * a net position summed in the database rounds its own single total once while the two
     * figures beside it round theirs separately, and the three part company by a thousandth.
     * An owner reading three columns and subtracting two of them must land on the third.
     */
    #[Test]
    public function the_three_figures_still_reconcile_once_a_second_currency_is_converted(): void
    {
        $emirates = Company::query()->where('currency_code', 'AED')->firstOrFail();

        $this->rate('AED', '12.25');

        $group = DB::table('tax_groups')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 500,
            'company_id' => $emirates->id,
            'name' => 'VAT (UAE)',
            'country_code' => 'AE',
            'sequence' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sale = $this->taxFor($emirates->id, 510, 'VAT 5% (UAE)', 'sale', $group);
        $purchase = $this->taxFor($emirates->id, 511, 'VAT 5% (UAE purchases)', 'purchase', $group);

        // 1,000.00 AED of output tax and 500.00 AED of input tax, at 12.25 to the dinar:
        // 81.633 and 40.816 KWD once each is converted and rounded to three places. Their
        // printed difference is 40.817; the difference of the unrounded internals rounds to
        // 40.816. This pair is the whole reason the figure is derived rather than summed.
        $inv = $this->invoiceFor($emirates->id, 9201, 'AE-INV-1', 'out_invoice', '2026-06-03', 'posted', null, 'AED');
        $this->taxLineFor($emirates->id, $inv, 9201, $sale, $group, 'VAT 5% (UAE)', '20000.00', '1000.00', 'out_invoice', 'posted', '2026-06-03', 1, 'AED');

        $bill = $this->invoiceFor($emirates->id, 9202, 'AE-BILL-1', 'in_invoice', '2026-06-03', 'posted', null, 'AED');
        $this->taxLineFor($emirates->id, $bill, 9202, $purchase, $group, 'VAT 5% (UAE purchases)', '10000.00', '500.00', 'in_invoice', 'posted', '2026-06-03', 1, 'AED');

        $user = $this->userWithEverything([$this->companyId, $emirates->id]);
        $this->actingAs($user);

        $result = app(QueryEngine::class)->run(
            AnalyticsQuery::fromArray([
                'metrics' => ['tax_collected', 'tax_paid', 'tax_net'],
                'dimensions' => ['company'],
                'limit' => 50,
            ], $user, $this->range()),
            MetricContext::from(
                app(CompanyContext::class)->resolve($user, [$this->companyId, $emirates->id]),
                $this->range(),
                'KWD',
            ),
        );

        // The figures as the reader sees them, which is what has to tie out. Subtracting the
        // Money objects instead would subtract their unrounded internals and come to 80.816,
        // which is the very discrepancy this metric is derived to avoid.
        $collected = BigDecimal::of($this->money($result->totals['tax_collected']));
        $paid = BigDecimal::of($this->money($result->totals['tax_paid']));

        self::assertSame(['AED', 'KWD'], $this->sorted($result->totals['tax_collected']->meta['currencies'] ?? []));

        // The Emirati company's own row, where the conversion happened.
        $uae = $this->rowByLabel($result, 'company', $emirates->name);
        self::assertSame('81.633', $this->money($uae->metrics['tax_collected']));
        self::assertSame('40.816', $this->money($uae->metrics['tax_paid']));
        self::assertSame('40.817', $this->money($uae->metrics['tax_net']), 'Summed in the database this row reads 40.816 and does not tie out.');

        self::assertSame(
            '80.817',
            (string) $collected->minus($paid),
            'The two printed figures: 141.633 collected less 60.816 paid.',
        );
        self::assertSame(
            (string) $collected->minus($paid),
            $this->money($result->totals['tax_net']),
            'The printed net must be the difference of the two printed figures, not of their unrounded internals.',
        );

        // And the same has to hold on every row, not only on the totals.
        foreach ($result->rows as $row) {
            self::assertSame(
                (string) BigDecimal::of($this->money($row->metrics['tax_collected']))
                    ->minus(BigDecimal::of($this->money($row->metrics['tax_paid']))),
                $this->money($row->metrics['tax_net']),
                'Row '.($row->labels['company'] ?? '?').' does not reconcile.',
            );
        }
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
        $breakdown = $this->ask(['tax_collected', 'tax_net'], tax: TaxPresentation::BREAKDOWN);

        foreach (['tax_collected' => '60.000', 'tax_net' => '40.000'] as $metric => $expected) {
            self::assertSame($expected, $this->money($excluding->totals[$metric]));
            self::assertSame($expected, $this->money($including->totals[$metric]), 'Asking to see sales including tax cannot change the tax itself.');
            self::assertSame($expected, $this->money($taxOnly->totals[$metric]));
            self::assertSame($expected, $this->money($breakdown->totals[$metric]));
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
    public function a_coded_grouping_carries_its_own_vocabulary(): void
    {
        // `collected` and `zero_or_exempt` are this application's words, not the business's.
        // A client cannot translate them without a table, and hard-coding that table in two
        // clients is how the two drift apart, so the answer carries it.
        $direction = $this->ask(['tax_collected'], dimensions: ['tax_direction']);
        $words = $direction->meta['dimension_values'] ?? null;

        self::assertIsArray($words);
        self::assertSame('Collected from customers', $words['tax_direction']['collected']['en']);
        self::assertSame('مدفوعة للموردين', $words['tax_direction']['paid']['ar']);

        $recorded = $this->ask(['tax_collected'], dimensions: ['tax_classification']);
        self::assertSame(
            ['rated', 'zero_or_exempt', 'fixed', 'group', 'unknown'],
            array_keys($recorded->meta['dimension_values']['tax_classification']),
        );

        // A grouping whose values are names the business wrote needs no vocabulary, and the
        // key is left out rather than sent empty: an empty PHP array encodes as a list, and a
        // client reading it as a dictionary would be handed the wrong type.
        $byCompany = $this->ask(['tax_collected'], dimensions: ['company']);
        self::assertArrayNotHasKey('dimension_values', $byCompany->meta);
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

    /** @param list<string> $metrics @return list<string> */
    private function each(array $metrics): array
    {
        $totals = $this->ask($metrics)->totals;

        return array_map(fn (string $metric): string => $this->money($totals[$metric]), $metrics);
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

    /** @param list<string> $values @return list<string> */
    private function sorted(array $values): array
    {
        sort($values);

        return array_values($values);
    }

    private function rate(string $currency, string $rate): void
    {
        foreach ([[$currency, 'KWD', $rate], ['KWD', $currency, (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp)]] as [$code, $base, $value]) {
            CurrencyRate::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'currency_code' => $code,
                'base_currency_code' => $base,
                'rate_date' => '2026-06-01',
                'rate' => $value,
                'inverse_rate' => (string) BigDecimal::one()->dividedBy($value, 12, RoundingMode::HalfUp),
                'source' => 'test',
            ]);
        }
    }

    private function taxFor(int $companyId, int $odooId, string $name, string $use, int $groupId): int
    {
        return (int) DB::table('taxes')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => $name,
            'type_tax_use' => $use,
            'amount_type' => 'percent',
            'amount' => '5.0000',
            'tax_group_id' => $groupId,
            'classification' => 'rated',
            'active' => true,
            'sequence' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function invoiceFor(int $companyId, int $odooId, string $name, string $type, string $date, string $state, ?int $position, string $currency): int
    {
        return (int) DB::table('invoices')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => $name,
            'move_type' => $type,
            'state' => $state,
            'currency_code' => $currency,
            'company_currency_code' => $currency,
            'invoice_date' => $date,
            'date' => $date,
            'fiscal_position_id' => $position,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function taxLineFor(
        int $companyId,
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
        string $currency,
    ): void {
        static $odooId = 73000;

        DB::table('invoice_taxes')->insert([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$odooId,
            'invoice_id' => $invoiceId,
            'move_odoo_id' => $moveOdooId,
            'company_id' => $companyId,
            'tax_id' => $taxId,
            'tax_odoo_id' => $taxId,
            'tax_group_id' => $groupId,
            'name' => $name,
            'base_amount_company' => $base,
            'tax_amount_company' => $amount,
            'tax_amount' => $amount,
            'currency_code' => $currency,
            'company_currency_code' => $currency,
            'move_type' => $moveType,
            'move_state' => $moveState,
            'invoice_date' => $date,
            'sign' => $sign,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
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
        ?int $part = null,
    ): int {
        static $odooId = 70000;

        return (int) DB::table('invoice_taxes')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$odooId,
            'invoice_id' => $invoiceId,
            'move_odoo_id' => $moveOdooId,
            'company_id' => $this->companyId,
            'tax_id' => $taxId,
            'tax_odoo_id' => $taxId,
            'tax_part_odoo_id' => $part,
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
