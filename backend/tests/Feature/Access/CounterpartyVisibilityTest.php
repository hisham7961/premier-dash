<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\DimensionPermissions;
use App\Domain\Access\Permissions;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A tax reader learns tax, not the customer book — and still gets their tax reports.
 *
 * **The owner took this decision on 2026-12-19.** `DimensionPermissions` classified
 * `counterparty` as deliberately open, with the reasoning written beside it: it is carried by
 * the tax sources alone, where the partner column holds a customer on an invoice and a supplier
 * on a bill, and gating it "would remove a column the tax reports are documented to carry". The
 * consequence, recorded as D4 of the pre-V4 review, is that a holder of `finance.view_tax`
 * without `sales.view_customers` could read customer and supplier names out of a tax
 * breakdown — the disclosure `customer` is gated for, reached through a narrower door.
 *
 * The decision is to gate it on `sales.view_customers` AND to keep the column, by the mechanism
 * this platform already has for something a reader may not see: it is withheld, with a stated
 * reason, and the report still runs. So there are two halves to prove and they pull in opposite
 * directions —
 *
 *  1. the narrower reader never receives a counterparty name, through any door: the grouping,
 *     the filter, a report, an optional swap on a report, or an export; and
 *  2. their tax reports still run, with the column named as withheld rather than silently gone,
 *     and the figures a return is filed from untouched.
 *
 * And the control: a reader holding both permissions — which the owner does — sees exactly what
 * they saw before this decision, names and all.
 *
 * The ledger is deliberately tiny: one posted sales invoice and one posted supplier bill, so
 * both sides of `counterparty` exist and both tax reports are available rather than refused for
 * want of data.
 */
final class CounterpartyVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMER = 'Al-Noor Medical Group';

    private const SUPPLIER = 'Harbour Supply';

    private int $companyId;

    private int $connectionId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $company] = $this->seedCompanies();
        $this->companyId = (int) $company->id;
        $this->connectionId = (int) $connection->id;

        $this->someTax();
    }

    /** The reader this decision is about: every tax figure, and not the customer book. */
    private function taxReader(): User
    {
        $user = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::REPORTS_VIEW,
            Permissions::REPORTS_EXPORT,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX,
            Permissions::TAX_VIEW_EXPOSURE,
            Permissions::TAX_EXPORT,
            Permissions::SALES_VIEW,
        ], [$this->companyId]);

        self::assertFalse(
            $user->hasPermission(Permissions::SALES_VIEW_CUSTOMERS),
            'the fixture only means anything if this reader really lacks the permission',
        );
        self::assertTrue($user->hasPermission(Permissions::FINANCE_VIEW_TAX));
        self::assertTrue($user->hasPermission(Permissions::TAX_VIEW_EXPOSURE));

        return $user;
    }

    /** The owner's own shape: the tax figures and the customer book. */
    private function taxReaderWithCustomers(): User
    {
        return $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::REPORTS_VIEW,
            Permissions::REPORTS_EXPORT,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX,
            Permissions::TAX_VIEW_EXPOSURE,
            Permissions::TAX_EXPORT,
            Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_CUSTOMERS,
        ], [$this->companyId]);
    }

    /** @return array<string, mixed> */
    private function engineQuery(array $extra = []): array
    {
        return [
            'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
            'companies' => [$this->companyId], 'metrics' => ['tax_collected'], ...$extra,
        ];
    }

    private function report(string $report, array $extra = []): TestResponse
    {
        return $this->getJson('/api/v1/reports/'.$report.'?'.http_build_query([
            'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
            'companies' => [$this->companyId], ...$extra,
        ]));
    }

    // ── 1. The gate ───────────────────────────────────────────────────────────────────────

    /**
     * The classification itself, which was `null` until the owner's decision.
     *
     * Asserted here as well as in `DimensionPermissionTest` because everything below depends
     * on it: without this line the rest of this file would pass by measuring nothing.
     */
    #[Test]
    public function counterparty_is_gated_on_customer_visibility(): void
    {
        self::assertSame(
            Permissions::SALES_VIEW_CUSTOMERS,
            DimensionPermissions::for('counterparty'),
            'counterparty was classified as deliberately open until 2026-12-19 (D4)',
        );

        // And it is the one dimension a declared report is withheld from rather than refused
        // over, which is the other half of the decision.
        self::assertTrue(DimensionPermissions::withheldFromReports('counterparty'));
        self::assertFalse(
            DimensionPermissions::withheldFromReports('customer'),
            'a customer ranking without its customers is not a report with something missing',
        );
    }

    #[Test]
    public function grouping_tax_by_counterparty_is_refused_to_a_tax_reader(): void
    {
        Sanctum::actingAs($this->taxReader());

        $this->postJson('/api/v1/analytics/query', $this->engineQuery(['dimensions' => ['counterparty']]))
            ->assertForbidden()
            ->assertJsonPath('error', 'forbidden')
            ->assertJsonStructure(['errors' => ['dimensions']]);
    }

    /** The same disclosure asked one id at a time, which is why the filter is gated too. */
    #[Test]
    public function filtering_tax_by_counterparty_is_refused_to_the_same_reader(): void
    {
        Sanctum::actingAs($this->taxReader());

        $this->postJson('/api/v1/analytics/query', $this->engineQuery(['filters' => ['counterparty' => ['1:901']]]))
            ->assertForbidden()
            ->assertJsonPath('error', 'forbidden')
            ->assertJsonStructure(['errors' => ['filters']]);
    }

    /** The control: holding both, the same question answers with the name it always did. */
    #[Test]
    public function a_reader_holding_both_still_gets_the_counterparty_breakdown(): void
    {
        Sanctum::actingAs($this->taxReaderWithCustomers());

        $rows = $this->postJson('/api/v1/analytics/query', $this->engineQuery(['dimensions' => ['counterparty']]))
            ->assertOk()
            ->json('data.rows');

        self::assertSame(self::CUSTOMER, $rows[0]['labels']['counterparty']);
        self::assertSame('50.000', $rows[0]['metrics']['tax_collected']['value']);
    }

    // ── 2. And the tax reports still run ──────────────────────────────────────────────────

    /**
     * The half the owner's decision turns on, for both reports that declare the grouping.
     *
     * `ReportDefinition::permits()` refuses a report outright over a grouping the reader may
     * not see — rightly, for `sales_by_customer`, which without its customers is one
     * undifferentiated row under a promising name. Had `counterparty` been gated and nothing
     * else changed, `tax_by_customer` and `tax_by_supplier` would have disappeared from a tax
     * reader's catalogue and answered 404, and the column the tax reports are documented to
     * carry would have taken the reports with it.
     */
    #[Test]
    public function the_two_tax_reports_that_group_by_counterparty_are_still_offered(): void
    {
        $narrow = $this->taxReader();
        $wide = $this->taxReaderWithCustomers();

        foreach (['tax_by_customer', 'tax_by_supplier'] as $id) {
            $report = ReportCatalogue::get($id);

            self::assertTrue($report->permits($narrow), "'{$id}' stopped being offered to a tax reader");
            self::assertTrue($report->permits($wide));

            // Dropped from the question rather than left in it to be refused by the engine.
            self::assertSame([], $report->dimensionsFor($narrow));
            self::assertSame(['counterparty'], $report->dimensionsFor($wide));

            // And named, in both languages, with the reason every client already translates.
            self::assertSame([[
                'id' => 'counterparty',
                'label' => 'Customer or supplier',
                'label_ar' => 'العميل أو المورّد',
                'reason' => 'not_permitted',
                'permission' => Permissions::SALES_VIEW_CUSTOMERS,
            ]], $report->withheldDimensionsFor($narrow));
            self::assertSame([], $report->withheldDimensionsFor($wide));
        }

        // The catalogue the reader is actually served, not only the definition.
        $offered = fn (User $user): array => array_map(
            static fn ($r): string => $r->id,
            ReportCatalogue::permitted($user),
        );

        self::assertContains('tax_by_customer', $offered($narrow));
        self::assertContains('tax_by_supplier', $offered($narrow));
    }

    /**
     * Run by the narrower reader: the figures arrive, the column does not, and the answer says
     * which column it is and why.
     */
    #[Test]
    public function the_tax_report_runs_for_the_narrower_reader_with_the_column_withheld(): void
    {
        Sanctum::actingAs($this->taxReader());

        $response = $this->report('tax_by_customer')->assertOk();

        // The figure a return is filed from is untouched: 50.000 of output tax on 1,000.000.
        self::assertSame('50.000', $response->json('data.totals.tax_collected.value'));
        self::assertSame('1000.000', $response->json('data.totals.taxable_base.value'));

        // The column is gone from the header as well as from the rows, which is
        // `ReportColumn`'s own rule: left in place and blank it would still disclose that the
        // figure exists.
        self::assertNotContains('counterparty', array_column((array) $response->json('data.columns'), 'id'));
        self::assertSame([], $response->json('meta.dimensions'));

        // And said rather than silently absent.
        self::assertSame([[
            'id' => 'counterparty',
            'label' => 'Customer or supplier',
            'label_ar' => 'العميل أو المورّد',
            'reason' => 'not_permitted',
            'permission' => Permissions::SALES_VIEW_CUSTOMERS,
        ]], $response->json('meta.withheld_dimensions'));

        // The disclosure itself: no name, anywhere in the payload.
        self::assertStringNotContainsString(self::CUSTOMER, (string) $response->getContent());
    }

    /** The control, again, on the report: holding both, the column and the name are there. */
    #[Test]
    public function the_same_report_still_names_the_counterparty_for_a_reader_holding_both(): void
    {
        Sanctum::actingAs($this->taxReaderWithCustomers());

        $response = $this->report('tax_by_customer')->assertOk();

        self::assertContains('counterparty', array_column((array) $response->json('data.columns'), 'id'));
        self::assertSame(['counterparty'], $response->json('meta.dimensions'));
        self::assertSame([], $response->json('meta.withheld_dimensions'));
        self::assertSame(self::CUSTOMER, $response->json('data.rows.0.labels.counterparty'));
        self::assertSame('50.000', $response->json('data.rows.0.metrics.tax_collected.value'));
    }

    /** The supplier side is the same report with the other direction, and the same treatment. */
    #[Test]
    public function the_supplier_side_is_withheld_and_runs_too(): void
    {
        Sanctum::actingAs($this->taxReader());

        $narrow = $this->report('tax_by_supplier')->assertOk();

        self::assertSame('25.000', $narrow->json('data.totals.tax_paid.value'));
        self::assertStringNotContainsString(self::SUPPLIER, (string) $narrow->getContent());
        self::assertSame('counterparty', $narrow->json('meta.withheld_dimensions.0.id'));

        Sanctum::actingAs($this->taxReaderWithCustomers());

        self::assertSame(
            self::SUPPLIER,
            $this->report('tax_by_supplier')->assertOk()->json('data.rows.0.labels.counterparty'),
        );
    }

    /**
     * A report that offers `counterparty` as an OPTIONAL grouping.
     *
     * `tax_by_fiscal_position` and `zero_rated_sales` group by something else and offer the
     * counterparty as a swap. Those were never at risk of being refused — `permits()` only
     * loops the declared groupings — but the chip was, and a chip that answers 403 is the
     * download button that answers 403, one control along. So it is not offered, and a request
     * that names it anyway is answered with the report's own grouping rather than refused.
     */
    #[Test]
    public function the_optional_counterparty_swap_is_not_offered_and_not_a_refusal(): void
    {
        $narrow = $this->taxReader();

        foreach (['tax_by_fiscal_position', 'zero_rated_sales'] as $id) {
            $report = ReportCatalogue::get($id);

            self::assertTrue($report->permits($narrow));
            self::assertNotContains('counterparty', $report->optionalDimensionsFor($narrow));
            self::assertContains(
                'counterparty',
                $report->optionalDimensions,
                "'{$id}' no longer declares the optional grouping this case is about",
            );
            self::assertSame('counterparty', $report->withheldDimensionsFor($narrow)[0]['id'] ?? null);
        }

        Sanctum::actingAs($narrow);

        $response = $this->report('zero_rated_sales', ['dimensions' => ['counterparty']])->assertOk();

        // Answered with the report's own grouping, not with the one they may not see.
        self::assertSame(['tax'], $response->json('meta.dimensions'));
        self::assertStringNotContainsString(self::CUSTOMER, (string) $response->getContent());
    }

    /** And the export door, which is where a breakdown leaves the building. */
    #[Test]
    public function the_export_of_a_withheld_report_carries_no_counterparty_either(): void
    {
        $narrow = $this->taxReader();

        $created = $this->actingAs($narrow)
            ->postJson('/api/v1/exports', [
                'report' => 'tax_by_customer', 'format' => 'csv',
                'from' => '2026-06-01', 'to' => '2026-06-30',
            ])
            ->assertStatus(201);

        $export = ReportExport::query()->findOrFail($created->json('data.id'));
        self::assertSame('completed', $export->status, (string) $export->error);

        $body = $this->actingAs($narrow)
            ->get('/api/v1/exports/download/'.$export->download_token)
            ->assertOk()
            ->streamedContent();

        self::assertStringNotContainsString(self::CUSTOMER, $body);
        self::assertStringNotContainsString('Customer or supplier', $body);
        // The figures are still in the file: this withholds a column, not a report.
        self::assertStringContainsString('50.000', $body);
    }

    // ── Fixture ───────────────────────────────────────────────────────────────────────────

    /**
     * One posted sales invoice and one posted supplier bill, each with one VAT line.
     *
     * Both sides on purpose: `counterparty` is the one dimension that holds a customer on an
     * invoice and a supplier on a bill, and `tax_by_supplier` is unavailable without a posted
     * input-tax line rather than merely empty.
     */
    private function someTax(): void
    {
        $group = (int) DB::table('tax_groups')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 400,
            'company_id' => $this->companyId, 'name' => 'VAT', 'country_code' => 'KW',
            'sequence' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ([
            ['odooId' => 9201, 'name' => 'INV-1', 'type' => 'out_invoice', 'use' => 'sale',
                'partner' => 901, 'partnerName' => self::CUSTOMER, 'taxOdooId' => 410,
                'taxName' => 'VAT 5%', 'base' => '1000.000000', 'tax' => '50.000000'],
            ['odooId' => 9202, 'name' => 'BILL-1', 'type' => 'in_invoice', 'use' => 'purchase',
                'partner' => 903, 'partnerName' => self::SUPPLIER, 'taxOdooId' => 412,
                'taxName' => 'VAT 5% (Purchases)', 'base' => '500.000000', 'tax' => '25.000000'],
        ] as $row) {
            $tax = (int) DB::table('taxes')->insertGetId([
                'odoo_connection_id' => $this->connectionId, 'odoo_id' => $row['taxOdooId'],
                'company_id' => $this->companyId, 'name' => $row['taxName'],
                'type_tax_use' => $row['use'], 'amount_type' => 'percent', 'amount' => '5.0000',
                'tax_group_id' => $group, 'tax_group_odoo_id' => 400, 'classification' => 'rated',
                'active' => true, 'sequence' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);

            $invoice = (int) DB::table('invoices')->insertGetId([
                'odoo_connection_id' => $this->connectionId, 'odoo_id' => $row['odooId'],
                'company_id' => $this->companyId, 'name' => $row['name'],
                'move_type' => $row['type'], 'state' => 'posted',
                'partner_odoo_id' => $row['partner'], 'commercial_partner_odoo_id' => $row['partner'],
                'partner_name' => $row['partnerName'], 'currency_code' => 'KWD',
                'company_currency_code' => 'KWD', 'amount_tax' => $row['tax'],
                'invoice_date' => '2026-06-05', 'date' => '2026-06-05',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            DB::table('invoice_taxes')->insert([
                'odoo_connection_id' => $this->connectionId, 'odoo_id' => $row['odooId'] * 10,
                'invoice_id' => $invoice, 'move_odoo_id' => $row['odooId'],
                'company_id' => $this->companyId, 'tax_id' => $tax,
                'tax_odoo_id' => $row['taxOdooId'], 'tax_group_id' => $group,
                'tax_group_odoo_id' => 400, 'name' => $row['taxName'],
                'base_amount_company' => $row['base'], 'tax_amount_company' => $row['tax'],
                'tax_amount' => $row['tax'], 'currency_code' => 'KWD',
                'company_currency_code' => 'KWD', 'move_type' => $row['type'],
                'move_state' => 'posted', 'invoice_date' => '2026-06-05', 'sign' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
