<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\ReportWriter;
use App\Models\AuditLog;
use App\Models\OdooConnection;
use App\Models\Product;
use App\Models\ReportExport;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Exports leave the building. What is in the file and who can fetch it both matter more here
 * than anywhere else, because a file outlives the session that made it.
 */
final class ExportTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private OdooConnection $connection;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->companyId = $first->id;

        $product = Product::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 7001,
            'name' => 'Test Product',
            'default_code' => 'TP-001',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '12.500',
            'standard_price' => '7.250',
            'currency_code' => 'KWD',
            'active' => true,
        ]);

        // One confirmed order, so the analysis reports have source data and are actually
        // produced rather than written as "this cannot be answered yet". Without it every
        // analysis export is a one-line availability note and the engine path below is
        // never reached — which is how an analysis export came to fail unnoticed.
        $this->connection = $connection;
        $this->product = $product;
        $this->seedOrder($product, '2026-06-05', '100.000', '20');
    }

    /** Holds every permission the catalogue asks for. */
    private function readerOfEveryReport(): User
    {
        return $this->userWith(
            [
                Permissions::REPORTS_EXPORT,
                Permissions::SALES_VIEW,
                Permissions::FINANCE_VIEW,
                Permissions::FINANCE_VIEW_RECEIVABLES,
                Permissions::FINANCE_VIEW_EXPENSES,
                // A trial balance shows every account, so it takes the key of every part of the
                // ledger that has one.
                Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
                Permissions::FINANCE_VIEW_PROFIT,
                Permissions::FINANCE_VIEW_PAYABLES,
                Permissions::FINANCE_VIEW_BANK_BALANCES,
                ...Permissions::overJournals(),
                Permissions::INVENTORY_VIEW,
                Permissions::INVENTORY_VIEW_VALUATION,
                Permissions::PRODUCTS_VIEW,
                Permissions::PURCHASES_VIEW,
                // §47's quality families read what this platform recorded about its own passes,
                // which is the sync health page's grant, and the evaluation results, which is
                // the AI administrator's.
                Permissions::ADMIN_VIEW_SYNC_HEALTH,
                Permissions::AI_MANAGE,
                // The tax family moved out of `finance.view` and behind the key §27 names for
                // it. This test's reader is whoever holds every grant the catalogue asks for,
                // so the list grows with the catalogue; `NarrowedGrantTest` is what holds the
                // separate question of whether splitting the key removed a family from a role.
                Permissions::FINANCE_VIEW_TAX,
                Permissions::TAX_VIEW_EXPOSURE,
                Permissions::TAX_VIEW_REGISTRATIONS,
                Permissions::TAX_EXPORT,
                Permissions::SALES_VIEW_SUBSCRIPTIONS,
                // A grouping is authorised as well as a figure since `AnalyticsQuery` began
                // checking `DimensionPermissions`, and several declared reports are rankings
                // by customer. Part of "every grant the catalogue asks for".
                Permissions::SALES_VIEW_CUSTOMERS,
                // The two projection reports ask for a second key beside their figures'
                // (`ReportDefinition::$alsoRequires`), because a statement about dates that have
                // not happened is a different permission from the figures being projected. The
                // dashboard parents go in with them: a refinement opens nothing without the key
                // it refines, which `User::grantedPermissionKeys()` enforces.
                Permissions::DASHBOARD_VIEW,
                Permissions::DASHBOARD_VIEW_FORECASTS,
                Permissions::FINANCE_VIEW_SIMULATIONS,
                // The returns are worked out from approved rules, and that is an estimate of a
                // liability.
                Permissions::LEGAL_VIEW,
                Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            ],
            [$this->companyId],
        );
    }

    private function seedOrder(Product $product, string $date, string $amount, string $qty, int $seed = 0): void
    {
        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 9000 + $seed,
            'company_id' => $this->companyId, 'name' => 'SO/'.(9000 + $seed),
            'partner_odoo_id' => 901, 'commercial_partner_odoo_id' => 901, 'partner_name' => 'Customer',
            'date_order' => $date.' 10:00:00', 'state' => 'sale', 'invoice_status' => 'to invoice',
            'delivery_status' => 'full', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => $amount, 'amount_tax' => '0', 'amount_total' => $amount,
            'salesperson_name' => 'Dana', 'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 90000 + $seed,
            'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->companyId, 'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id, 'name' => $product->name,
            'product_uom_qty' => $qty, 'qty_delivered' => $qty, 'qty_invoiced' => '0',
            'price_unit' => '5.000', 'discount' => '0', 'price_subtotal' => $amount,
            'price_total' => $amount, 'price_tax' => '0', 'purchase_price' => '3.000',
            'currency_code' => 'KWD', 'sequence' => 10, 'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }

    #[Test]
    public function an_analysis_export_carries_the_engines_figures_and_not_just_a_header(): void
    {
        $user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW],
            [$this->companyId],
        );

        $response = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'sales_by_product', 'format' => 'csv',
            'from' => '2026-06-01', 'to' => '2026-06-30',
        ])->assertCreated();

        $contents = $this->contentsOf($response->json('data.id'));

        self::assertStringContainsString('Test Product', $contents);
        // 20 units at 5.000 is the order's 100.000, written at the dinar's three decimals.
        self::assertStringContainsString('100.000', $contents);
        self::assertStringContainsString('Revenue', $contents);
    }

    #[Test]
    public function a_file_longer_than_one_engine_page_is_written_whole(): void
    {
        // The engine answers at most AnalyticsQuery::MAX_LIMIT rows to one question, so a
        // file of more groups than that is several questions walked by offset. This is the
        // test that fails if the walk is ever replaced by a single enormous query, which is
        // the shape that silently wrote nothing at all.
        $groups = AnalyticsQuery::MAX_LIMIT + 20;

        for ($i = 1; $i <= $groups - 1; $i++) {
            $bulk = Product::query()->create([
                'odoo_connection_id' => $this->connection->id, 'odoo_id' => 20000 + $i,
                'name' => 'Bulk Product '.$i, 'default_code' => 'BP-'.$i, 'product_type' => 'consu',
                'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '5.000',
                'standard_price' => '3.000', 'currency_code' => 'KWD', 'active' => true,
            ]);

            $this->seedOrder($bulk, '2026-06-05', '5.000', '1', $i);
        }

        $user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW],
            [$this->companyId],
        );

        $response = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'sales_by_product', 'format' => 'csv',
            'from' => '2026-06-01', 'to' => '2026-06-30',
        ])->assertCreated();

        $contents = $this->contentsOf($response->json('data.id'));

        // Every product named once, including the ones that can only be on a second page.
        self::assertStringContainsString('Bulk Product '.($groups - 1), $contents);
        self::assertSame($groups - 1, substr_count($contents, 'Bulk Product '));
        self::assertStringContainsString('Test Product', $contents);
    }

    #[Test]
    public function a_cost_column_is_absent_from_the_file_when_the_caller_may_not_see_costs(): void
    {
        $user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW],
            [$this->companyId],
        );

        $response = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'products',
            'format' => 'csv',
        ]);

        $response->assertCreated();

        $contents = $this->contentsOf($response->json('data.id'));

        // Absent, not blank. A "Cost" header with empty cells still tells the reader that a
        // cost exists and that they were not allowed to have it.
        self::assertStringNotContainsString('Cost', $contents);
        self::assertStringNotContainsString('7.250', $contents);
        self::assertStringContainsString('TP-001', $contents);
    }

    #[Test]
    public function the_cost_column_appears_once_the_permission_is_held(): void
    {
        $user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW, Permissions::PRODUCTS_VIEW_COST],
            [$this->companyId],
        );

        $response = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'products',
            'format' => 'csv',
        ]);

        $contents = $this->contentsOf($response->json('data.id'));

        self::assertStringContainsString('Cost', $contents);
        self::assertStringContainsString('7.250', $contents);
    }

    #[Test]
    public function exporting_a_report_whose_subject_you_cannot_see_is_refused(): void
    {
        // Permission to export is not permission to export everything.
        $user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW],
            [$this->companyId],
        );

        $this->actingAs($user)
            ->postJson('/api/v1/exports', ['report' => 'receivables_ageing', 'format' => 'csv'])
            ->assertForbidden();
    }

    #[Test]
    public function another_persons_download_token_does_not_work(): void
    {
        $owner = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW], [$this->companyId]);
        $other = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW], [$this->companyId]);

        $created = $this->actingAs($owner)->postJson('/api/v1/exports', [
            'report' => 'products',
            'format' => 'csv',
        ]);

        $token = ReportExport::query()->findOrFail($created->json('data.id'))->download_token;

        // The token is unguessable, but it is not the only check: the file belongs to a person.
        $this->actingAs($other)
            ->get("/api/v1/exports/download/{$token}")
            ->assertNotFound();
    }

    #[Test]
    public function an_expired_download_is_refused_and_says_so(): void
    {
        $user = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW], [$this->companyId]);

        $created = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'products',
            'format' => 'csv',
        ]);

        $export = ReportExport::query()->findOrFail($created->json('data.id'));
        $export->forceFill(['expires_at' => CarbonImmutable::now()->subHour()])->save();

        $this->actingAs($user)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertStatus(410)
            ->assertJson(['error' => 'expired']);
    }

    #[Test]
    public function a_stored_file_that_is_no_longer_the_one_that_was_made_is_not_handed_over(): void
    {
        $user = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW], [$this->companyId]);
        $export = ReportExport::query()->findOrFail($this->actingAs($user)->postJson('/api/v1/exports', ['report' => 'products', 'format' => 'csv'])->json('data.id'));
        $address = '/api/v1/exports/download/'.$export->download_token;

        $given = $this->get($address)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        self::assertStringStartsWith('attachment;', (string) $given->headers->get('Content-Disposition'));
        self::assertSame($export->content_sha256, hash('sha256', $given->streamedContent()));

        Storage::disk('local')->put((string) $export->file_path, 'Code,Name');
        $this->get($address)->assertConflict()->assertJsonPath('error', 'file_changed');

        // One copy was taken, and one was refused. The trail tells them apart.
        self::assertSame(
            ['export.downloaded', 'export.integrity_failed'],
            AuditLog::query()->whereIn('action', ['export.downloaded', 'export.integrity_failed'])->orderBy('id')->pluck('action')->all(),
        );
    }

    #[Test]
    public function every_export_is_recorded_in_the_audit_trail(): void
    {
        $user = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW], [$this->companyId]);

        $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'products',
            'format' => 'csv',
        ])->assertCreated();

        // "Who took a copy of this, and when" must be answerable after the file is gone.
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'export.created',
        ]);
    }

    #[Test]
    public function an_unknown_report_or_format_is_rejected(): void
    {
        $user = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW], [$this->companyId]);

        $this->actingAs($user)
            ->postJson('/api/v1/exports', ['report' => 'everything', 'format' => 'csv'])
            ->assertStatus(422);

        $this->actingAs($user)
            ->postJson('/api/v1/exports', ['report' => 'products', 'format' => 'docx'])
            ->assertStatus(422);
    }

    #[Test]
    public function the_catalogue_lists_only_reports_the_caller_can_run(): void
    {
        $user = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW], [$this->companyId]);

        $response = $this->actingAs($user)->getJson('/api/v1/exports');

        $keys = array_column($response->json('data.reports'), 'key');

        self::assertContains('products', $keys);
        self::assertNotContains('receivables_ageing', $keys);
        self::assertFalse($response->json('data.reports.0.includes_sensitive_columns'));
    }

    #[Test]
    public function the_financial_summary_holds_figures_and_nothing_that_is_not_one(): void
    {
        $user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::FINANCE_VIEW],
            [$this->companyId],
        );

        $response = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'financial_summary',
            'format' => 'csv',
            'from' => '2026-06-01',
            'to' => '2026-06-30',
        ]);

        $response->assertCreated();

        $contents = $this->contentsOf($response->json('data.id'));

        // The freshness block sits under `meta` and carries a `state` of its own — 'stale',
        // from a vocabulary that has nothing to do with a metric's ok / estimated /
        // unavailable. It was being flattened as though it were a figure, so every financial
        // summary carried a row called "meta / freshness" with no value, and PHP warned about
        // the missing key on the way past. A report of figures holds figures.
        self::assertStringNotContainsString('freshness', $contents);
        self::assertStringNotContainsString('stale', $contents);

        // These two assertions used to name `revenue / net_invoiced_sales` and
        // `working_capital / receivables` — the KPI payload's own key path, which is what the
        // row label was. That is the defect `FinancialSummaryRowsTest` now covers: an
        // Arabic-reading owner got an internal English path for every row of a report whose
        // column headers are all bilingual. Asserting the reader-facing name instead is
        // strictly stronger — the old strings would pass over a label nobody can read, and
        // these cannot.
        self::assertStringContainsString('Revenue — Net invoiced sales', $contents);
        self::assertStringContainsString('Working capital — Owed by customers', $contents);
        self::assertStringNotContainsString('revenue / net_invoiced_sales', $contents);

        // And the file says which rows may be added together, which is the other half: each
        // compared figure is repeated beside its previous period, in the same money column as
        // the amounts. (The ageing subtotal is the other non-additive row and this reader
        // holds no receivables permission, so only `current` is produced for them —
        // `FinancialSummaryRowsTest` covers the subtotal with a reader who does.)
        self::assertStringContainsString('"What this row is"', $contents);
        self::assertStringContainsString("Repeats the figure's own row above", $contents);
    }

    #[Test]
    public function every_report_can_be_produced_in_every_format(): void
    {
        // The catalogue promises the formats each report lists. A format that throws for one of
        // them is a download button that does nothing, which is only ever discovered by the
        // person who needed the file.
        $user = $this->readerOfEveryReport();

        // Every declared report in three formats is sixty requests, and the endpoint allows
        // six a minute. The limiter is the subject of its own test below; here it is in the
        // way.
        $this->withoutMiddleware(ThrottleRequests::class);

        foreach (ReportCatalogue::ids() as $report) {
            foreach (ReportCatalogue::get($report)->formats as $format) {
                $this->app['auth']->forgetGuards();

                $response = $this->actingAs($user)->postJson('/api/v1/exports', [
                    'report' => $report,
                    'format' => $format,
                    'from' => '2026-06-01',
                    'to' => '2026-06-30',
                ]);

                if ($format === 'pdf' && ReportWriter::browser() === null) {
                    // This machine has no headless browser. That is a missing capability,
                    // not a broken report, and the server must say which — so the assertion
                    // moves to the answer it gives rather than being skipped.
                    $response->assertStatus(503)->assertJson(['error' => 'pdf_unavailable']);

                    continue;
                }

                // Named, because a bare "expected 201, got 500" over sixty requests does not
                // say which of the sixty, and the one that breaks is never the first.
                self::assertSame(
                    201,
                    $response->status(),
                    "{$report}.{$format}: ".mb_substr((string) $response->getContent(), 0, 300),
                );

                $export = ReportExport::query()->findOrFail($response->json('data.id'));

                self::assertSame('completed', $export->status, "{$report}.{$format}: {$export->error}");
                self::assertNotNull($export->file_path, "{$report}.{$format} wrote no file");
                self::assertGreaterThan(0, (int) $export->file_size, "{$report}.{$format} is empty");

                $bytes = (string) $export->file()?->contents();

                // Each format by its own signature, so a writer that quietly produced CSV
                // under an .xlsx name would be caught.
                match ($format) {
                    'csv' => self::assertStringStartsWith("\u{FEFF}", $bytes, 'CSV needs its BOM for Excel to read Arabic'),
                    'xlsx' => self::assertStringStartsWith('PK', $bytes, "{$report}.xlsx is not a workbook"),
                    'pdf' => self::assertStringStartsWith('%PDF', $bytes, "{$report}.pdf is not a PDF"),
                    'xml' => self::assertStringStartsWith('<?xml', $bytes, "{$report}.xml is not XML"),
                    'json' => self::assertJson($bytes, "{$report}.json is not JSON"),
                    default => self::fail("unknown format {$format}"),
                };
            }
        }
    }

    /** Nothing was sold, paid or moved that month. That is an answer to each of them, and so it is a file. */
    #[Test]
    public function every_report_of_a_month_in_which_nothing_happened_is_a_file_all_the_same(): void
    {
        $user = $this->readerOfEveryReport();
        $this->withoutMiddleware(ThrottleRequests::class);
        $without = [];

        foreach (ReportCatalogue::ids() as $report) {
            $this->app['auth']->forgetGuards();
            $made = $this->actingAs($user)->postJson('/api/v1/exports', [
                'report' => $report, 'format' => 'csv', 'from' => '2026-03-01', 'to' => '2026-03-31',
            ]);

            self::assertSame(201, $made->status(), $report.': '.mb_substr((string) $made->getContent(), 0, 300));
            $export = ReportExport::query()->findOrFail($made->json('data.id'));
            self::assertSame(ReportExport::COMPLETED, $export->status, "{$report}: {$export->error}");
            self::assertStringStartsWith("\u{FEFF}", (string) $export->file()?->contents(), $report);

            if ($export->row_count === 0) {
                $without[] = $report;
            }
        }

        // Some of them say in a row what they cannot answer. These have nothing to give and say nothing.
        self::assertContains('sales_by_customer', $without);
        self::assertContains('sales_orders', $without);
    }

    #[Test]
    public function a_statement_asks_which_period_it_covers_and_every_other_report_can_do_without(): void
    {
        // The exports page opens with both dates empty. A report that could not be drawn up
        // without them used to fail there with whatever the code had tripped over.
        $user = $this->userWithEverything([$this->companyId]);
        $this->withoutMiddleware(ThrottleRequests::class);
        $asked = [];

        foreach (ReportCatalogue::ids() as $report) {
            $this->app['auth']->forgetGuards();
            $answer = $this->actingAs($user)->postJson('/api/v1/exports', ['report' => $report, 'format' => 'csv', 'mode' => 'sync']);

            if (ReportCatalogue::get($report)->needsPeriod) {
                $answer->assertStatus(422)->assertJsonPath('error', 'period_required');
                self::assertNotSame('', (string) $answer->json('message_ar'));
                $asked[] = $report;

                continue;
            }

            self::assertSame(201, $answer->status(), "{$report}: ".mb_substr((string) $answer->getContent(), 0, 300));
        }

        self::assertContains('trial_balance', $asked);
        self::assertSame(0, ReportExport::query()->where('status', '!=', ReportExport::COMPLETED)->count());

        // And the page is told before it asks.
        $listed = collect($this->getJson('/api/v1/exports')->assertOk()->json('data.reports'))->where('needs_period', true)->pluck('key');
        self::assertEqualsCanonicalizing($asked, $listed->all());
    }

    #[Test]
    public function a_range_named_as_the_figures_name_it_is_the_range_of_the_file(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]))->postJson('/api/v1/exports', [
            'report' => 'trial_balance', 'format' => 'csv', 'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
        ])->assertCreated();

        $covered = ReportExport::query()->latest('id')->firstOrFail()->filters;
        self::assertSame(['2026-06-01', '2026-06-30'], [$covered['from'], $covered['to']]);
    }

    #[Test]
    public function a_finished_file_is_listed_under_its_name_and_what_kind_of_document_it_is(): void
    {
        $user = $this->userWithEverything([$this->companyId]);

        foreach (['products' => [], 'trial_balance' => ['from' => '2026-06-01', 'to' => '2026-06-30']] as $report => $dates) {
            $this->actingAs($user)->postJson('/api/v1/exports', ['report' => $report, 'format' => 'csv', ...$dates])->assertCreated();
        }

        $this->postJson('/api/v1/analytics/query/export', [
            'metrics' => ['revenue'], 'dimensions' => ['customer'], 'format' => 'csv',
            'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
        ])->assertCreated();

        $rows = collect($this->getJson('/api/v1/exports')->assertOk()->json('data.recent'))->keyBy('report');

        self::assertSame(['Product catalogue', 'Management report'], [$rows['products']['name'], $rows['products']['artifact_class_label']]);
        self::assertSame(['ميزان المراجعة', 'قائمة محاسبية غير مدقَّقة'], [$rows['trial_balance']['name_ar'], $rows['trial_balance']['artifact_class_label_ar']]);
        self::assertSame('Figures you chose', $rows['analytics.view']['name']);
    }

    #[Test]
    public function a_binary_that_is_executable_and_will_not_run_is_not_a_browser(): void
    {
        // This is what CI hit, and what `is_executable()` alone could not see. The path
        // existed and carried the execute bit; running it produced
        // `sh: exec: /opt/pw-browsers/chromium: not found`, because the symlink led into a
        // browser bundle that is on the development container and not on a build runner.
        // The export then answered 500 — a broken server — for what is a missing
        // capability and has its own 503.
        $broken = sys_get_temp_dir().'/premier-not-a-browser-'.getmypid();
        file_put_contents($broken, "#!/nonexistent/interpreter\necho hello\n");
        chmod($broken, 0o755);

        self::assertTrue(is_executable($broken), 'the probe is pointless unless this is true');

        config(['premier.exports.chromium_binary' => $broken]);

        $user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW],
            [$this->companyId],
        );

        $this->actingAs($user)
            ->postJson('/api/v1/exports', ['report' => 'products', 'format' => 'pdf'])
            ->assertStatus(503)
            ->assertJson(['error' => 'pdf_unavailable']);

        unlink($broken);
    }

    #[Test]
    public function a_server_without_a_browser_says_so_instead_of_failing(): void
    {
        // The PDF writer shells out to headless Chromium. A machine that has not got one —
        // a bare build agent, a slim container — used to answer 500, which reads as "try
        // again" for something no retry will fix. CSV and XLSX are unaffected and the
        // answer says so.
        config(['premier.exports.chromium_binary' => '/nonexistent/chromium']);

        $user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW],
            [$this->companyId],
        );

        $this->actingAs($user)
            ->postJson('/api/v1/exports', ['report' => 'products', 'format' => 'pdf'])
            ->assertStatus(503)
            ->assertJson(['error' => 'pdf_unavailable'])
            ->assertJsonPath('formats', fn (array $formats): bool => ! in_array('pdf', $formats, true) && $formats !== []);

        $this->app['auth']->forgetGuards();

        $this->actingAs($user)
            ->postJson('/api/v1/exports', ['report' => 'products', 'format' => 'csv'])
            ->assertCreated();
    }

    #[Test]
    public function running_reports_in_a_burst_is_rate_limited(): void
    {
        // An export is the most expensive thing a reader can ask for: it walks a year of
        // documents and writes a file. Six a minute is deliberate, and the seventh waits.
        $user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW],
            [$this->companyId],
        );

        for ($i = 1; $i <= 6; $i++) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($user)
                ->postJson('/api/v1/exports', ['report' => 'products', 'format' => 'csv'])
                ->assertCreated();
        }

        $this->app['auth']->forgetGuards();
        $this->actingAs($user)
            ->postJson('/api/v1/exports', ['report' => 'products', 'format' => 'csv'])
            ->assertStatus(429);
    }

    #[Test]
    public function the_catalogue_is_shaped_the_way_the_apps_read_it(): void
    {
        // The Flutter client reads data.reports[], data.recent[] and meta.retention_hours,
        // and takes the download token out of the last path segment of download_url. Renaming
        // any of those is a silent empty screen on a phone that has already shipped, so the
        // shape is asserted rather than assumed.
        $user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW],
            [$this->companyId],
        );

        $this->actingAs($user)
            ->postJson('/api/v1/exports', ['report' => 'products', 'format' => 'csv'])
            ->assertCreated();

        $this->app['auth']->forgetGuards();

        $response = $this->actingAs($user)->getJson('/api/v1/exports');

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => [
                'reports' => [['key', 'name', 'name_ar', 'description', 'formats', 'includes_sensitive_columns']],
                'recent' => [['id', 'report', 'format', 'status', 'row_count', 'file_size', 'expires_at', 'created_at', 'download_url']],
            ],
            'meta' => ['retention_hours', 'max_rows'],
        ]);

        $url = (string) $response->json('data.recent.0.download_url');
        $token = ReportExport::query()->latest('id')->firstOrFail()->download_token;

        self::assertSame($token, basename(parse_url($url, PHP_URL_PATH) ?: ''));
    }

    #[Test]
    public function a_report_past_the_row_ceiling_says_so_rather_than_failing(): void
    {
        // The ceiling itself worked already: an export of every invoice of five years was
        // refused and its half-written file deleted. What came back was HTTP 500 and "Something
        // went wrong on our side." — measured on the benchmark mirror at 135,000 rows against a
        // ceiling of 100,000, after thirty-eight seconds of generating the file it then threw
        // away. The refusal is the reader's to act on, so it has to reach them.
        // Two orders against a ceiling of one, which is the same arithmetic as 135,000 against
        // 100,000 and runs in a test.
        $this->seedOrder($this->product, '2026-06-07', '50.000', '10', 1);
        config(['premier.exports.max_rows' => 1]);

        $user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW],
            [$this->companyId],
        );

        $response = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'sales_orders', 'format' => 'csv',
            'from' => '2026-06-01', 'to' => '2026-06-30',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('error', 'http_error');
        self::assertStringContainsString('row limit', (string) $response->json('message'));
        self::assertStringContainsString('Narrow the date range', (string) $response->json('message'));

        // Nothing is left behind on disk under a ceiling that refused the file.
        self::assertSame([], Storage::disk('local')->files('exports'));
    }

    public function test_a_name_that_looks_like_a_formula_is_exported_as_text(): void
    {
        // Excel, Numbers and LibreOffice all read a leading =, +, - or @ as a formula. These
        // values come from Odoo, so a partner named "=cmd|..." would become executable
        // content in a file the owner opens somewhere else.
        $risky = [
            '=cmd|\'/c calc\'!A1',
            '+1+1',
            '@SUM(A1)',
            '-Hyphen Trading',
            "\tLeading tab",
        ];

        foreach ($risky as $value) {
            self::assertSame("'".$value, ReportWriter::safeCell($value), $value.' should be quoted');
        }
    }

    public function test_a_negative_amount_is_still_a_number(): void
    {
        // The false positive that would matter: money is formatted with a leading minus, and
        // an apostrophe in front of it turns every negative figure in the sheet into text.
        foreach (['-1,234.500', '-0.750', '1,234.500', '12.5%', '+500', ''] as $value) {
            self::assertSame($value, ReportWriter::safeCell($value), $value.' should be left alone');
        }
    }

    private function contentsOf(int $exportId): string
    {
        $export = ReportExport::query()->findOrFail($exportId);

        self::assertSame('completed', $export->status, (string) $export->error);
        self::assertNotNull($export->file_path);

        return (string) $export->file()?->contents();
    }
}
