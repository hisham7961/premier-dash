<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Intelligence\FactSource;
use App\Domain\Money\RateCalendar;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Models\CurrencyRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A tax report says which currency the column beside the sentence is in.
 *
 * The tax reports are the one family where recording currency and presentation currency are not
 * interchangeable. Odoo records the taxable base and the tax in the company's own currency, and a
 * VAT or excise return is filed in that currency — but these reports answer the reader's currency
 * filter and convert, each document at the rate for its own date.
 *
 * `tax_summary` used to say, under the converted figure, that it was "read in the company
 * currency". The arithmetic was right and the label was wrong, which is worse than either: an owner
 * reading 612.50 AED under a sentence promising Kuwaiti dinars can take a converted figure for a
 * filing-ready one. The other nine analysis reports in the section converted and said nothing at
 * all.
 */
final class TaxReportMethodologyTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $connectionId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->companyId = $first->id;
        $this->connectionId = $connection->id;
    }

    /**
     * Every converting tax report names the conversion.
     *
     * Asserted over the catalogue rather than over a list of ten ids, so a tax report added
     * tomorrow with the currency filter left at its default cannot ship silent.
     */
    #[Test]
    public function every_tax_report_that_converts_says_so(): void
    {
        $converting = array_filter(
            ReportCatalogue::all(),
            static fn (ReportDefinition $report): bool => $report->source === FactSource::TAX_LINES
                && $report->respondsToCurrency,
        );

        self::assertGreaterThanOrEqual(10, count($converting),
            'the tax analysis reports were not found; the filter is wrong');

        foreach ($converting as $report) {
            self::assertStringContainsString('reporting currency', $report->methodologyFor('en'),
                "The '{$report->id}' report converts into the reader's reporting currency and its "
                .'methodology does not say so.');
            self::assertStringContainsString('company', $report->methodologyFor('en'),
                "The '{$report->id}' report does not say that a return is filed in the company's "
                .'own currency, which is the reason the distinction matters here.');
            self::assertStringContainsString('عملة العرض', $report->methodologyFor('ar'),
                "The '{$report->id}' report says nothing about the conversion in Arabic.");
        }
    }

    /** And no tax report claims the column is in the company currency when it is not. */
    #[Test]
    public function no_converting_tax_report_claims_the_column_is_the_company_currency(): void
    {
        foreach (ReportCatalogue::all() as $report) {
            if ($report->source !== FactSource::TAX_LINES || ! $report->respondsToCurrency) {
                continue;
            }

            self::assertStringNotContainsString('read in the company currency', $report->methodologyFor('en'),
                "The '{$report->id}' report converts, so it cannot describe its own column as "
                .'being read in the company currency.');
        }
    }

    /**
     * The paired behaviour: the figure really is converted, under the corrected sentence.
     *
     * 50.000 KWD of tax at 12.25 AED to the dinar is 612.50 AED. The conversion is correct and was
     * never the defect; this case pins the figure to the sentence so that neither can be changed
     * without the other being considered.
     */
    #[Test]
    public function the_summary_converts_into_the_reporting_currency_the_reader_asked_for(): void
    {
        $this->postedTaxLine();

        $kwd = $this->report('tax_summary', 'KWD');
        self::assertSame('50.000', $kwd->json('data.totals.tax_collected.value'));
        self::assertSame('KWD', $kwd->json('meta.currency'));

        $aed = $this->report('tax_summary', 'AED');
        self::assertSame('612.50', $aed->json('data.totals.tax_collected.value'));
        self::assertSame('AED', $aed->json('meta.currency'));

        $methodology = (string) $aed->json('meta.methodology');

        self::assertStringNotContainsString('read in the company currency', $methodology);
        self::assertStringContainsString('reporting currency you selected', $methodology);
        self::assertStringContainsString('filed in the company', $methodology);
    }

    private function report(string $report, string $currency)
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        return $this->getJson('/api/v1/reports/'.$report.'?'.http_build_query([
            'start' => '2026-06-01',
            'end' => '2026-06-30',
            'range' => 'custom',
            'currency' => $currency,
        ]))->assertOk();
    }

    /** One posted customer invoice in KWD carrying 50.000 of tax on a base of 1,000.000. */
    private function postedTaxLine(): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'company_id' => null,
            'currency_code' => 'AED',
            'base_currency_code' => 'KWD',
            'rate_date' => '2026-06-01',
            'rate' => '12.250000000000',
            'inverse_rate' => '0.081632653061',
            'source' => 'test',
        ]);

        RateCalendar::make()->rebuild();

        $group = DB::table('tax_groups')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 400,
            'company_id' => $this->companyId,
            'name' => 'VAT',
            'country_code' => 'KW',
            'sequence' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tax = DB::table('taxes')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 410,
            'company_id' => $this->companyId,
            'tax_group_id' => $group,
            'tax_group_odoo_id' => 400,
            'name' => 'VAT 5%',
            'type_tax_use' => 'sale',
            'classification' => 'rated',
            'amount_type' => 'percent',
            'amount' => '5.000000',
            'active' => true,
            'sequence' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $invoice = DB::table('invoices')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9201,
            'company_id' => $this->companyId,
            'name' => 'INV-K1',
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'partner_odoo_id' => 901,
            'commercial_partner_odoo_id' => 901,
            'partner_name' => 'Gulf Trading',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '1000.000',
            'amount_tax' => '50.000',
            'amount_total' => '1050.000',
            'amount_untaxed_signed' => '1000.000',
            'amount_total_signed' => '1050.000',
            'invoice_date' => '2026-06-05',
            'date' => '2026-06-05',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('invoice_taxes')->insert([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 71001,
            'invoice_id' => $invoice,
            'move_odoo_id' => 9201,
            'company_id' => $this->companyId,
            'tax_id' => $tax,
            'tax_odoo_id' => 410,
            'tax_group_id' => $group,
            'tax_group_odoo_id' => 400,
            'name' => 'VAT 5%',
            'base_amount_company' => '1000.000000',
            'tax_amount_company' => '50.000000',
            'tax_amount' => '50.000000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'invoice_date' => '2026-06-05',
            'sign' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
