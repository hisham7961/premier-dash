<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\Definition\StatusLabels;
use App\Domain\Reporting\ReportFile;
use App\Domain\Tax\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The tax section of the Reports Centre, over a ledger small enough to add up by hand.
 *
 * One company, KWD, three decimals. Four posted documents in June 2026 and one line that was
 * synchronised before this mirror read tax references at all:
 *
 *   INV-1  out_invoice  5 Jun  Gulf Trading   VAT 5%           base 1,000.000  tax 50.000
 *   INV-2  out_invoice  9 Jun  Desert Markets VAT 0% (Export)  base   600.000  tax  0.000
 *   CN-1   out_refund  14 Jun  Gulf Trading   VAT 5%           base   200.000  tax 10.000
 *   BILL-1 in_invoice  11 Jun  Harbour Supply VAT 5% Purchases base   500.000  tax 25.000
 *
 *   INV-3  out_invoice 16 Jun  Gulf Trading   — one line with no tax recorded (net 300.000)
 *                                             — one line whose taxes were never read (120.000)
 *
 *   Tax collected  50 + 0 - 10 = 40.000      Tax paid  25.000      Net  15.000
 *
 * INV-1's header deliberately says 55.000 where its tax line says 50.000, so the
 * reconciliation report has something real to report.
 */
final class TaxReportsTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $connectionId;

    private int $standardTax;

    private int $zeroTax;

    private int $purchaseTax;

    private int $vatGroup;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->companyId = $first->id;
        $this->connectionId = $connection->id;

        $group = $this->taxGroup(400, 'VAT');
        $this->vatGroup = $group;
        $this->standardTax = $this->tax(410, 'VAT 5%', 'sale', 'rated', $group);
        $this->zeroTax = $this->tax(411, 'VAT 0% (Export)', 'sale', 'zero_or_exempt', $group);
        $this->purchaseTax = $this->tax(412, 'VAT 5% (Purchases)', 'purchase', 'rated', $group);

        // A header that disagrees with its own tax line, on purpose.
        $inv1 = $this->invoice(9101, 'INV-1', 'out_invoice', '2026-06-05', 'Gulf Trading', 901, headerTax: '55.000');
        $this->taxLine($inv1, 9101, $this->standardTax, $group, 'VAT 5%', '1000.000000', '50.000000', 'out_invoice', '2026-06-05', 1);

        $inv2 = $this->invoice(9102, 'INV-2', 'out_invoice', '2026-06-09', 'Desert Markets', 902, headerTax: '0.000');
        $this->taxLine($inv2, 9102, $this->zeroTax, $group, 'VAT 0% (Export)', '600.000000', '0.000000', 'out_invoice', '2026-06-09', 1);

        $cn1 = $this->invoice(9103, 'CN-1', 'out_refund', '2026-06-14', 'Gulf Trading', 901, headerTax: '10.000');
        $this->taxLine($cn1, 9103, $this->standardTax, $group, 'VAT 5%', '200.000000', '10.000000', 'out_refund', '2026-06-14', -1);

        $bill = $this->invoice(9104, 'BILL-1', 'in_invoice', '2026-06-11', 'Harbour Supply', 903, headerTax: '25.000');
        $this->taxLine($bill, 9104, $this->purchaseTax, $group, 'VAT 5% (Purchases)', '500.000000', '25.000000', 'in_invoice', '2026-06-11', 1);

        $inv3 = $this->invoice(9105, 'INV-3', 'out_invoice', '2026-06-16', 'Gulf Trading', 901, headerTax: '0.000');
        $this->invoiceLine($inv3, 9105, 'Consultancy', '300.000', '2026-06-16', taxes: '[]');
        $this->invoiceLine($inv3, 9105, 'Delivery charge', '120.000', '2026-06-16', taxes: null);

        $this->owner = $this->userWithEverything([$this->companyId]);
        Sanctum::actingAs($this->owner);
    }

    // --------------------------------------------------------------- catalogue

    #[Test]
    public function the_tax_section_is_offered_with_its_reports(): void
    {
        $response = $this->getJson('/api/v1/reports')->assertOk();

        $section = collect($response->json('data'))->firstWhere('id', 'tax');

        self::assertNotNull($section, 'The Centre must offer a tax section.');
        self::assertSame('الضريبة', $section['label_ar']);

        $ids = array_column($section['reports'], 'id');

        foreach ([
            'tax_summary', 'tax_over_time', 'tax_by_rate', 'tax_by_group', 'tax_by_category',
            'tax_as_recorded', 'tax_by_customer', 'tax_by_supplier', 'tax_by_fiscal_position',
            'zero_rated_sales', 'untaxed_sales', 'tax_documents', 'tax_reconciliation',
            'tax_settings_review',
        ] as $id) {
            self::assertContains($id, $ids, "The tax section must offer '{$id}'.");
        }
    }

    #[Test]
    public function a_reader_without_the_finance_permission_is_not_shown_the_tax_section(): void
    {
        Sanctum::actingAs($this->userWith(['reports.view', 'dashboard.view', 'sales.view'], [$this->companyId]));

        $ids = collect($this->getJson('/api/v1/reports')->assertOk()->json('data'))
            ->flatMap(static fn (array $section): array => array_column($section['reports'], 'id'))
            ->all();

        self::assertNotContains('tax_summary', $ids);
        self::assertNotContains('tax_documents', $ids);
    }

    // ----------------------------------------------------------------- figures

    #[Test]
    public function the_summary_adds_up_the_tax_odoo_posted(): void
    {
        $totals = $this->report('tax_summary')->json('data.totals');

        self::assertSame('40.000', $totals['tax_collected']['value']);
        self::assertSame('25.000', $totals['tax_paid']['value']);
        self::assertSame('15.000', $totals['tax_net']['value']);
        self::assertSame(4, $totals['tax_line_count']['value']);

        /*
         * The two bases, separately — and this assertion used to read
         * `assertSame('1900.000', $totals['taxable_base']['value'])` with a comment calling
         * 1,000 + 600 - 200 on the sales side and 500 on the purchase side a single figure.
         * It is not one. 1,900 is the base of nothing: 40 of tax collected over it implies
         * 2.1%, and no document here carried that rate. The rows of this report were always
         * grouped by direction and so were always right; the totals row added the sides.
         *
         * Hand-computed from the four seeded lines, which is the only reason these numbers
         * can contradict the code: sales 1,000 + 600 - 200 = 1,400, purchases 500. 40 over
         * 1,400 is 2.86% across a 5% line, a 0% line and a 5% credit note, and 25 over 500
         * is exactly the 5% the bill carried.
         */
        self::assertSame('1400.000', $totals['taxable_base_collected']['value']);
        self::assertSame('500.000', $totals['taxable_base_paid']['value']);
        self::assertArrayNotHasKey('taxable_base', $totals, 'the mixed base is gone, not hidden');
    }

    #[Test]
    public function the_customer_report_is_the_customer_side_and_cannot_be_widened(): void
    {
        $response = $this->report('tax_by_customer');

        $names = array_map(static fn (array $row): string => (string) $row['labels']['counterparty'], $response->json('data.rows'));

        self::assertContains('Gulf Trading', $names);
        self::assertContains('Desert Markets', $names);
        self::assertNotContains('Harbour Supply', $names, 'A supplier has no place in the customer side of the tax ledger.');

        // The narrowing is part of the report, not a chip the reader set, so it travels with
        // the definition the answer was produced from — including into exports and deliveries.
        self::assertSame(['collected'], $response->json('meta.definition.filters.tax_direction'));

        // Gulf Trading: 50.000 charged less the 10.000 reversed.
        $gulf = $this->rowFor($response->json('data.rows'), 'counterparty', 'Gulf Trading');
        self::assertSame('40.000', $gulf['metrics']['tax_collected']['value']);
        self::assertSame('800.000', $gulf['metrics']['taxable_base']['value']);
    }

    #[Test]
    public function the_supplier_report_is_the_other_side(): void
    {
        $response = $this->report('tax_by_supplier');

        $names = array_map(static fn (array $row): string => (string) $row['labels']['counterparty'], $response->json('data.rows'));

        self::assertSame(['Harbour Supply'], $names);
        self::assertSame(['paid'], $response->json('meta.definition.filters.tax_direction'));
        self::assertSame('25.000', $response->json('data.rows.0.metrics.tax_paid.value'));
    }

    #[Test]
    public function a_zero_rated_supply_and_a_supply_with_no_tax_are_different_reports(): void
    {
        $zeroRated = $this->report('zero_rated_sales');

        self::assertSame(['VAT 0% (Export)'], array_map(
            static fn (array $row): string => (string) $row['labels']['tax'],
            $zeroRated->json('data.rows'),
        ));
        self::assertSame('600.000', $zeroRated->json('data.rows.0.metrics.taxable_base.value'));
        self::assertSame('0.000', $zeroRated->json('data.rows.0.metrics.tax_collected.value'));

        $untaxed = $this->report('untaxed_sales');
        $lines = $untaxed->json('data.rows');

        self::assertCount(2, $lines, "INV-3's two lines, and nothing from the zero-rated invoice.");

        $documents = array_column($lines, 'document');
        self::assertSame(['INV-3', 'INV-3'], $documents);
        self::assertNotContains('INV-2', $documents, 'A zero-rated supply carries a tax; it is not an untaxed supply.');

        /*
         * Odoo's third customer document type. A counter business raises `out_receipt` rather
         * than `out_invoice`, and the report was filtered to two of the three — so its whole
         * counter trade was never examined, and a short list read as evidence that the untaxed
         * supplies were accounted for. The receipt is mirrored, posted and in every tax figure.
         */
        $receipt = $this->invoice(9106, 'RCPT-1', 'out_receipt', '2026-06-18', 'Counter Sale', 904, headerTax: '0.000');
        $this->invoiceLine($receipt, 9106, 'Counter goods', '150.000', '2026-06-18', taxes: '[]', moveType: 'out_receipt');

        $withReceipt = collect($this->report('untaxed_sales')->json('data.rows'))
            ->keyBy(static fn (array $row): string => (string) $row['product'])
            ->all();

        self::assertArrayHasKey('Counter goods', $withReceipt, 'A sales receipt is a customer document.');
        self::assertSame('none', $withReceipt['Counter goods']['tax_state']);
        self::assertSame('150.000', $withReceipt['Counter goods']['net']);

        // And it is called what it is. The Type cell used to test for one refund type and call
        // everything else an invoice, so a receipt was printed as "Invoice".
        self::assertSame('receipt', $withReceipt['Counter goods']['type']);
        self::assertSame('Receipt', StatusLabels::label(StatusLabels::DOCUMENT_TYPE, 'receipt', false));
        self::assertSame('إيصال', StatusLabels::label(StatusLabels::DOCUMENT_TYPE, 'receipt', true));
    }

    #[Test]
    public function a_line_whose_taxes_were_never_read_is_not_reported_as_untaxed(): void
    {
        $lines = collect($this->report('untaxed_sales')->json('data.rows'))
            ->keyBy(static fn (array $row): string => (string) $row['product'])
            ->all();

        self::assertSame('none', $lines['Consultancy']['tax_state']);
        self::assertSame('unread', $lines['Delivery charge']['tax_state']);

        // The code is what the row carries; the words come from the shared table that the
        // web, the phone and the export files all read, so all three say the same thing.
        self::assertSame('None recorded', StatusLabels::label(StatusLabels::LINE_TAX_STATE, 'none', false));
        self::assertSame('لم تقرأها هذه النسخة', StatusLabels::label(StatusLabels::LINE_TAX_STATE, 'unread', true));
    }

    /** The cost of a sale carries no tax either, so a line of no known kind is no sale nobody taxed. */
    #[Test]
    public function a_line_that_may_be_the_cost_of_a_sale_is_listed_as_that_and_counted_beside_the_list(): void
    {
        self::assertSame([], $this->report('untaxed_sales')->json('meta.remarks'), 'every line here is of a known kind');

        $invoice = $this->invoice(9107, 'INV-4', 'out_invoice', '2026-06-20', 'Gulf Trading', 901, headerTax: '0.000');
        $this->invoiceLine($invoice, 9107, 'Goods', '80.000', '2026-06-20', taxes: '[]', kind: null);
        $this->invoiceLine($invoice, 9107, 'Goods taxed nowhere yet', '70.000', '2026-06-20', taxes: null, kind: null);

        $report = $this->report('untaxed_sales');
        $states = collect($report->json('data.rows'))->pluck('tax_state', 'product')->all();

        self::assertEquals(
            ['Consultancy' => 'none', 'Delivery charge' => 'unread', 'Goods' => 'kind_unknown', 'Goods taxed nowhere yet' => 'kind_unknown'], $states,
        );
        self::assertCount(1, $report->json('meta.remarks'));
        self::assertStringContainsString('2 of these 4 lines', $report->json('meta.remarks.0.en'));
        self::assertStringContainsString('2 من هذه البنود الـ4', $report->json('meta.remarks.0.ar'));

        // The file outlives the screen, so it says the same of itself and of each of the two.
        $file = app(ReportFile::class)->build(
            ReportCatalogue::get('untaxed_sales'), ['from' => '2026-06-01', 'to' => '2026-06-30', 'currency' => 'KWD'], $this->owner, 'en',
        );
        $said = array_count_values(array_map(static fn (array $row): string => (string) end($row), [...$file['rows']]));

        self::assertSame(2, $said[StatusLabels::label(StatusLabels::LINE_TAX_STATE, 'kind_unknown', false)]);
        self::assertStringContainsString('2 of these 4 lines', implode(' ', $file['notes']));
    }

    // ------------------------------------------------------------- the register

    #[Test]
    public function the_register_signs_a_credit_note_so_the_column_adds_to_the_periods_tax(): void
    {
        $rows = collect($this->report('tax_documents')->json('data.rows'))
            ->keyBy(static fn (array $row): string => (string) $row['document'])
            ->all();

        self::assertSame('50.000', $rows['INV-1']['tax_amount']);
        self::assertSame('-10.000', $rows['CN-1']['tax_amount'], 'A credit note subtracts here.');
        self::assertSame('-200.000', $rows['CN-1']['base']);

        self::assertSame('collected', $rows['INV-1']['direction']);
        self::assertSame('paid', $rows['BILL-1']['direction']);
        self::assertSame('zero_or_exempt', $rows['INV-2']['classification']);

        self::assertSame('Paid to suppliers', StatusLabels::label(StatusLabels::TAX_DIRECTION, 'paid', false));
        self::assertSame('مسجَّلة بصفر', StatusLabels::label(StatusLabels::TAX_CLASSIFICATION, 'zero_or_exempt', true));
    }

    /**
     * The rate on the register is Odoo's rate, and a line without one says which kind of
     * nothing it is.
     *
     * The register named the tax and showed its base and its amount, and no rate at all — so
     * the only way to read a rate off it was the tax's own name, which is a label somebody
     * typed, or the tax divided by its base, which is arithmetic this application would have
     * invented. Section 11 rules out both. What it leaves is the `amount` and `amount_type`
     * Odoo holds on the `account.tax` record, which is what this column now reports.
     *
     * Four lines, four different answers, and the interesting ones are the last three: a
     * recorded zero is a decision somebody made and reads as 0%, while a fixed amount, a
     * group and an unnamed tax have no rate to report and each says so in its own words.
     */
    #[Test]
    public function the_register_reports_the_rate_recorded_on_the_tax_and_names_the_absences(): void
    {
        $group = $this->taxGroup(401, 'Levies');
        $fixed = $this->tax(414, 'Stamp duty', 'purchase', 'fixed', $group, 'fixed', '2.5000');
        $container = $this->tax(415, 'Combined levy', 'sale', 'group', $group, 'group', '0.0000');

        $bill2 = $this->invoice(9106, 'BILL-2', 'in_invoice', '2026-06-18', 'Harbour Supply', 903, headerTax: '2.500');
        $this->taxLine($bill2, 9106, $fixed, $group, 'Stamp duty', '100.000000', '2.500000', 'in_invoice', '2026-06-18', 1);

        $inv4 = $this->invoice(9107, 'INV-4', 'out_invoice', '2026-06-19', 'Gulf Trading', 901, headerTax: '7.000');
        $this->taxLine($inv4, 9107, $container, $group, 'Combined levy', '140.000000', '7.000000', 'out_invoice', '2026-06-19', 1);

        // A line Odoo posted without naming its tax. The mirror holds the posting and has no
        // tax record to read a rate from, which is ignorance rather than a zero rate.
        $inv5 = $this->invoice(9108, 'INV-5', 'out_invoice', '2026-06-20', 'Gulf Trading', 901, headerTax: '3.000');
        $this->taxLine($inv5, 9108, null, null, 'Unnamed tax', '60.000000', '3.000000', 'out_invoice', '2026-06-20', 1);

        $rows = collect($this->report('tax_documents')->json('data.rows'))
            ->keyBy(static fn (array $row): string => (string) $row['document'])
            ->all();

        self::assertSame('5%', $rows['INV-1']['rate'], "Odoo's own 5.0000, without the stored decimals.");
        self::assertSame('0%', $rows['INV-2']['rate'], 'A rate recorded at zero is a recorded rate.');
        self::assertSame('fixed', $rows['BILL-2']['rate']);
        self::assertSame('group', $rows['INV-4']['rate']);
        self::assertSame('not_recorded', $rows['INV-5']['rate']);

        // The words the three absences are shown as, from the table the web, the phone and
        // the export files all read.
        self::assertSame('A fixed amount, not a rate', StatusLabels::label(StatusLabels::TAX_RATE, 'fixed', false));
        self::assertSame('A group of other taxes', StatusLabels::label(StatusLabels::TAX_RATE, 'group', false));
        self::assertSame('لا نسبة مسجَّلة', StatusLabels::label(StatusLabels::TAX_RATE, 'not_recorded', true));

        // And a percentage passes through the same table untranslated, because it is already
        // the same figure in both languages.
        self::assertSame('5%', StatusLabels::label(StatusLabels::TAX_RATE, '5%', true));
    }

    /**
     * "Tax by rate" still groups by the tax, and now says where the rate itself is read.
     *
     * The register gained a rate column and this report did not change, which is the right
     * call — it groups on the tax recorded in the journal item, because a rate edited after a
     * document was posted would otherwise regroup history — but nothing told the reader of a
     * report named "Tax by rate" where a rate had appeared. A genuine by-rate grouping would
     * need a `rate` dimension, and `DimensionRegistry` has none; until it does, the report
     * points at the column that answers the question.
     */
    #[Test]
    public function the_by_rate_report_groups_by_the_tax_and_points_at_the_registers_rate_column(): void
    {
        $meta = $this->report('tax_by_rate')->json('meta');

        self::assertSame(['tax'], $meta['dimensions'], 'Grouped by the tax somebody named, as before.');
        self::assertFalse(
            DimensionRegistry::has('rate'),
            'With a rate dimension this report could group by rate, and this test would be the wrong one.'
        );

        // The reason for grouping on the tax is still given.
        self::assertStringContainsString('not by the rate written on the tax today', $meta['methodology']);

        // And the reader is now told where a recorded rate can be read, in both languages.
        self::assertStringContainsString('Recorded rate', $meta['methodology']);
        self::assertStringContainsString('Tax line register', $meta['methodology']);
        self::assertStringContainsString('النسبة المسجَّلة', $meta['methodology_ar']);
        self::assertStringContainsString('سجل السطور الضريبية', $meta['methodology_ar']);

        // Named exactly as the register and its column are labelled, so the sentence sends the
        // reader somewhere that exists.
        $register = ReportCatalogue::get('tax_documents');
        self::assertSame('Tax line register', $register->label);
        self::assertSame('سجل السطور الضريبية', $register->labelAr);

        $rateColumn = collect($register->columns)->firstWhere('id', 'rate');
        self::assertNotNull($rateColumn);
        self::assertSame('Recorded rate', $rateColumn->label);
        self::assertSame('النسبة المسجَّلة', $rateColumn->labelAr);
    }

    /**
     * The rate column answers with a percentage or with one of three sentences, never a code.
     *
     * `TaxRate::label()`'s last arm said an amount type the mirror had never seen "arrives as
     * itself rather than as a guess at which of the others it resembles", and then returned
     * `not_recorded`, which is not itself. `StatusLabels::label()` does print an unknown code
     * verbatim, so returning the raw type would have done what that comment promised — but
     * what the register would then print is an Odoo technical identifier, in one language,
     * under a column headed "Recorded rate", in a report whose methodology promises three
     * named absences in both. The return is the right one; the comment was wrong, and the
     * invariant it should have stated is the one this test pins.
     */
    #[Test]
    public function the_recorded_rate_is_a_percentage_or_one_of_the_three_named_absences(): void
    {
        $answers = [];

        foreach ([
            'percent', 'division', 'fixed', 'group',
            // Amount types Odoo does not have today. A future one must not reach a reader as
            // a code, and must not be guessed into one of the absences by the look of its name.
            'percent_round', 'fixed_per_unit', 'code', '', 'FIXED',
        ] as $amountType) {
            foreach (['5.0000', '0.0000', '2.5000', null, 'not a number'] as $amount) {
                $label = TaxRate::label($amountType, $amount);
                $answers[$amountType.'/'.var_export($amount, true)] = $label;

                self::assertTrue(
                    in_array($label, TaxRate::ABSENT, true) || preg_match('/^-?\d+(\.\d+)?%$/', $label) === 1,
                    "'{$amountType}' with ".var_export($amount, true)." produced '{$label}', which is neither a percentage nor one of the three named absences."
                );
            }
        }

        // The specific answers that matter, so the invariant above cannot be met by returning
        // `not_recorded` for everything.
        self::assertSame('5%', $answers["percent/'5.0000'"]);
        self::assertSame('0%', $answers["percent/'0.0000'"], 'A recorded zero is a recorded rate.');
        self::assertSame('2.5%', $answers["division/'2.5000'"]);
        self::assertSame(TaxRate::NOT_RECORDED, $answers['percent/NULL'], 'A rate the instance never served.');
        self::assertSame(TaxRate::FIXED, $answers["fixed/'2.5000'"]);
        self::assertSame(TaxRate::GROUP, $answers["group/'0.0000'"]);
        self::assertSame(TaxRate::NOT_RECORDED, $answers["percent_round/'5.0000'"]);
        self::assertSame(TaxRate::NOT_RECORDED, $answers["FIXED/'2.5000'"], 'Matched exactly, not by resemblance.');
    }

    /**
     * Sorting by the rate column orders rates, and keeps the things that are not rates apart.
     *
     * The column was sortable on `taxes.amount` alone, which is the number the rate is read
     * from and not the rate: a group tax carries `0.0000` there, so it sorted among the
     * zero-rated supplies, and a fixed charge of `2.5000` Kuwaiti dinars per unit sorted
     * between 0% and 5% as though two and a half were a percentage. Ascending gave
     * 0%, group, fixed, 5%, not recorded.
     *
     * `taxes.amount` is nullable as well, since a rate the instance never served is stored as
     * an absence, so the three named absences now have two different values behind them and
     * must not be ordered on either. The sort is on the recorded percentage and on nothing
     * else: only `percent` and `division` rows carry one, the rest sort together at the end of
     * an ascending list and the start of a descending one, and the register's own tie-break
     * orders them among themselves.
     */
    #[Test]
    public function sorting_by_rate_orders_the_recorded_percentages_and_groups_the_absences(): void
    {
        $group = $this->taxGroup(402, 'Levies');
        $fixed = $this->tax(416, 'Stamp duty', 'purchase', 'fixed', $group, 'fixed', '2.5000');
        $container = $this->tax(417, 'Combined levy', 'sale', 'group', $group, 'group', '0.0000');
        // A percentage tax whose own amount the instance never served: it displays as an
        // absence, so it has to sort as one rather than wherever Postgres puts a null.
        $unread = $this->tax(418, 'Levy of unknown rate', 'sale', 'rated', $group, 'percent', amountUnread: true);

        $bill2 = $this->invoice(9116, 'BILL-2', 'in_invoice', '2026-06-18', 'Harbour Supply', 903, headerTax: '2.500');
        $this->taxLine($bill2, 9116, $fixed, $group, 'Stamp duty', '100.000000', '2.500000', 'in_invoice', '2026-06-18', 1);

        $inv4 = $this->invoice(9117, 'INV-4', 'out_invoice', '2026-06-19', 'Gulf Trading', 901, headerTax: '7.000');
        $this->taxLine($inv4, 9117, $container, $group, 'Combined levy', '140.000000', '7.000000', 'out_invoice', '2026-06-19', 1);

        $inv5 = $this->invoice(9118, 'INV-5', 'out_invoice', '2026-06-20', 'Gulf Trading', 901, headerTax: '3.000');
        $this->taxLine($inv5, 9118, $unread, $group, 'Levy of unknown rate', '60.000000', '3.000000', 'out_invoice', '2026-06-20', 1);

        // 0% is a recorded decision and belongs among the rates; 5% is on three documents.
        self::assertSame(
            ['0%', '5%', '5%', '5%', 'fixed', 'group', 'not_recorded'],
            $this->ratesSorted('asc'),
            'Ascending: the recorded percentages in order, then everything that has no rate.'
        );

        self::assertSame(
            ['fixed', 'group', 'not_recorded', '5%', '5%', '5%', '0%'],
            $this->ratesSorted('desc'),
            'Descending: the same three absences together, now at the head of the list.'
        );

        // The absences keep a stable order of their own — the register's `invoice_taxes.id`
        // tie-break — so a reader paging through them never sees a row twice.
        self::assertSame(
            ['BILL-2', 'INV-4', 'INV-5'],
            array_slice($this->documentsSorted('asc'), 4),
            'The three rows with no rate, in the register\'s own order.'
        );
        self::assertSame(
            ['BILL-2', 'INV-4', 'INV-5'],
            array_slice($this->documentsSorted('desc'), 0, 3),
        );
    }

    /**
     * The register's rate column, sorted.
     *
     * @return list<string>
     */
    private function ratesSorted(string $direction): array
    {
        return array_column($this->sortedRegister($direction), 'rate');
    }

    /**
     * The register's document column, sorted by rate.
     *
     * @return list<string>
     */
    private function documentsSorted(string $direction): array
    {
        return array_column($this->sortedRegister($direction), 'document');
    }

    /** @return list<array<string, mixed>> */
    private function sortedRegister(string $direction): array
    {
        return $this->getJson('/api/v1/reports/tax_documents?'.http_build_query([
            'start' => '2026-06-01',
            'end' => '2026-06-30',
            'range' => 'custom',
            'sort' => 'rate',
            'direction' => $direction,
        ]))->assertOk()->json('data.rows');
    }

    // ------------------------------------------------------- the reconciliation

    #[Test]
    public function the_reconciliation_shows_a_document_whose_header_and_lines_disagree(): void
    {
        $rows = $this->report('tax_reconciliation')->json('data.rows');

        // Largest difference first, and INV-1 is the only disagreement: 55.000 against 50.000.
        self::assertSame('INV-1', $rows[0]['document']);
        self::assertSame('55.000', $rows[0]['header_tax']);
        self::assertSame('50.000', $rows[0]['line_tax']);
        self::assertSame('5.000', $rows[0]['difference']);

        $others = collect($rows)->keyBy(static fn (array $row): string => (string) $row['document']);
        self::assertSame('0.000', $others['CN-1']['difference'], 'An unsigned header against an unsigned sum: a credit note is not a discrepancy.');
        self::assertSame('0.000', $others['BILL-1']['difference']);
    }

    /**
     * The report compares every document type the mirror holds, not four of the six.
     *
     * The sync reads all six move types, the tax mappers cover all six and `tax_collected`
     * counts receipts — so a reconciliation restricted to invoices and credit notes let an
     * owner read an empty or invoice-only list as "the headers and the lines agree everywhere"
     * before filing a return computed from figures that include receipts.
     */
    #[Test]
    public function a_receipt_whose_header_and_lines_disagree_is_reconciled_too(): void
    {
        $receipt = $this->invoice(9106, 'RCPT-1', 'out_receipt', '2026-06-18', 'Counter Sale', 904, headerTax: '30.000');
        $this->taxLine($receipt, 9106, $this->standardTax, $this->vatGroup, 'VAT 5%', '400.000000', '20.000000', 'out_receipt', '2026-06-18', 1);

        $rows = collect($this->report('tax_reconciliation')->json('data.rows'))
            ->keyBy(static fn (array $row): string => (string) $row['document'])
            ->all();

        self::assertArrayHasKey('RCPT-1', $rows, 'A receipt was never compared at all.');
        self::assertSame('30.000', $rows['RCPT-1']['header_tax']);
        self::assertSame('20.000', $rows['RCPT-1']['line_tax']);
        self::assertSame('10.000', $rows['RCPT-1']['difference']);

        // Largest difference first, and the receipt's 10.000 now outranks INV-1's 5.000.
        self::assertSame('RCPT-1', $this->report('tax_reconciliation')->json('data.rows.0.document'));

        // Not labelled "Invoice" by a Type cell that tested only for refunds.
        self::assertSame('receipt', $rows['RCPT-1']['type']);
    }

    // ------------------------------------------------------------- the review

    #[Test]
    public function the_settings_review_reports_a_disagreement_and_nothing_when_they_agree(): void
    {
        DB::table('company_tax_settings')->insert([
            'company_id' => $this->companyId,
            'registration_state' => 'not_registered',
            'presentation' => 'excluding',
            'show_tax_columns' => true,
            'reports_visible' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rows = $this->report('tax_settings_review')->json('data.rows');

        self::assertNotEmpty($rows, 'A company declared unregistered while Odoo posted tax for it is a disagreement.');
        self::assertSame('high', $rows[0]['severity'], 'The worst finding is reported first.');
        self::assertStringContainsString('tax', strtolower(implode(' ', array_column($rows, 'finding'))));

        // And the tax is still reported, because a local setting does not overrule the books.
        self::assertSame('40.000', $this->report('tax_summary')->json('data.totals.tax_collected.value'));

        DB::table('company_tax_settings')->where('company_id', $this->companyId)->update([
            'registration_state' => 'registered',
            'registered_from' => '2020-01-01',
        ]);

        $agreed = array_column($this->report('tax_settings_review')->json('data.rows'), 'severity');

        self::assertNotContains('high', $agreed, 'Once the declaration matches the books there is nothing to decide.');
    }

    // ------------------------------------------------------------ availability

    #[Test]
    public function a_company_with_no_posted_tax_is_told_why_rather_than_shown_an_empty_table(): void
    {
        DB::table('invoice_taxes')->delete();
        Cache::flush();

        $response = $this->report('tax_summary');

        self::assertFalse($response->json('meta.available'));
        self::assertSame([], $response->json('data.rows'));
        self::assertSame(['tax_lines'], $response->json('meta.missing_requirements'));
        self::assertStringContainsString('no tax', strtolower((string) $response->json('meta.unavailable_reason')));
        self::assertNotSame('', (string) $response->json('meta.unavailable_reason_ar'));

        // The columns still come back, so the reader sees what the report would have held.
        self::assertNotEmpty($response->json('data.columns'));
    }

    /**
     * Every report in the tax category says, in both languages, that it is not a return.
     *
     * §11 ends with a prohibition: *"Do not describe the resulting report as a legally
     * compliant tax return unless it has been independently validated for the specific
     * jurisdiction."* Fourteen reports are filed under the tax category and, when this was
     * checked, exactly one of them said so — `tax_summary`, in a sentence of its own —
     * while `docs/v2/TAX.md` and the requirements matrix both asserted the caveat travelled
     * with all fourteen. Thirteen reports, their payloads, their PDFs and their spreadsheets
     * carried a tax figure with nothing attached (TAX-01).
     *
     * The caveat now lives once, on `ReportDefinition::TAX_CAVEAT`, and `methodologyFor()`
     * attaches it. This test is what stops the next tax report from arriving without it.
     */
    #[Test]
    public function every_tax_report_says_it_is_not_a_return_in_both_languages(): void
    {
        $tax = array_filter(
            ReportCatalogue::all(),
            static fn (ReportDefinition $report): bool => $report->category === 'tax'
        );

        self::assertCount(15, $tax, 'The tax category, as docs/v2/TAX.md counts it.');

        $english = ReportDefinition::TAX_CAVEAT['en'];
        $arabic = ReportDefinition::TAX_CAVEAT['ar'];

        $without = [];

        foreach ($tax as $report) {
            $payload = $report->jsonSerialize();

            foreach ([
                'methodologyFor(en)' => $report->methodologyFor('en'),
                'methodologyFor(ar)' => $report->methodologyFor('ar'),
                'jsonSerialize.methodology' => (string) $payload['methodology'],
                'jsonSerialize.methodology_ar' => (string) $payload['methodology_ar'],
            ] as $where => $text) {
                $wanted = str_contains($where, 'ar') ? $arabic : $english;

                if (! str_contains($text, $wanted)) {
                    $without[] = $report->id.' · '.$where;
                }
            }

            // And the declared sentence is still there in front of it, so the caveat was
            // appended rather than substituted for the report's own account of itself.
            self::assertStringContainsString(
                rtrim($report->methodology),
                $report->methodologyFor('en'),
                $report->id.' lost its own methodology.'
            );
        }

        self::assertSame([], $without, 'Tax reports reaching a reader with no caveat attached.');
    }

    /**
     * A report outside the tax category is left alone.
     *
     * The counterfactual for the test above: if `methodologyFor()` appended the sentence
     * unconditionally, both tests would pass and every sales report would tell its reader it
     * was not a tax return.
     */
    #[Test]
    public function a_report_outside_the_tax_category_carries_no_such_caveat(): void
    {
        $sales = ReportCatalogue::get('sales_by_product');

        self::assertNotSame('tax', $sales->category);
        self::assertSame($sales->methodology, $sales->methodologyFor('en'));
        self::assertSame($sales->methodologyAr, $sales->methodologyFor('ar'));
        self::assertStringNotContainsString(
            ReportDefinition::TAX_CAVEAT['en'],
            $sales->methodologyFor('en')
        );
    }

    /**
     * The caveat reaches a reader of the API, not only a reader of the catalogue.
     *
     * `tax_by_rate`, because it is one of the thirteen that had nothing.
     */
    #[Test]
    public function the_caveat_travels_with_the_executed_report(): void
    {
        $meta = $this->report('tax_by_rate')->json('meta');

        self::assertStringContainsString(ReportDefinition::TAX_CAVEAT['en'], (string) $meta['methodology']);
        self::assertStringContainsString(ReportDefinition::TAX_CAVEAT['ar'], (string) $meta['methodology_ar']);
    }

    /**
     * Nothing reads the declared methodology where a reader will see it.
     *
     * Three places emit a methodology — the catalogue payload, the executed report's meta and
     * the footer of every export file — and TAX-01 happened because the caveat was a sentence
     * typed into one definition rather than a property of the category. A fourth emission site
     * reading `$report->methodology` directly would reintroduce it silently, so the accessor is
     * the only permitted reader outside the class that owns it.
     */
    #[Test]
    public function nothing_outside_the_definition_reads_a_methodology_without_the_caveat(): void
    {
        $offenders = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $path = str_replace(base_path().'/', '', $file->getPathname());

            if (str_ends_with($path, 'Definition/ReportDefinition.php')) {
                continue; // The class that owns both the property and the accessor.
            }

            foreach (file($file->getPathname()) as $number => $line) {
                if (preg_match('/->methodology(Ar)?\b/', $line) === 1) {
                    $offenders[] = $path.':'.($number + 1).' '.trim($line);
                }
            }
        }

        self::assertSame(
            [],
            $offenders,
            'Read the methodology through methodologyFor(), so the tax caveat cannot be dropped.'
        );
    }

    // --------------------------------------------------------------- helpers

    private function report(string $report): TestResponse
    {
        return $this->getJson('/api/v1/reports/'.$report.'?'.http_build_query([
            'start' => '2026-06-01',
            'end' => '2026-06-30',
            'range' => 'custom',
        ]))->assertOk();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function rowFor(array $rows, string $dimension, string $label): array
    {
        foreach ($rows as $row) {
            if (($row['labels'][$dimension] ?? null) === $label) {
                return $row;
            }
        }

        self::fail("No row labelled '{$label}'.");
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

    /**
     * @param  bool  $amountUnread  `taxes.amount` is nullable since the migration of 15 December
     *                              2026: a tax record the instance served without its amount stores the absence rather than
     *                              a zero. Passing true is how a test reaches that row, which `$amount` cannot express,
     *                              because null there means "use the default for this classification".
     */
    private function tax(
        int $odooId,
        string $name,
        string $use,
        string $classification,
        int $groupId,
        string $amountType = 'percent',
        ?string $amount = null,
        bool $amountUnread = false,
    ): int {
        return (int) DB::table('taxes')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'type_tax_use' => $use,
            'amount_type' => $amountType,
            'amount' => $amountUnread ? null : ($amount ?? ($classification === 'rated' ? '5.0000' : '0.0000')),
            'tax_group_id' => $groupId,
            'tax_group_odoo_id' => $odooId,
            'classification' => $classification,
            'active' => true,
            'sequence' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function invoice(int $odooId, string $name, string $type, string $date, string $partner, int $partnerOdooId, string $headerTax): int
    {
        return (int) DB::table('invoices')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'move_type' => $type,
            'state' => 'posted',
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId,
            'partner_name' => $partner,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_tax' => $headerTax,
            'invoice_date' => $date,
            'date' => $date,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function taxLine(
        int $invoiceId,
        int $moveOdooId,
        ?int $taxId,
        ?int $groupId,
        string $name,
        string $base,
        string $amount,
        string $moveType,
        string $date,
        int $sign,
    ): void {
        static $odooId = 71000;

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
            'move_state' => 'posted',
            'invoice_date' => $date,
            'sign' => $sign,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function invoiceLine(
        int $invoiceId,
        int $moveOdooId,
        string $name,
        string $net,
        string $date,
        ?string $taxes,
        string $moveType = 'out_invoice',
        ?string $kind = 'product',
    ): void {
        static $odooId = 72000;

        DB::table('invoice_items')->insert([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => ++$odooId,
            'invoice_id' => $invoiceId,
            'move_odoo_id' => $moveOdooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'quantity' => '1',
            'price_unit' => $net,
            'discount' => '0',
            'price_subtotal' => $net,
            'price_total' => $net,
            'currency_code' => 'KWD',
            'move_type' => $moveType,
            'move_state' => 'posted',
            'invoice_date' => $date,
            'sign' => 1,
            'display_type' => $kind,
            'tax_odoo_ids' => $taxes,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
