<?php

declare(strict_types=1);

namespace Tests\Feature\Quality;

use App\Domain\Access\Permissions;
use App\Domain\Quality\Checks\DuplicateSourceIdentities;
use App\Domain\Quality\Checks\IncompleteInvoiceLines;
use App\Domain\Quality\Checks\IncompleteOrderLines;
use App\Domain\Quality\Checks\InvalidUnitConversions;
use App\Domain\Quality\Checks\MissingProductCosts;
use App\Domain\Quality\Checks\MissingWarehouseMappings;
use App\Domain\Quality\Checks\UnavailableTaxData;
use App\Domain\Quality\Checks\UnresolvedCompanyRelationships;
use App\Domain\Quality\Checks\UnresolvedDocumentRelationships;
use App\Domain\Quality\Checks\UnsupportedSubscriptionData;
use App\Domain\Quality\Finding;
use App\Domain\Quality\QualityCenter;
use App\Domain\Quality\QualityCheck;
use App\Domain\Quality\QualityRegistry;
use App\Domain\Quality\QualityScope;
use App\Models\Company;
use App\Models\OdooConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §30's Data Quality Center, condition by condition.
 *
 * Each check is exercised against a mirror seeded to trip exactly that condition and nothing else,
 * because the thing worth proving is not that the page renders: it is that a condition the owner
 * cannot see from any other screen is visible here, with the evidence under it, and that a check
 * which could not run says so instead of reporting a clean result.
 */
final class DataQualityCenterTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $first;

    private Company $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$this->connection, $this->first, $this->second] = $this->seedCompanies();
    }

    // ---------------------------------------------------------------- the centre itself

    #[Test]
    public function the_centre_reports_all_four_states_and_no_score(): void
    {
        $report = QualityCenter::make()->report($this->scope());

        self::assertSame(
            ['confirmed', 'warnings', 'unknowns', 'healthy'],
            array_keys($report['counts']),
        );
        self::assertNull($report['methodology']['score']);
        self::assertSame(24, $report['methodology']['conditions_total']);
        self::assertNotSame('', $report['methodology']['why_no_score']['ar']);
        self::assertSame(24, $report['methodology']['checks_run']);
    }

    #[Test]
    public function a_check_that_throws_becomes_an_unknown_rather_than_a_clean_result(): void
    {
        $report = (new QualityCenter([new ThrowingCheck]))->report($this->scope());

        self::assertSame(0, $report['counts']['healthy']);
        self::assertSame(1, $report['counts']['unknowns']);
        self::assertSame('throwing_check', $report['unknowns'][0]->check);
        self::assertSame(Finding::UNKNOWN, $report['unknowns'][0]->state);
        self::assertSame(1, $report['methodology']['conditions_unknown']);
    }

    #[Test]
    public function the_sentence_about_unknowns_counts_conditions_and_not_the_rows_they_could_not_settle(): void
    {
        // One condition, three rows it could not settle. The screen's two sentences share a
        // denominator and a noun, so if this one counted findings an owner would read "one
        // condition ran" above "three of the conditions reached no verdict".
        $report = (new QualityCenter([new ThreeUnknownRowsCheck]))->report($this->scope());

        self::assertSame(3, $report['counts']['unknowns']);
        self::assertSame(3, $report['methodology']['findings_unknown']);
        self::assertSame(1, $report['methodology']['conditions_unknown']);
        self::assertSame(1, $report['methodology']['checks_run']);

        self::assertStringContainsString('1 of the 1 conditions that ran', $report['methodology']['unknown_coverage']['en']);
        self::assertStringNotContainsString('3 of', $report['methodology']['unknown_coverage']['en']);
        self::assertStringContainsString('تعذّر على 1 من 1', $report['methodology']['unknown_coverage']['ar']);
    }

    #[Test]
    public function a_run_in_which_every_condition_reached_a_verdict_says_so_rather_than_counting(): void
    {
        $report = (new QualityCenter([new HealthyCheck]))->report($this->scope());

        self::assertSame(0, $report['methodology']['conditions_unknown']);
        self::assertSame('Every condition that ran reached a verdict.', $report['methodology']['unknown_coverage']['en']);
        self::assertSame('بلغت كل حالة جرى فحصها حكماً.', $report['methodology']['unknown_coverage']['ar']);
    }

    #[Test]
    public function every_finding_carries_the_nine_fields_the_specification_asks_for(): void
    {
        $this->aLedgerLineWithNoDocument();

        $report = (new QualityCenter(QualityRegistry::checks()))->report($this->scope());
        $all = [...$report['confirmed'], ...$report['warnings'], ...$report['unknowns'], ...$report['healthy']];

        self::assertNotSame([], $all);

        foreach ($all as $finding) {
            $json = $finding->jsonSerialize();

            foreach (['connection', 'company', 'dataset', 'severity', 'evidence', 'affected_metrics',
                'remediation', 'retry_available', 'last_verified_at'] as $field) {
                self::assertArrayHasKey($field, $json, $finding->check.' is missing '.$field);
            }

            self::assertNotSame('', $json['dataset']);
            self::assertNotSame('', $json['remediation']['ar']);
            self::assertContains($json['state'], Finding::STATES);
            self::assertContains($json['severity'], Finding::SEVERITIES);
        }
    }

    #[Test]
    public function a_healthy_check_is_published_so_an_empty_page_is_not_mistaken_for_an_unran_one(): void
    {
        $findings = (new UnresolvedDocumentRelationships)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::HEALTHY, $findings[0]->state);
        self::assertSame(Finding::NONE, $findings[0]->severity);
    }

    #[Test]
    public function a_scope_with_no_company_produces_nothing_rather_than_a_clean_bill(): void
    {
        $scope = QualityScope::of($this->userWithEverything(), []);

        self::assertTrue($scope->isEmpty());
        self::assertSame([], (new UnresolvedDocumentRelationships)->run($scope));
        self::assertSame([], (new MissingProductCosts)->run($scope));
    }

    // ---------------------------------------------------------------- isolation

    #[Test]
    public function a_reader_of_one_company_sees_only_that_company_s_findings(): void
    {
        $this->aLedgerLineWithNoDocument($this->first->id);
        $this->aLedgerLineWithNoDocument($this->second->id);

        $both = (new UnresolvedDocumentRelationships)->run($this->scope());
        $one = (new UnresolvedDocumentRelationships)->run(
            QualityScope::of($this->userWithEverything(), [$this->first->id]),
        );

        self::assertCount(2, $both);
        self::assertCount(1, $one);
        self::assertSame($this->first->id, $one[0]->companyId);
        self::assertSame('First Company', $one[0]->company);
    }

    #[Test]
    public function the_endpoint_refuses_a_reader_without_the_sync_health_permission(): void
    {
        $user = $this->userWith([Permissions::ADMIN_VIEW], [$this->first->id]);

        $this->actingAs($user)
            ->getJson('/api/v1/admin/data-quality')
            ->assertForbidden();
    }

    #[Test]
    public function the_endpoint_answers_a_reader_with_it(): void
    {
        $user = $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$this->first->id],
        );

        $response = $this->actingAs($user)->getJson('/api/v1/admin/data-quality')->assertOk();

        $response->assertJsonStructure([
            'data' => ['scope', 'counts', 'severities', 'confirmed', 'warnings', 'unknowns',
                'healthy', 'methodology'],
            'meta' => ['conditions', 'note'],
        ]);
        self::assertCount(24, $response->json('meta.conditions'));
        self::assertNull($response->json('data.methodology.score'));
        self::assertSame([['id' => $this->first->id, 'name' => 'First Company']],
            $response->json('data.scope.companies'));
    }

    #[Test]
    public function the_endpoint_narrows_to_one_check_when_asked(): void
    {
        $user = $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$this->first->id, $this->second->id],
        );

        $response = $this->actingAs($user)
            ->getJson('/api/v1/admin/data-quality?checks[]=unresolved_document_relationships')
            ->assertOk();

        self::assertSame(1, $response->json('data.methodology.checks_run'));
    }

    #[Test]
    public function a_company_named_in_the_payload_cannot_widen_the_scope(): void
    {
        // A reader who may see both companies, but may not combine them. `?companies=` would be
        // refused by the middleware with 403; the point here is that no other spelling of the
        // scope gets a second answer. The endpoint reads the resolved scope and nothing else, so
        // a payload naming both companies is answered for the one the middleware resolved.
        $user = $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$this->first->id, $this->second->id],
        );

        $response = $this->actingAs($user)
            ->getJson('/api/v1/admin/data-quality?company_ids[]='.$this->first->id
                .'&company_ids[]='.$this->second->id)
            ->assertOk();

        self::assertSame(
            [['id' => $this->first->id, 'name' => 'First Company']],
            $response->json('data.scope.companies'),
        );
    }

    #[Test]
    public function combining_companies_still_needs_the_permission_for_it(): void
    {
        $user = $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$this->first->id, $this->second->id],
        );

        $this->actingAs($user)
            ->getJson('/api/v1/admin/data-quality?companies='.$this->first->id.','.$this->second->id)
            ->assertForbidden();
    }

    // ---------------------------------------------------------------- each condition

    #[Test]
    public function a_ledger_line_belonging_to_no_document_is_confirmed_with_its_amount(): void
    {
        $this->aLedgerLineWithNoDocument();

        $findings = (new UnresolvedDocumentRelationships)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::CONFIRMED, $findings[0]->state);
        self::assertSame(Finding::MEDIUM, $findings[0]->severity);
        self::assertSame('ledger_line_without_document', $findings[0]->evidence['shape']);
        self::assertSame(1, $findings[0]->evidence['lines']);
        self::assertStringContainsString('trial balance', $findings[0]->detail['en']);
        self::assertTrue($findings[0]->retryAvailable);
    }

    #[Test]
    public function a_payment_whose_journal_entry_is_missing_cannot_be_tied_to_the_ledger(): void
    {
        DB::table('payments')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => 8001,
            'company_id' => $this->first->id,
            'name' => 'PAY/2026/0001',
            'payment_type' => 'inbound',
            'partner_type' => 'customer',
            'state' => 'posted',
            'date' => now()->toDateString(),
            'amount' => '250',
            'currency_code' => 'KWD',
            'amount_company' => '250',
            'company_currency_code' => 'KWD',
            'move_odoo_id' => 777_777,
            'is_internal_transfer' => false,
            'is_reconciled' => false,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $findings = (new UnresolvedDocumentRelationships)->run($this->scope());
        $payments = array_values(array_filter($findings,
            fn (Finding $f) => ($f->evidence['shape'] ?? null) === 'payment_without_entry'));

        self::assertCount(1, $payments);
        self::assertSame(1, $payments[0]->evidence['payments']);
        self::assertStringContainsString('collections', $payments[0]->detail['en']);
    }

    #[Test]
    public function an_invoice_naming_an_order_the_mirror_lacks_is_low_because_it_is_often_ordinary(): void
    {
        $invoice = $this->invoice($this->first->id, '100', '0');
        DB::table('invoices')->where('id', $invoice)->update(['invoice_origin' => 'SO-NOT-HERE']);

        $findings = (new UnresolvedDocumentRelationships)->run($this->scope());
        $origins = array_values(array_filter($findings,
            fn (Finding $f) => ($f->evidence['shape'] ?? null) === 'invoice_without_source_order'));

        self::assertCount(1, $origins);
        self::assertSame(Finding::LOW, $origins[0]->severity);
        self::assertSame(1, $origins[0]->evidence['invoices']);
        self::assertStringContainsString('subscription run', $origins[0]->detail['en']);
    }

    #[Test]
    public function a_record_pointing_at_another_connection_s_company_is_critical(): void
    {
        [, , , $beta, $betaFirst] = $this->seedTwoConnections();

        // The one shape the schema is meant to make impossible: a row keyed to one connection
        // whose company belongs to another.
        DB::table('sales_orders')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => 9001,
            'company_id' => $betaFirst->id,
            'name' => 'SO-CROSS',
            'state' => 'sale',
            'currency_code' => 'KWD',
            'amount_untaxed' => '100',
            'amount_tax' => '0',
            'amount_total' => '100',
            'company_currency_code' => 'SAR',
            'date_order' => now()->toDateTimeString(),
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $scope = QualityScope::of($this->userWithEverything(),
            [$this->first->id, $this->second->id, $betaFirst->id]);

        $findings = (new UnresolvedCompanyRelationships)->run($scope);
        $crossed = array_values(array_filter($findings,
            fn (Finding $f) => ($f->evidence['shape'] ?? null) === 'cross_connection'));

        self::assertCount(1, $crossed);
        self::assertSame(Finding::CRITICAL, $crossed[0]->severity);
        self::assertSame('sales_orders', $crossed[0]->evidence['table']);
        self::assertSame($beta->id, $betaFirst->odoo_connection_id);
    }

    #[Test]
    public function a_sold_product_with_no_cost_is_reported_and_an_unsold_one_is_not(): void
    {
        $sold = $this->product('SOLD-1', 'Sold product');
        $this->product('UNSOLD-1', 'Unsold product');

        $order = $this->order($this->first->id, '100');
        $this->orderLine($order, $sold, '100');

        $findings = (new MissingProductCosts)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::CONFIRMED, $findings[0]->state);
        self::assertSame(1, $findings[0]->evidence['products']);
        self::assertSame('SOLD-1', $findings[0]->evidence['examples'][0]['part_number']);
        self::assertContains('gross_profit', $findings[0]->affectedMetrics);
    }

    #[Test]
    public function a_product_with_a_cost_in_the_company_that_sold_it_is_clean(): void
    {
        $product = $this->product('COSTED-1', 'Costed product');
        $order = $this->order($this->first->id, '100');
        $this->orderLine($order, $product, '100');

        DB::table('product_company_costs')->insert([
            'odoo_connection_id' => $this->connection->id,
            'product_id' => $product,
            'company_id' => $this->first->id,
            'standard_price' => '40',
            'currency_code' => 'KWD',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $findings = (new MissingProductCosts)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::HEALTHY, $findings[0]->state);
    }

    #[Test]
    public function a_cost_recorded_in_the_wrong_company_does_not_count(): void
    {
        $product = $this->product('COSTED-2', 'Costed elsewhere');
        $order = $this->order($this->first->id, '100');
        $this->orderLine($order, $product, '100');

        // The cost exists — for the other company. Odoo holds this field per company, so this is
        // the same as having no cost at all for the company that made the sale.
        DB::table('product_company_costs')->insert([
            'odoo_connection_id' => $this->connection->id,
            'product_id' => $product,
            'company_id' => $this->second->id,
            'standard_price' => '40',
            'currency_code' => 'AED',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $findings = (new MissingProductCosts)->run($this->scope());

        self::assertSame(Finding::CONFIRMED, $findings[0]->state);
        self::assertSame($this->first->id, $findings[0]->companyId);
    }

    #[Test]
    public function an_invoice_with_no_lines_is_told_apart_from_one_whose_lines_do_not_sum(): void
    {
        $empty = $this->invoice($this->first->id, '500', '0');
        $short = $this->invoice($this->first->id, '500', '0');
        $this->invoiceLine($short, '300');

        $findings = (new IncompleteInvoiceLines)->run($this->scope());
        $shapes = array_map(fn (Finding $f) => $f->evidence['shape'], $findings);

        self::assertContains('no_lines', $shapes);
        self::assertContains('lines_do_not_sum', $shapes);
        self::assertGreaterThan(0, $empty);
        self::assertGreaterThan(0, $short);
    }

    #[Test]
    public function an_invoice_whose_lines_sum_within_the_currencys_rounding_is_clean(): void
    {
        // KWD carries three decimals, so three lines may legitimately differ from the document
        // total by a few thousandths. One fil of drift must not be reported as a discrepancy.
        $invoice = $this->invoice($this->first->id, '300.001', '0');
        $this->invoiceLine($invoice, '100');
        $this->invoiceLine($invoice, '100');
        $this->invoiceLine($invoice, '100');

        $findings = (new IncompleteInvoiceLines)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::HEALTHY, $findings[0]->state);
    }

    #[Test]
    public function a_draft_invoice_is_not_reported_because_it_is_unfinished_work(): void
    {
        $draft = $this->invoice($this->first->id, '500', '0', state: 'draft');

        $findings = (new IncompleteInvoiceLines)->run($this->scope());

        self::assertSame(Finding::HEALTHY, $findings[0]->state);
        self::assertGreaterThan(0, $draft);
    }

    #[Test]
    public function a_quotation_is_not_reported_for_having_no_lines(): void
    {
        $this->order($this->first->id, '500', state: 'draft');

        $findings = (new IncompleteOrderLines)->run($this->scope());

        self::assertSame(Finding::HEALTHY, $findings[0]->state);
    }

    #[Test]
    public function a_posted_invoice_charging_tax_with_no_tax_lines_is_reported(): void
    {
        $this->invoice($this->first->id, '100', '5');

        $findings = (new UnavailableTaxData)->run($this->scope());
        $invoices = array_values(array_filter($findings,
            fn (Finding $f) => isset($f->evidence['invoices'])));

        self::assertCount(1, $invoices);
        self::assertSame(Finding::CONFIRMED, $invoices[0]->state);
        self::assertSame(1, $invoices[0]->evidence['invoices']);
        self::assertStringContainsString('breakdown by rate', $invoices[0]->detail['en']);
    }

    #[Test]
    public function two_products_sharing_a_part_number_are_reported_and_never_merged(): void
    {
        $this->product('DUP-1', 'First spelling');
        $this->product('dup-1', 'Second spelling');

        $findings = (new DuplicateSourceIdentities)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::WARNING, $findings[0]->state);
        self::assertSame('products', $findings[0]->evidence['table']);
        self::assertSame(1, $findings[0]->evidence['duplicated_identities']);
        self::assertSame(1, $findings[0]->evidence['extra_records']);
        self::assertFalse($findings[0]->retryAvailable);
        self::assertStringContainsString('will not merge', $findings[0]->remediation['en']);
    }

    #[Test]
    public function a_unit_with_no_conversion_group_is_reported_only_once_something_uses_it(): void
    {
        $unit = $this->unit('Crate', group: null);
        $unused = $this->unit('Pallet', group: null);

        $before = (new InvalidUnitConversions)->run($this->scope());
        self::assertCount(1, $before, 'a unit nobody uses is not costing the owner a figure');
        self::assertSame(Finding::HEALTHY, $before[0]->state);

        $product = $this->product('UOM-1', 'Crated thing');
        $order = $this->order($this->first->id, '100');
        $this->orderLine($order, $product, '100', uomId: $unit);

        $findings = (new InvalidUnitConversions)->run($this->scope());
        $unusable = array_values(array_filter($findings, fn (Finding $f) => isset($f->evidence['units'])));

        self::assertCount(1, $unusable);
        self::assertSame('no_group', $unusable[0]->evidence['examples'][0]['why']);
        self::assertSame('Crate', $unusable[0]->evidence['examples'][0]['unit']);
        self::assertGreaterThan(0, $unused);
    }

    #[Test]
    public function stock_in_an_internal_location_with_no_warehouse_is_reported(): void
    {
        $product = $this->product('STOCK-1', 'Stocked thing');

        DB::table('inventory_balances')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => 7001,
            'company_id' => $this->first->id,
            'product_id' => $product,
            'product_odoo_id' => 7001,
            'location_odoo_id' => 55,
            'location_usage' => 'internal',
            'quantity' => '12',
            'reserved_quantity' => '0',
            'available_quantity' => '12',
            'value' => '120',
            'currency_code' => 'KWD',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $findings = (new MissingWarehouseMappings)->run($this->scope());
        $orphans = array_values(array_filter($findings, fn (Finding $f) => isset($f->evidence['balances'])));

        self::assertCount(1, $orphans);
        self::assertSame(Finding::CONFIRMED, $orphans[0]->state);
        self::assertSame(1, $orphans[0]->evidence['locations']);
        self::assertSame(1, $orphans[0]->evidence['balances_at_unmirrored_locations']);
        self::assertContains('available_quantity', $orphans[0]->affectedMetrics);
    }

    #[Test]
    public function stock_at_a_supplier_location_is_not_expected_to_have_a_warehouse(): void
    {
        $product = $this->product('STOCK-2', 'At the supplier');

        DB::table('inventory_balances')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => 7002,
            'company_id' => $this->first->id,
            'product_id' => $product,
            'product_odoo_id' => 7002,
            'location_odoo_id' => 4,
            'location_usage' => 'supplier',
            'quantity' => '12',
            'reserved_quantity' => '0',
            'available_quantity' => '12',
            'value' => '120',
            'currency_code' => 'KWD',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $findings = (new MissingWarehouseMappings)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::HEALTHY, $findings[0]->state);
    }

    #[Test]
    public function a_connection_never_probed_for_subscriptions_is_unknown_not_absent(): void
    {
        $findings = (new UnsupportedSubscriptionData)->run($this->scope());

        self::assertSame(Finding::UNKNOWN, $findings[0]->state);
        self::assertSame('not_probed', $findings[0]->evidence['state']);
        self::assertSame(Finding::NONE, $findings[0]->severity);
    }

    #[Test]
    public function a_subscription_model_that_cannot_be_read_is_the_one_the_owner_can_fix(): void
    {
        DB::table('odoo_connections')->where('id', $this->connection->id)->update([
            'subscription_state' => 'not_readable',
            'subscription_probed_at' => now(),
        ]);

        $findings = (new UnsupportedSubscriptionData)->run($this->scope());

        self::assertSame(Finding::CONFIRMED, $findings[0]->state);
        self::assertSame(Finding::HIGH, $findings[0]->severity);
        self::assertStringContainsString('read access', $findings[0]->detail['en']);
        self::assertStringContainsString('صلاحية قراءته', $findings[0]->remediation['ar']);
    }

    #[Test]
    public function a_database_with_no_subscriptions_at_all_is_a_warning_and_never_estimated(): void
    {
        DB::table('odoo_connections')->where('id', $this->connection->id)->update([
            'subscription_state' => 'absent',
            'subscription_probed_at' => now(),
        ]);

        $findings = (new UnsupportedSubscriptionData)->run($this->scope());

        self::assertSame(Finding::WARNING, $findings[0]->state);
        self::assertStringContainsString('not evidence of a subscription', $findings[0]->detail['en']);
    }

    #[Test]
    public function a_mirrored_subscription_with_no_recurring_amount_is_counted_and_left_out(): void
    {
        DB::table('odoo_connections')->where('id', $this->connection->id)->update([
            'subscription_state' => 'discovered',
            'subscription_shape' => 'sale_order_subscription',
            'subscription_probed_at' => now(),
        ]);

        $order = $this->order($this->first->id, '100');
        DB::table('sales_orders')->where('id', $order)->update([
            'is_subscription' => true,
            'subscription_state' => '3_progress',
            'recurring_monthly' => null,
        ]);

        $findings = (new UnsupportedSubscriptionData)->run($this->scope());
        $unpriced = array_values(array_filter($findings,
            fn (Finding $f) => isset($f->evidence['subscriptions'])));

        self::assertCount(1, $unpriced);
        self::assertSame(Finding::WARNING, $unpriced[0]->state);
        self::assertSame(1, $unpriced[0]->evidence['subscriptions']);
        self::assertStringContainsString('not a contract worth nought', $unpriced[0]->detail['en']);
    }

    // ---------------------------------------------------------------- fixtures

    private function scope(): QualityScope
    {
        return QualityScope::of($this->userWithEverything(), [$this->first->id, $this->second->id]);
    }

    /**
     * A ledger line belonging to neither an entry nor an invoice.
     *
     * The four line tables all require their parent key, so an orphan *line* cannot be stored at
     * all — which is the schema doing its job. `accounting_entry_lines` is the one table whose
     * parent keys are both nullable, and so the one place this condition is expressible.
     */
    private function aLedgerLineWithNoDocument(?int $companyId = null): void
    {
        DB::table('accounting_entry_lines')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100_000, 999_999),
            'company_id' => $companyId ?? $this->first->id,
            'move_odoo_id' => 4242,
            'accounting_entry_id' => null,
            'invoice_id' => null,
            'move_name' => 'MISC/2026/0001',
            'move_type' => 'entry',
            'move_state' => 'posted',
            'account_odoo_id' => 11,
            'account_type' => 'asset_current',
            'internal_group' => 'asset',
            'date' => now()->toDateString(),
            'name' => 'An untraceable line',
            'debit' => '100',
            'credit' => '0',
            'balance' => '100',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'reconciled' => false,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function product(string $code, string $name): int
    {
        return DB::table('products')->insertGetId([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100_000, 999_999),
            'company_id' => null,
            'name' => $name,
            'default_code' => $code,
            'product_type' => 'consu',
            'is_storable' => true,
            'list_price' => '100',
            'standard_price' => null,
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function unit(string $name, ?string $group): int
    {
        return DB::table('units_of_measure')->insertGetId([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100_000, 999_999),
            'name' => $name,
            'factor' => null,
            'factor_inv' => $group === null ? null : '1',
            'rounding' => '0.01',
            'unit_group' => $group,
            'active' => true,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function order(int $companyId, string $total, string $state = 'sale'): int
    {
        return DB::table('sales_orders')->insertGetId([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100_000, 999_999),
            'company_id' => $companyId,
            'name' => 'SO-'.random_int(1000, 9999),
            'state' => $state,
            'currency_code' => 'KWD',
            'amount_untaxed' => $total,
            'amount_tax' => '0',
            'amount_total' => $total,
            'company_currency_code' => 'KWD',
            'date_order' => now()->toDateTimeString(),
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function orderLine(int $orderId, int $productId, string $subtotal, ?int $uomId = null): void
    {
        $order = DB::table('sales_orders')->where('id', $orderId)->first();

        DB::table('sales_order_items')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100_000, 999_999),
            'sales_order_id' => $orderId,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $order->company_id,
            'product_id' => $productId,
            'product_odoo_id' => random_int(100_000, 999_999),
            'name' => 'A line',
            'product_uom_qty' => '1',
            'price_subtotal' => $subtotal,
            'price_total' => $subtotal,
            'currency_code' => 'KWD',
            'order_date' => now()->toDateString(),
            'uom_id' => $uomId,
            'uom_odoo_id' => $uomId === null ? null : 1,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function invoice(int $companyId, string $untaxed, string $tax, string $state = 'posted'): int
    {
        return DB::table('invoices')->insertGetId([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100_000, 999_999),
            'company_id' => $companyId,
            'name' => 'INV-'.random_int(1000, 9999),
            'move_type' => 'out_invoice',
            'state' => $state,
            'payment_state' => 'not_paid',
            'invoice_date' => now()->toDateString(),
            'date' => now()->toDateString(),
            'currency_code' => 'KWD',
            'amount_untaxed' => $untaxed,
            'amount_tax' => $tax,
            'amount_total' => bcadd($untaxed, $tax, 3),
            'amount_residual' => bcadd($untaxed, $tax, 3),
            'company_currency_code' => 'KWD',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function invoiceLine(int $invoiceId, string $subtotal): void
    {
        $invoice = DB::table('invoices')->where('id', $invoiceId)->first();

        DB::table('invoice_items')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100_000, 999_999),
            'invoice_id' => $invoiceId,
            'move_odoo_id' => $invoice->odoo_id,
            'company_id' => $invoice->company_id,
            'name' => 'A line',
            'quantity' => '1',
            'price_unit' => $subtotal,
            'price_subtotal' => $subtotal,
            'price_total' => $subtotal,
            'currency_code' => 'KWD',
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'invoice_date' => now()->toDateString(),
            'sign' => 1,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

/** A check that fails, to prove a failure never lands in `healthy`. */
/** One condition that cannot settle three separate rows — the shape the counting bug hid behind. */
final class ThreeUnknownRowsCheck implements QualityCheck
{
    public function key(): string
    {
        return 'three_unknown_rows';
    }

    public function dataset(): string
    {
        return 'three rows';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function affectedMetrics(): array
    {
        return ['revenue'];
    }

    public function run(QualityScope $scope): array
    {
        return array_map(static fn (int $n): Finding => new Finding(
            check: 'three_unknown_rows',
            state: Finding::UNKNOWN,
            severity: Finding::LOW,
            title: ['en' => 'Row '.$n, 'ar' => 'سطر '.$n],
            detail: ['en' => 'Not settled.', 'ar' => 'لم يُحسم.'],
            dataset: 'three rows',
        ), [1, 2, 3]);
    }
}

/** One condition that looked and found nothing wrong. */
final class HealthyCheck implements QualityCheck
{
    public function key(): string
    {
        return 'healthy_check';
    }

    public function dataset(): string
    {
        return 'one clean table';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function affectedMetrics(): array
    {
        return ['revenue'];
    }

    public function run(QualityScope $scope): array
    {
        return [new Finding(
            check: 'healthy_check',
            state: Finding::HEALTHY,
            severity: Finding::LOW,
            title: ['en' => 'Clean', 'ar' => 'سليم'],
            detail: ['en' => 'Looked at, nothing wrong.', 'ar' => 'جرى الفحص ولا خلل.'],
            dataset: 'one clean table',
        )];
    }
}

final class ThrowingCheck implements QualityCheck
{
    public function key(): string
    {
        return 'throwing_check';
    }

    public function dataset(): string
    {
        return 'nothing at all';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function affectedMetrics(): array
    {
        return ['revenue'];
    }

    public function run(QualityScope $scope): array
    {
        throw new \RuntimeException('the query broke');
    }
}
