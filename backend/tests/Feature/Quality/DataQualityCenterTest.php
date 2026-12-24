<?php

declare(strict_types=1);

namespace Tests\Feature\Quality;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Quality\Checks\DownPaymentInvoiceLines;
use App\Domain\Quality\Checks\DuplicateSourceIdentities;
use App\Domain\Quality\Checks\IncompleteInvoiceLines;
use App\Domain\Quality\Checks\IncompleteOrderLines;
use App\Domain\Quality\Checks\InvalidUnitConversions;
use App\Domain\Quality\Checks\MissingCurrencyRates;
use App\Domain\Quality\Checks\MissingProductCosts;
use App\Domain\Quality\Checks\MissingWarehouseMappings;
use App\Domain\Quality\Checks\NonCommercialInvoiceLines;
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
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §30's Data Quality Center, condition by condition — for the conditions this file covers.
 *
 * A check covered here is exercised against a mirror seeded to trip exactly that condition and
 * nothing else, because the thing worth proving is not that the page renders: it is that a
 * condition the owner cannot see from any other screen is visible here, with the evidence under
 * it, and that a check which could not run says so instead of reporting a clean result.
 *
 * **Thirteen of the twenty-four conditions, not all of them.** This docblock used to say "each
 * check", which was the sentence a reader trusted to mean the conditions were behaviourally
 * covered — and `DataQualityCoverageTest`, the only exhaustive test over the registry, never calls
 * `run()`: it holds each check's shape, its place in §30's list and its finding contract. So an
 * inverted predicate in one that no test runs would pass every test in the repository.
 *
 * The checks of the synchronisation's steps are in `StepsInWordsTest`, and
 * `DataQualityCoverageTest::every_condition_is_either_exercised_or_listed_as_unexercised()` names
 * those nobody has run yet. Writing a seeded case plus its control for each of them is
 * outstanding work; what is no longer outstanding is knowing which they are. A control is the half
 * that matters — a seeded condition alone is satisfied by a check that reports a finding for
 * everything, which is the same failure as a check that reports one for nothing.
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
        self::assertSame(33, $report['methodology']['conditions_total']);
        self::assertNotSame('', $report['methodology']['why_no_score']['ar']);
        self::assertSame(33, $report['methodology']['checks_run']);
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
        self::assertSame(QualityRegistry::conditions(), $response->json('meta.conditions'));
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
    public function the_endpoint_narrows_to_one_account_and_tells_of_no_other(): void
    {
        [, , , $beta] = $this->seedTwoConnections();
        $user = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH], [$this->first->id]);
        $of = fn (int $account) => $this->actingAs($user)->getJson('/api/v1/admin/data-quality?connection_id='.$account);

        self::assertSame(
            [['id' => $this->connection->id, 'name' => 'Test']],
            $of($this->connection->id)->assertOk()->json('data.scope.connections'),
        );
        self::assertSame(
            $of(999999)->assertUnprocessable()->json(),
            $of($beta->id)->assertUnprocessable()->json(),
            'the answer tells whether there is an account with that number',
        );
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

    /** The mirror can lack the lines of any number of documents, and the sentence names that number. */
    #[Test]
    public function every_document_without_lines_is_counted_and_the_ten_with_the_largest_gap_are_named(): void
    {
        DB::statement(<<<'SQL'
            insert into invoices (odoo_connection_id, odoo_id, company_id, name, move_type, state, payment_state, invoice_date, date, currency_code,
                                  amount_untaxed, amount_tax, amount_total, amount_residual, company_currency_code, synced_at, created_at, updated_at)
            select ?, 2000000 + n, case when n <= 620 then ?::bigint else ? end, 'GAP/' || n, 'out_invoice', 'posted', 'not_paid', current_date, current_date, 'KWD',
                   100 + n, 0, 100 + n, 0, 'KWD', now(), now(), now()
              from generate_series(1, 645) as n
            SQL, [$this->connection->id, $this->first->id, $this->second->id]);

        $found = [];

        foreach ((new IncompleteInvoiceLines)->run($this->scope()) as $finding) {
            $found[$finding->companyId] = $finding->evidence;
        }

        self::assertSame([$this->second->id, $this->first->id], array_keys($found));
        self::assertSame(620, $found[$this->first->id]['documents']);
        self::assertSame(25, $found[$this->second->id]['documents']);
        self::assertSame(
            ['GAP/620', 'GAP/619', 'GAP/618', 'GAP/617', 'GAP/616', 'GAP/615', 'GAP/614', 'GAP/613', 'GAP/612', 'GAP/611'],
            array_column($found[$this->first->id]['examples'], 'document'),
        );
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

    // ------------------------------------- accounting lines mirrored as invoice lines

    /**
     * The shape the owner reported: one sale arriving as three rows that each carry its quantity.
     *
     * Equal and opposite in money, so every total still reconciles and nothing about it is
     * visible on a finance screen. The whole defect lives in the quantity, which is why this
     * asserts the quantity the rows add and not only that they exist.
     */
    #[Test]
    public function a_cost_posting_mirrored_as_an_invoice_line_is_reported_with_the_quantity_it_adds(): void
    {
        $invoice = $this->invoice($this->first->id, '4000.000', '0');
        $this->invoiceLine($invoice, '4000.000', 'product', '1000');
        $this->invoiceLine($invoice, '1500.000', 'cogs', '1000');
        $this->invoiceLine($invoice, '-1500.000', 'cogs', '1000');

        $findings = (new NonCommercialInvoiceLines)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::CONFIRMED, $findings[0]->state);
        self::assertSame(Finding::HIGH, $findings[0]->severity);
        self::assertSame($this->first->id, $findings[0]->companyId);
        self::assertSame(2, $findings[0]->evidence['lines']);
        self::assertSame('2000.000000', $findings[0]->evidence['quantity_counted']);
        self::assertSame('cogs', $findings[0]->evidence['kinds'][0]['odoo_line_kind']);
        self::assertStringContainsString('2000', $findings[0]->detail['en']);
        self::assertNotSame('', trim($findings[0]->detail['ar']));
    }

    #[Test]
    public function a_mirror_whose_every_line_is_one_odoo_counts_is_clean(): void
    {
        $invoice = $this->invoice($this->first->id, '4000.000', '0');
        $this->invoiceLine($invoice, '4000.000', 'product', '1000');

        $findings = (new NonCommercialInvoiceLines)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::HEALTHY, $findings[0]->state);
    }

    /**
     * A row whose kind was never recorded cannot be classified, and an unanswerable question is
     * not a clean bill. Odoo answers `display_type` with `false` before 16.0, and every row this
     * mirror wrote before it held the column is null too — so this is the state of a real
     * installation between deploying the correction and synchronising it, and reporting it as
     * healthy would tell an owner their quantities were verified when nothing had been checked.
     */
    #[Test]
    public function a_line_whose_kind_was_never_recorded_is_an_unknown_and_not_a_clean_bill(): void
    {
        $invoice = $this->invoice($this->first->id, '4000.000', '0');
        $this->invoiceLine($invoice, '4000.000', null, '1000');

        $findings = (new NonCommercialInvoiceLines)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::UNKNOWN, $findings[0]->state);
        self::assertSame(Finding::NONE, $findings[0]->severity);
        self::assertSame(1, $findings[0]->evidence['lines']);
        self::assertSame(0, $findings[0]->evidence['lines_carrying_a_kind']);
        self::assertStringContainsString('this Odoo does not say it', $findings[0]->detail['en']);
        self::assertNotSame('', trim($findings[0]->detail['ar']));
    }

    /**
     * Whether an unclassified row means a pre-16.0 Odoo or merely a row older than the column is
     * knowable exactly when some other row in the same company does carry a kind. The finding
     * says which of the two it is in, and says it cannot tell when it cannot.
     */
    #[Test]
    public function an_unclassified_line_beside_a_classified_one_says_which_cause_it_is(): void
    {
        $invoice = $this->invoice($this->first->id, '4000.000', '0');
        $this->invoiceLine($invoice, '3000.000', 'product', '750');
        $this->invoiceLine($invoice, '1000.000', null, '250');

        $findings = (new NonCommercialInvoiceLines)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::UNKNOWN, $findings[0]->state);
        self::assertSame(1, $findings[0]->evidence['lines_carrying_a_kind']);
        self::assertStringContainsString('predate the mirror holding it', $findings[0]->detail['en']);
        self::assertStringNotContainsString('older than 16.0', $findings[0]->detail['en']);
    }

    #[Test]
    public function a_company_is_reported_for_its_own_rows_and_not_another_companys(): void
    {
        $mine = $this->invoice($this->first->id, '100.000', '0');
        $this->invoiceLine($mine, '100.000', 'product', '10');

        $theirs = $this->invoice($this->second->id, '100.000', '0');
        $this->invoiceLine($theirs, '40.000', 'cogs', '10');

        $findings = (new NonCommercialInvoiceLines)->run($this->scope());

        $confirmed = array_values(array_filter(
            $findings,
            static fn (Finding $f): bool => $f->state === Finding::CONFIRMED,
        ));

        self::assertCount(1, $confirmed);
        self::assertSame($this->second->id, $confirmed[0]->companyId);
        self::assertSame(1, $confirmed[0]->evidence['lines']);
    }

    /**
     * The cost rows cancel out of `sum(price_subtotal)`, so they never moved this check's
     * comparison — but they were counted, and the count sets its tolerance. Five sold lines allow
     * six thousandths of drift; the two cost rows beside them allowed eight. A gap of seven
     * thousandths is therefore reported now and was silently within tolerance before.
     */
    #[Test]
    public function a_cost_posting_does_not_widen_the_tolerance_of_the_incomplete_lines_check(): void
    {
        $invoice = $this->invoice($this->first->id, '500.007', '0');

        for ($i = 0; $i < 5; $i++) {
            $this->invoiceLine($invoice, '100.000', 'product', '1');
        }

        $this->invoiceLine($invoice, '30.000', 'cogs', '1');
        $this->invoiceLine($invoice, '-30.000', 'cogs', '1');

        $findings = (new IncompleteInvoiceLines)->run($this->scope());

        self::assertSame(Finding::CONFIRMED, $findings[0]->state);
        self::assertSame('lines_do_not_sum', $findings[0]->evidence['shape']);
        self::assertSame(1, $findings[0]->evidence['documents']);
        self::assertSame(5, $findings[0]->evidence['examples'][0]['lines']);
        self::assertSame('500.000000', $findings[0]->evidence['examples'][0]['line_total']);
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

    /**
     * The same unit defect, on the table P1 found nothing watching.
     *
     * Two of this check's three legs read `sales_order_items` alone, so a unit with no convertible
     * reference used only on invoices was reported as *not in use* — while `invoiced_qty` and
     * `returned_qty` sum `invoice_items.quantity` and ask `UnitBasis` the very same question about
     * it. A sale that is invoiced without an order, or whose order lines were never mirrored, got
     * no warning at all.
     */
    #[Test]
    public function a_unit_with_no_conversion_group_used_only_on_an_invoice_is_reported(): void
    {
        $unit = $this->unit('Crate', group: null);
        $product = $this->product('UOM-INV-1', 'Crated thing');

        $invoice = $this->invoice($this->first->id, '100.000', '0');
        $this->invoiceLine($invoice, '100.000', 'product', '10', productId: $product, uomId: $unit);

        $findings = (new InvalidUnitConversions)->run($this->scope());
        $unusable = array_values(array_filter($findings, fn (Finding $f) => isset($f->evidence['units'])));

        self::assertCount(1, $unusable, 'an invoice is a document and its unit is in use');
        self::assertSame('no_group', $unusable[0]->evidence['examples'][0]['why']);
        self::assertSame('Crate', $unusable[0]->evidence['examples'][0]['unit']);
    }

    #[Test]
    public function an_invoice_line_whose_unit_was_never_mirrored_is_reported(): void
    {
        $product = $this->product('UOM-INV-2', 'Thing in an unknown unit');

        $invoice = $this->invoice($this->first->id, '100.000', '0');
        // Odoo named a unit; the units lane has not written it. The quantity is known and what it
        // counts is not.
        $this->invoiceLine($invoice, '100.000', 'product', '10', productId: $product, uomOdooId: 4_242);

        $findings = (new InvalidUnitConversions)->run($this->scope());
        $unmirrored = array_values(array_filter(
            $findings,
            fn (Finding $f) => ($f->evidence['table'] ?? null) === 'invoice_items' && isset($f->evidence['units']),
        ));

        self::assertCount(1, $unmirrored);
        self::assertSame(Finding::CONFIRMED, $unmirrored[0]->state);
        self::assertSame(1, $unmirrored[0]->evidence['lines']);
        self::assertSame($this->first->id, $unmirrored[0]->companyId);
        self::assertStringContainsString('invoice lines are not mirrored', $unmirrored[0]->title['en']);
        self::assertStringContainsString('الفواتير', $unmirrored[0]->title['ar']);
    }

    #[Test]
    public function an_invoice_line_measured_outside_its_products_group_is_reported(): void
    {
        $weight = $this->unit('Kilogram', group: 'category:2');
        $volume = $this->unit('Litre', group: 'category:3');
        $product = $this->product('UOM-INV-3', 'Sold by weight', uomId: $weight);

        $invoice = $this->invoice($this->first->id, '100.000', '0');
        $this->invoiceLine($invoice, '100.000', 'product', '10', productId: $product, uomId: $volume);

        $findings = (new InvalidUnitConversions)->run($this->scope());
        $mixed = array_values(array_filter($findings, fn (Finding $f) => isset($f->evidence['example_line_unit'])));

        self::assertCount(1, $mixed);
        self::assertSame(Finding::HIGH, $mixed[0]->severity);
        self::assertSame('invoice_items', $mixed[0]->evidence['table']);
        self::assertSame('Litre', $mixed[0]->evidence['example_line_unit']);
        self::assertSame('Kilogram', $mixed[0]->evidence['example_product_unit']);
        self::assertStringContainsString('invoice line', $mixed[0]->title['en']);
        self::assertStringContainsString('سطر فاتورة', $mixed[0]->title['ar']);
    }

    /**
     * A cost posting still in the mirror is the other check's finding, not this one's.
     *
     * It carries the revenue line's product and its own account's unit, so it can sit outside that
     * product's conversion group as easily as a real line can. Reported here it would be a second
     * finding about one row with the same remedy as the first, and the one an owner acted on would
     * be the wrong one.
     */
    #[Test]
    public function an_accounting_row_is_not_reported_as_an_invoice_line_measured_wrongly(): void
    {
        $weight = $this->unit('Kilogram', group: 'category:2');
        $volume = $this->unit('Litre', group: 'category:3');
        $product = $this->product('UOM-INV-4', 'Sold by weight', uomId: $weight);

        $invoice = $this->invoice($this->first->id, '100.000', '0');
        $this->invoiceLine($invoice, '40.000', 'cogs', '10', productId: $product, uomId: $volume);

        $findings = (new InvalidUnitConversions)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::HEALTHY, $findings[0]->state);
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

    // ------------------------------------- down payments counted as units sold

    /**
     * The clean state that is the check doing work rather than having none to do.
     *
     * A deposit of one unit and the deduction that cancels it are equal and opposite, so their
     * net effect on a quantity drawn over all history is nought. Reporting that nought as the
     * quantity kept out would read as "this correction was worth nothing", which is the opposite
     * of true: the two halves sit on different invoices and routinely in different months, and
     * each month is wrong by its own half. So the figure is gross, and this asserts it.
     */
    #[Test]
    public function a_deposit_and_its_deduction_are_kept_out_one_row_at_a_time_and_not_netted(): void
    {
        $deposit = $this->invoice($this->first->id, '500.000', '0');
        $this->invoiceLine($deposit, '500.000', 'product', '1', isDownPayment: true);

        $final = $this->invoice($this->first->id, '4500.000', '0');
        $this->invoiceLine($final, '5000.000', 'product', '1000', isDownPayment: false);
        $this->invoiceLine($final, '-500.000', 'product', '1', isDownPayment: true, sign: -1);

        $findings = (new DownPaymentInvoiceLines)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::HEALTHY, $findings[0]->state);
        self::assertSame(2, $findings[0]->evidence['down_payment_lines']);
        self::assertSame('2.000000', $findings[0]->evidence['quantity_excluded']);
        self::assertStringContainsString('2 units', $findings[0]->detail['en']);
        self::assertNotSame('', trim($findings[0]->detail['ar']));
    }

    #[Test]
    public function a_mirror_that_answers_every_line_and_holds_no_deposit_says_it_holds_none(): void
    {
        $invoice = $this->invoice($this->first->id, '4000.000', '0');
        $this->invoiceLine($invoice, '4000.000', 'product', '1000', isDownPayment: false);

        $findings = (new DownPaymentInvoiceLines)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::HEALTHY, $findings[0]->state);
        self::assertSame(0, $findings[0]->evidence['down_payment_lines']);
        self::assertStringContainsString('none of them is one', $findings[0]->detail['en']);
    }

    /**
     * The state of every real installation between deploying the field and synchronising it: the
     * column exists and no row carries an answer. Counting those rows as goods is the safer of the
     * two mistakes, and it is still not a verification — reporting it as healthy would tell an
     * owner their quantities were checked when the question was never asked.
     */
    #[Test]
    public function a_line_with_no_answer_about_deposits_is_an_unknown_and_not_a_clean_bill(): void
    {
        $invoice = $this->invoice($this->first->id, '4000.000', '0');
        $this->invoiceLine($invoice, '4000.000', 'product', '1000');

        $findings = (new DownPaymentInvoiceLines)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::UNKNOWN, $findings[0]->state);
        self::assertSame(Finding::NONE, $findings[0]->severity);
        self::assertSame(1, $findings[0]->evidence['lines']);
        self::assertSame(0, $findings[0]->evidence['lines_carrying_an_answer']);
        self::assertSame('1000.000000', $findings[0]->evidence['quantity_counted']);
        self::assertStringContainsString('does not carry it at all', $findings[0]->detail['en']);
        self::assertStringContainsString('money on them is not in doubt', $findings[0]->detail['en']);
        self::assertNotSame('', trim($findings[0]->detail['ar']));
    }

    /**
     * Whether an unanswered row means an instance that cannot answer or merely a row older than
     * the question is knowable exactly when another row in the same company does carry an answer.
     */
    #[Test]
    public function an_unanswered_line_beside_an_answered_one_says_which_cause_it_is(): void
    {
        $invoice = $this->invoice($this->first->id, '4000.000', '0');
        $this->invoiceLine($invoice, '3000.000', 'product', '750', isDownPayment: false);
        $this->invoiceLine($invoice, '1000.000', 'product', '250');

        $findings = (new DownPaymentInvoiceLines)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::UNKNOWN, $findings[0]->state);
        self::assertSame(1, $findings[0]->evidence['lines_carrying_an_answer']);
        self::assertStringContainsString('mirrored before it was asked for', $findings[0]->detail['en']);
        self::assertStringNotContainsString('does not carry it at all', $findings[0]->detail['en']);
    }

    #[Test]
    public function a_company_is_reported_for_its_own_unanswered_rows_and_not_another_companys(): void
    {
        $mine = $this->invoice($this->first->id, '100.000', '0');
        $this->invoiceLine($mine, '100.000', 'product', '10', isDownPayment: false);

        $theirs = $this->invoice($this->second->id, '100.000', '0');
        $this->invoiceLine($theirs, '100.000', 'product', '10');

        $findings = (new DownPaymentInvoiceLines)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::UNKNOWN, $findings[0]->state);
        self::assertSame($this->second->id, $findings[0]->companyId);
    }

    /**
     * An accounting row is the other check's business, not this one's.
     *
     * A cost posting is not a line of the document at all, so asking whether it is a deposit is a
     * question about a row that should not be in this table — and reporting it here would raise
     * two findings about one row with two different remedies, where both remedies are the same
     * full synchronisation. {@see NonCommercialInvoiceLines} already says what is wrong with it.
     */
    #[Test]
    public function an_accounting_row_is_not_reported_as_an_unanswered_deposit(): void
    {
        $invoice = $this->invoice($this->first->id, '4000.000', '0');
        $this->invoiceLine($invoice, '4000.000', 'product', '1000', isDownPayment: false);
        $this->invoiceLine($invoice, '1500.000', 'cogs', '1000');

        $findings = (new DownPaymentInvoiceLines)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::HEALTHY, $findings[0]->state);
    }

    // ------------------------------------------------- the book-to-reporting conversion leg

    /**
     * The leg every ledger figure travels, and the check that never looked at it.
     *
     * A money figure makes two conversions, not one: the document's own currency into its
     * company's books, and the books into whatever currency the reader reads in. The second is the
     * one `FinanceMetrics` actually performs — `ledgerRevenue`, `costOfSales`, `collections`,
     * `cashPosition` and `receivablesAsOf` all pass `company_currency_code` as the column to
     * convert from — and until this test it was the one no diagnostic examined.
     *
     * The fixture is the configuration in which the defect is total rather than partial: a company
     * that books in AED and trades only in AED, so there is no first leg at all, with the mirror
     * holding rates quoted only against KWD and the reader reading in KWD. Every finance figure for
     * that company is withheld, and the one page built to explain a withheld figure reported
     * `healthy` and stated, in both languages, that no rate could be missing.
     *
     * Both halves are asserted here on purpose. Either on its own can be satisfied by a change that
     * makes the other wrong — a check that reports a finding for a company whose figures are fine,
     * or a figure withheld with nothing on the quality page naming it — and the property worth
     * holding is that the diagnostic and the figure agree.
     */
    #[Test]
    public function a_company_whose_book_currency_cannot_reach_the_reporting_currency_is_a_finding(): void
    {
        $this->aBookInAedReadInKwd();

        $findings = (new MissingCurrencyRates)->run($this->scope());

        $unreachable = array_values(array_filter(
            $findings,
            static fn (Finding $f): bool => ($f->evidence['leg'] ?? null) === 'book_to_reporting',
        ));

        self::assertCount(
            1,
            $unreachable,
            'the book-to-reporting leg refuses for this company, so the check must not be clean',
        );

        $leg = $unreachable[0];

        self::assertSame(Finding::CONFIRMED, $leg->state);
        self::assertSame(Finding::HIGH, $leg->severity);
        self::assertSame($this->second->id, $leg->companyId);
        self::assertSame('AED', $leg->evidence['base_currency']);
        self::assertSame('KWD', $leg->evidence['reporting_currency']);

        foreach (['en', 'ar'] as $language) {
            self::assertStringContainsString('AED', $leg->detail[$language]);
            self::assertStringContainsString('KWD', $leg->detail[$language]);
        }

        // And the figure itself, in the same test, from the same mirror — so the two can never
        // again disagree about whether a rate is missing.
        $revenue = $this->ledgerRevenueFor($this->second, 'KWD');

        self::assertSame(Metric::UNAVAILABLE, $revenue->state);
        self::assertSame('missing_exchange_rate', $revenue->reason);
    }

    /**
     * The control: the same books, the same documents, and the rate the conversion needs.
     *
     * Without it the check could be made to pass by reporting every company whose books are not
     * the reporting currency, which would bury the real finding under one row per company.
     */
    #[Test]
    public function a_book_currency_that_can_reach_the_reporting_currency_is_not_a_finding(): void
    {
        $this->aBookInAedReadInKwd();
        $this->rate('KWD', 'AED', '0.081632653061');

        $findings = (new MissingCurrencyRates)->run($this->scope());

        foreach ($findings as $finding) {
            self::assertSame(Finding::HEALTHY, $finding->state, (string) $finding->title['en']);
        }

        self::assertSame(Metric::OK, $this->ledgerRevenueFor($this->second, 'KWD')->state);
    }

    /**
     * The same control, with the rate stored the other way round.
     *
     * `CurrencyConverter::lookup()` prices a pair from whichever end the mirror holds it, so a
     * dirham row against the dinar reaches the dinar from dirham books. This check asks the
     * converter rather than restating the rate rule in SQL, which is the reason it can be relied
     * on to agree with the figure — and this is the case that proves it does: one row, stored
     * the direction that used to be unusable, and both the check and `ledgerRevenue` accept it.
     */
    #[Test]
    public function a_rate_stored_the_other_way_round_reaches_the_reporting_currency_too(): void
    {
        $this->aBookInAedReadInKwd();
        $this->rate('AED', 'KWD', '12.25');

        $findings = (new MissingCurrencyRates)->run($this->scope());

        foreach ($findings as $finding) {
            self::assertSame(Finding::HEALTHY, $finding->state, (string) $finding->title['en']);
        }

        self::assertSame(Metric::OK, $this->ledgerRevenueFor($this->second, 'KWD')->state);
    }

    /**
     * A reader reading in a company's own currency converts nothing on this leg, and that company
     * must not be reported for a rate it never asks for.
     */
    #[Test]
    public function a_reader_reading_in_a_companys_own_currency_needs_no_second_leg(): void
    {
        // Everyone reads in AED, which is the second company's own book currency and not the
        // first's. No rate row at all, so the only thing separating the two companies is whether
        // the leg is needed. Both halves are asserted, because a check that reported neither would
        // also satisfy the first half.
        config(['premier.default_reporting_currency' => 'AED']);

        $this->anIncomeLine($this->first, '1000', 'KWD');
        $this->anIncomeLine($this->second, '1000', 'AED');

        $reported = array_map(
            static fn (Finding $f): ?int => $f->companyId,
            array_values(array_filter(
                (new MissingCurrencyRates)->run($this->scope()),
                static fn (Finding $f): bool => $f->state !== Finding::HEALTHY,
            )),
        );

        self::assertNotContains($this->second->id, $reported, 'AED books read in AED convert nothing');
        self::assertContains($this->first->id, $reported, 'KWD books read in AED need a rate');
    }

    /**
     * The clean message must say what was looked at, not assert a universal.
     *
     * It used to read "no conversion is needed and no rate can be missing" whenever the document
     * query matched nothing — a claim about every conversion the platform makes, drawn from a query
     * that examined one of the two legs. An owner with a blank finance screen acts on that sentence.
     */
    #[Test]
    public function the_clean_message_states_what_was_checked_rather_than_asserting_no_rate_can_be_missing(): void
    {
        $this->aBookInAedReadInKwd();
        $this->rate('KWD', 'AED', '0.081632653061');

        $findings = (new MissingCurrencyRates)->run($this->scope());

        self::assertCount(1, $findings);
        self::assertSame(Finding::HEALTHY, $findings[0]->state);

        self::assertStringNotContainsStringIgnoringCase(
            'no rate can be missing',
            $findings[0]->detail['en'],
        );
        self::assertStringNotContainsString(
            'ولا سعر يمكن أن ينقص',
            $findings[0]->detail['ar'],
        );

        // What it says instead: both legs, named, with what each covered.
        self::assertStringContainsString('Two conversion legs were checked', $findings[0]->detail['en']);
        self::assertStringContainsString('KWD', $findings[0]->detail['en']);
        self::assertSame('KWD', $findings[0]->evidence['reporting_currency']);
        self::assertGreaterThan(0, $findings[0]->evidence['book_to_reporting_pairs_checked']);
    }

    /**
     * The remediation text must not promise a refusal the converter does not make.
     *
     * `CurrencyConverter::stepAt()` uses the latest rate on or before the date provided it is
     * inside the tolerance window — up to 31 days old by default. The sentence said a figure with
     * no rate on its own date is reported unavailable "rather than converted at whatever rate
     * happens to be nearest", which is the opposite of what the code does, in both languages, on
     * every installation, whatever the check finds.
     */
    #[Test]
    public function the_remediation_does_not_deny_the_tolerance_window_it_relies_on(): void
    {
        $remediation = (new MissingCurrencyRates)->run($this->scope())[0]->remediation;

        self::assertStringNotContainsStringIgnoringCase('nearest', $remediation['en']);
        self::assertStringNotContainsString('الأقرب', $remediation['ar']);

        // What is true instead: the window exists and its length is named.
        $tolerance = (string) config('premier.fx_rate_tolerance_days', 31);

        self::assertStringContainsString($tolerance, $remediation['en']);
        self::assertStringContainsString($tolerance, $remediation['ar']);
    }

    /**
     * The ledger is where most withheld figures come from, and the check used not to read it.
     *
     * A company with no invoice and no sales order at all — only journal lines — is invisible to
     * both arms of the document query. Its ledger figures still convert.
     */
    #[Test]
    public function a_company_holding_only_ledger_lines_is_still_examined(): void
    {
        $this->anIncomeLine($this->second, '1000', 'AED');
        // A rate the table really holds, which says nothing about the dirham in either
        // direction — so the check cannot pass by noticing the table is empty.
        $this->rate('SAR', 'KWD', '12.00');

        $findings = (new MissingCurrencyRates)->run($this->scope());
        $reported = array_values(array_filter(
            $findings,
            fn (Finding $f): bool => $f->companyId === $this->second->id,
        ));

        self::assertCount(1, $reported);
        self::assertSame('book_to_reporting', $reported[0]->evidence['leg']);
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

    private function product(string $code, string $name, ?int $uomId = null): int
    {
        return DB::table('products')->insertGetId([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100_000, 999_999),
            'company_id' => null,
            'uom_id' => $uomId,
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

    /**
     * AED books, AED-only documents, and a rate table that cannot price the dirham at all.
     *
     * `seedCompanies()` already gives the second company AED books, so the mirror needs an AED
     * document on it and a rate table holding something — but nothing that reaches the dirham.
     * One `SAR` row against `KWD` does that: it is a real rate, so the check cannot pass by
     * noticing the table is empty, and it says nothing about AED in either direction.
     *
     * The "in either direction" is load-bearing and was not, when this fixture was first
     * written. It held one `AED` row against `KWD`, on the reasoning that a rate facing that way
     * prices a dinar company's dirham invoices and cannot price a dirham company's books in
     * dinars. That was true of the converter at the time. It is no longer: `CurrencyConverter`
     * now prices a pair from whichever end the mirror holds it, so that row DOES reach the
     * dirham and the configuration it described is no longer a withheld figure. Which is the
     * point of the pairing below — the check and the figure have to agree, and the way to keep
     * them agreeing is to ask them both rather than to assume either.
     */
    private function aBookInAedReadInKwd(): void
    {
        $invoice = $this->invoice($this->second->id, '1000', '0');
        DB::table('invoices')->where('id', $invoice)->update([
            'currency_code' => 'AED',
            'company_currency_code' => 'AED',
        ]);

        $this->anIncomeLine($this->second, '1000', 'AED');
        $this->rate('SAR', 'KWD', '12.00');
    }

    /** One posted income line, which is what `FinanceMetrics::ledgerRevenue()` folds. */
    private function anIncomeLine(Company $company, string $credit, string $currency): void
    {
        DB::table('accounting_entry_lines')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100_000, 999_999),
            'company_id' => $company->id,
            'move_odoo_id' => random_int(100_000, 999_999),
            'accounting_entry_id' => null,
            'invoice_id' => null,
            'move_name' => 'INC/2026/0001',
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'account_odoo_id' => 40,
            'account_type' => 'income',
            'internal_group' => 'income',
            'date' => now()->toDateString(),
            'name' => 'Sales',
            'debit' => '0',
            'credit' => $credit,
            'balance' => '-'.$credit,
            'currency_code' => $currency,
            'company_currency_code' => $currency,
            'reconciled' => false,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** One shared rate row: how many units of `$currency` buy one unit of `$base`. */
    private function rate(string $currency, string $base, string $rate): void
    {
        DB::table('currency_rates')->insert([
            'odoo_connection_id' => $this->connection->id,
            'currency_code' => $currency,
            'base_currency_code' => $base,
            'company_id' => null,
            'rate_date' => now()->toDateString(),
            'rate' => $rate,
            'inverse_rate' => (string) BigDecimal::one()
                ->dividedBy($rate, 12, RoundingMode::HalfUp),
            'source' => 'test',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** What the owner's finance screen shows for one company, read in one currency. */
    private function ledgerRevenueFor(Company $company, string $reportingCurrency): Metric
    {
        $user = $this->userWithEverything([$company->id]);

        return app(FinanceMetrics::class)->ledgerRevenue(MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$company->id]),
            DateRange::of(now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()),
            $reportingCurrency,
        ));
    }

    /**
     * One mirrored invoice line.
     *
     * `$displayType` is what Odoo said the line was. `'product'` is the ordinary case and the
     * default, so every caller written before the mirror recorded it keeps modelling a
     * synchronised mirror; `null` models a row written before the column existed, or an Odoo too
     * old to answer; `'cogs'` models the ledger's half of the invoice.
     */
    private function invoiceLine(
        int $invoiceId,
        string $subtotal,
        ?string $displayType = 'product',
        string $quantity = '1',
        ?bool $isDownPayment = null,
        int $sign = 1,
        ?int $productId = null,
        ?int $uomId = null,
        ?int $uomOdooId = null,
    ): void {
        $invoice = DB::table('invoices')->where('id', $invoiceId)->first();

        DB::table('invoice_items')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100_000, 999_999),
            'invoice_id' => $invoiceId,
            'move_odoo_id' => $invoice->odoo_id,
            'company_id' => $invoice->company_id,
            'product_id' => $productId,
            'uom_id' => $uomId,
            'uom_odoo_id' => $uomOdooId ?? ($uomId === null ? null : 1),
            'name' => 'A line',
            'display_type' => $displayType,
            'quantity' => $quantity,
            'price_unit' => $subtotal,
            'price_subtotal' => $subtotal,
            'price_total' => $subtotal,
            'currency_code' => 'KWD',
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'invoice_date' => now()->toDateString(),
            'is_downpayment' => $isDownPayment,
            'sign' => $sign,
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
