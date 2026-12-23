<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\AiBenchmarkCase;
use App\Models\AiBenchmarkRun;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ReconciliationCheck;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SubscriptionPlan;
use App\Models\SyncCompletenessCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §47's report families, and the boundary each of them has to hold.
 *
 * The families added in V3 read from three different places: the engine that already answers
 * a screen, this platform's own record of a pass it ran, and the metric registry. What they
 * have in common is the thing worth testing — a report is not a way around the company
 * boundary, and a figure in a report is the figure the engine computed rather than one the
 * report added up for itself.
 */
final class V3ReportFamiliesTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $otherCompanyId;

    private int $connectionId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;
        $this->connectionId = $connection->id;

        $product = Product::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 901, 'company_id' => null,
            'name' => 'Date Syrup 500ml', 'default_code' => 'SYR-500', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units',
            'list_price' => '5.000', 'standard_price' => '3.000', 'currency_code' => 'KWD',
            'active' => true, 'synced_at' => now(),
        ]);

        // Trade in both companies, so a comparison has two rows to compare and an isolated
        // reader has exactly one. Revenue is measured on the lines, so the lines are seeded.
        foreach ([[$this->companyId, 9001, '250.000', '50'], [$this->otherCompanyId, 9002, '90.000', '18']] as [$companyId, $odooId, $amount, $qty]) {
            $order = SalesOrder::query()->create([
                'odoo_connection_id' => $connection->id, 'odoo_id' => $odooId, 'company_id' => $companyId,
                'name' => 'SO/'.$odooId, 'partner_odoo_id' => 700 + $companyId,
                'commercial_partner_odoo_id' => 700 + $companyId, 'partner_name' => 'Customer '.$companyId,
                'date_order' => '2026-06-05 10:00:00', 'state' => 'sale', 'invoice_status' => 'to invoice',
                'delivery_status' => 'full', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
                'amount_untaxed' => $amount, 'amount_tax' => '0', 'amount_total' => $amount,
                'synced_at' => now(),
            ]);

            SalesOrderItem::query()->create([
                'odoo_connection_id' => $connection->id, 'odoo_id' => $odooId * 10,
                'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id, 'company_id' => $companyId,
                'product_id' => $product->id, 'product_odoo_id' => $product->odoo_id,
                'name' => $product->name,
                'product_uom_qty' => $qty, 'qty_delivered' => $qty, 'qty_invoiced' => '0',
                'price_unit' => '5.000', 'discount' => '0', 'price_subtotal' => $amount,
                'price_total' => $amount, 'price_tax' => '0', 'purchase_price' => '3.000',
                'currency_code' => 'KWD', 'sequence' => 10, 'order_date' => $order->date_order,
                'synced_at' => now(),
            ]);

            Invoice::query()->create([
                'odoo_connection_id' => $connection->id, 'odoo_id' => $odooId + 500, 'company_id' => $companyId,
                'name' => 'INV/'.$odooId, 'move_type' => 'out_invoice', 'state' => 'posted',
                'partner_odoo_id' => 700 + $companyId, 'commercial_partner_odoo_id' => 700 + $companyId,
                'partner_name' => 'Customer '.$companyId,
                'date' => '2026-06-07', 'invoice_date' => '2026-06-07', 'invoice_date_due' => '2026-07-07',
                'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
                'amount_untaxed' => $amount, 'amount_tax' => '0', 'amount_total' => $amount,
                'amount_residual' => '0', 'amount_total_signed' => $amount,
                'amount_untaxed_signed' => $amount, 'amount_residual_signed' => '0',
                'payment_state' => 'paid', 'synced_at' => now(),
            ]);
        }
    }

    /** @return array<string, string> */
    private function window(): array
    {
        return ['start' => '2026-06-01', 'end' => '2026-06-30', 'range' => 'custom'];
    }

    #[Test]
    public function the_centre_offers_every_v3_family_in_both_languages(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $body = $this->getJson('/api/v1/reports')->assertOk()->json();
        $categories = collect($body['data'])->keyBy('id');

        foreach (['company', 'subscriptions', 'intelligence', 'quality'] as $id) {
            $this->assertTrue($categories->has($id), "the Centre offers no {$id} section");
            $this->assertMatchesRegularExpression(
                '/\p{Arabic}/u',
                (string) $categories[$id]['label_ar'],
                "the {$id} section has no Arabic name",
            );
        }

        $ids = collect($body['data'])->flatMap(fn (array $c): array => $c['reports'])->pluck('id')->all();

        // Each of §47's families, by the id the catalogue registers it under.
        foreach ([
            'company_comparison', 'connection_overview',
            'expenses_over_time', 'expenses_by_category', 'budget_variance',
            'subscription_revenue', 'subscription_renewals', 'subscription_movement', 'subscription_retention',
            'abc_analysis', 'smart_reorder', 'demand_forecast', 'cash_flow_forecast', 'scenario_comparison',
            'data_quality', 'sync_completeness', 'odoo_reconciliation', 'ai_benchmark',
            'supplier_performance',
        ] as $report) {
            $this->assertContains($report, $ids, "the Centre does not offer {$report}");
        }
    }

    #[Test]
    public function every_declared_report_names_itself_and_its_method_in_both_languages(): void
    {
        foreach (ReportCatalogue::all() as $id => $report) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $report->labelAr, "{$id} has no Arabic name");
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $report->descriptionAr, "{$id} has no Arabic description");
            $this->assertNotSame('', $report->methodology, "{$id} states no methodology");
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $report->methodologyAr, "{$id} has no Arabic methodology");

            foreach ($report->columns as $column) {
                $this->assertMatchesRegularExpression(
                    '/\p{Arabic}/u',
                    $column->labelAr,
                    "{$id}.{$column->id} has no Arabic heading",
                );
            }
        }
    }

    #[Test]
    public function the_company_comparison_puts_one_row_against_each_company_in_scope(): void
    {
        Sanctum::actingAs($this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->companyId, $this->otherCompanyId],
        ));

        $response = $this->getJson('/api/v1/reports/company_comparison?'.http_build_query(
            [...$this->window(), 'companies' => ScopeSelection::ALL],
        ))->assertOk();

        $rows = collect($response->json('data.rows'));
        $this->assertCount(2, $rows, 'two companies traded, so there are two rows');

        $byCompany = $rows->mapWithKeys(fn (array $row): array => [
            (string) $row['labels']['company'] => $row['metrics']['revenue']['value'],
        ]);

        // 250.000 and 90.000, each kept to its own company rather than pooled.
        $this->assertEqualsCanonicalizing(['250.000', '90.000'], $byCompany->values()->all());
    }

    #[Test]
    public function a_reader_holding_one_company_cannot_read_the_others_row(): void
    {
        Sanctum::actingAs($this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
            [$this->otherCompanyId],
        ));

        $rows = $this->getJson('/api/v1/reports/company_comparison?'.http_build_query($this->window()))
            ->assertOk()
            ->json('data.rows');

        $this->assertCount(1, $rows);
        $this->assertSame('90.000', $rows[0]['metrics']['revenue']['value']);
    }

    #[Test]
    public function the_connection_overview_groups_by_the_installation_a_record_came_from(): void
    {
        Sanctum::actingAs($this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->companyId, $this->otherCompanyId],
        ));

        $rows = $this->getJson('/api/v1/reports/connection_overview?'.http_build_query(
            [...$this->window(), 'companies' => ScopeSelection::ALL],
        ))->assertOk()->json('data.rows');

        // Both companies are mirrored from the one connection, so both totals land in one row.
        $this->assertCount(1, $rows);
        $this->assertSame('340.000', $rows[0]['metrics']['revenue']['value']);
    }

    #[Test]
    public function an_expense_report_is_refused_without_the_expense_permission(): void
    {
        Sanctum::actingAs($this->userWith(
            // Finance, but not expenses: the nearest permission that must not be enough.
            [Permissions::REPORTS_VIEW, Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW],
            [$this->companyId],
        ));

        // 404 rather than 403, deliberately: which reports exist is itself information, so a
        // report this reader may not run is one that, as far as they can tell, is not there.
        $this->getJson('/api/v1/reports/expenses_by_category?'.http_build_query($this->window()))
            ->assertNotFound();

        $this->getJson('/api/v1/reports/expenses_over_time?'.http_build_query($this->window()))
            ->assertNotFound();

        // And it is absent from the catalogue too, not merely refused at the door.
        $offered = collect($this->getJson('/api/v1/reports')->assertOk()->json('data'))
            ->flatMap(fn (array $c): array => $c['reports'])->pluck('id');
        $this->assertFalse($offered->contains('expenses_by_category'));
    }

    #[Test]
    public function a_reconciliation_report_shows_only_the_companies_in_scope(): void
    {
        $batch = (string) Str::uuid();

        foreach ([$this->companyId => 'revenue', $this->otherCompanyId => 'collections'] as $companyId => $measure) {
            ReconciliationCheck::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'batch_id' => $batch,
                'measure' => $measure,
                'company_id' => $companyId,
                'currency_code' => 'KWD',
                'period_start' => '2026-06-01',
                'period_end' => '2026-06-30',
                'status' => 'agrees',
                'source_value' => '250.000000',
                'local_value' => '250.000000',
                'difference' => '0',
                'tolerance' => '0.001',
                'source_records' => 1,
                'local_records' => 1,
                'checked_at' => now(),
            ]);
        }

        Sanctum::actingAs($this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::DASHBOARD_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$this->companyId],
        ));

        $rows = $this->getJson('/api/v1/reports/odoo_reconciliation?'.http_build_query($this->window()))
            ->assertOk()
            ->json('data.rows');

        $this->assertCount(1, $rows, 'a check filed against a company out of scope is not a row');
        $this->assertSame('revenue', $rows[0]['measure']);
        $this->assertSame('agrees', $rows[0]['status']);
    }

    #[Test]
    public function a_completeness_report_shows_only_the_companies_in_scope(): void
    {
        $batch = (string) Str::uuid();

        foreach ([$this->companyId => 'sale.order', $this->otherCompanyId => 'account.move'] as $companyId => $model) {
            SyncCompletenessCheck::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'batch_id' => $batch,
                'step_key' => 'orders',
                'model' => $model,
                'company_id' => $companyId,
                'status' => 'complete',
                'source_count' => 10,
                'local_count' => 10,
                'demo_count' => 0,
                'missing_count' => 0,
                'unexpected_count' => 0,
                'ids_compared' => true,
                'checked_at' => now(),
            ]);
        }

        Sanctum::actingAs($this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::DASHBOARD_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$this->companyId],
        ));

        $rows = $this->getJson('/api/v1/reports/sync_completeness?'.http_build_query($this->window()))
            ->assertOk()
            ->json('data.rows');

        $this->assertCount(1, $rows);
        $this->assertSame('sale.order', $rows[0]['model']);
    }

    #[Test]
    public function a_benchmark_run_over_a_company_out_of_scope_is_not_readable(): void
    {
        $reader = $this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::DASHBOARD_VIEW, Permissions::AI_MANAGE],
            [$this->companyId],
        );

        $provider = AiProvider::query()->create([
            'key' => 'local', 'name' => 'Local', 'name_ar' => 'محلي', 'kind' => 'local',
            'is_local' => true, 'max_classification' => 'confidential', 'is_enabled' => true,
        ]);

        $model = AiModel::query()->create([
            'ai_provider_id' => $provider->id, 'gateway_name' => 'local/small',
            'name' => 'Local small', 'name_ar' => 'محلي صغير',
            'probe_ok' => true, 'generation_ok' => true, 'is_enabled' => true,
        ]);

        // One run over a company this reader holds, one over that company *and* another they
        // do not. The second must be unreadable: a benchmark answer is built out of figures,
        // so a run that touched an out-of-scope company is an out-of-scope figure.
        foreach ([[$this->companyId], [$this->companyId, $this->otherCompanyId]] as $index => $companies) {
            $run = AiBenchmarkRun::query()->create([
                'batch_key' => (string) Str::uuid(),
                'ai_model_id' => $model->id,
                'model_identifier' => 'local/small',
                'provider_key' => 'local',
                'provider_is_local' => true,
                'corpus_version' => '1',
                'categories' => ['figures'],
                'company_ids' => $companies,
                'currency' => 'KWD',
                'locale' => 'en',
                'started_by_user_id' => $reader->id,
                'budget_micros' => 0,
                'spent_micros' => 1500,
                'state' => 'completed',
                'started_at' => now()->subMinutes(5),
                'finished_at' => now(),
                'cases_total' => 1,
                'cases_run' => 1,
                'cases_passed' => 1,
                'cases_failed' => 0,
                'cases_skipped' => 0,
            ]);

            AiBenchmarkCase::query()->create([
                'ai_benchmark_run_id' => $run->id,
                'case_id' => 'case-'.$index,
                'category' => 'figures',
                'lang' => 'en',
                'state' => 'passed',
                'tool_matched' => true,
                'figures_stated' => 2,
                'figures_grounded' => 2,
                'latency_ms' => 120,
                'cost_micros' => 1500,
                'ran_at' => now(),
            ]);
        }

        Sanctum::actingAs($reader);

        $rows = $this->getJson('/api/v1/reports/ai_benchmark?'.http_build_query($this->window()))
            ->assertOk()
            ->json('data.rows');

        $this->assertCount(1, $rows, 'a run that exercised a company out of scope is not readable');
        $this->assertSame('case-0', $rows[0]['case_id']);
        // 1500 millionths of a dinar, printed as the amount rather than as the storage unit.
        $this->assertSame('0.002', $rows[0]['cost']);
    }

    #[Test]
    public function a_subscription_report_says_so_when_nothing_has_been_mirrored(): void
    {
        Sanctum::actingAs($this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_SUBSCRIPTIONS],
            [$this->companyId],
        ));

        $body = $this->getJson('/api/v1/reports/subscription_revenue?'.http_build_query($this->window()))
            ->assertOk()
            ->json();

        // No subscription has been mirrored in this database, so the report is listed as
        // unanswerable with the reason rather than answering with an empty table.
        $this->assertFalse($body['meta']['available']);
        $this->assertNotNull($body['meta']['unavailable_reason']);
        $this->assertContains('subscriptions', $body['meta']['missing_requirements']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', (string) $body['meta']['unavailable_reason_ar']);
    }

    /**
     * Mirror one running subscription, the way the sync writes it: a sales order flagged as a
     * subscription, with the plan, the state and the next invoice date Odoo gave it.
     */
    private function mirrorSubscription(int $companyId, int $odooId, string $nextInvoice, string $monthly): void
    {
        $plan = SubscriptionPlan::query()->firstOrCreate(
            ['odoo_connection_id' => $this->connectionId, 'odoo_id' => 950],
            [
                'name' => 'Monthly care', 'billing_period_value' => 1, 'billing_period_unit' => 'month',
                'billing_cycle_key' => 'monthly', 'active' => true, 'synced_at' => now(),
            ],
        );

        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => $companyId,
            'name' => 'SUB/'.$odooId, 'partner_odoo_id' => 700 + $companyId,
            'commercial_partner_odoo_id' => 700 + $companyId, 'partner_name' => 'Customer '.$companyId,
            'date_order' => '2026-06-01 09:00:00', 'state' => 'sale', 'invoice_status' => 'to invoice',
            'delivery_status' => 'full', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => $monthly, 'amount_tax' => '0', 'amount_total' => $monthly,
            'is_subscription' => true, 'subscription_plan_id' => $plan->id,
            'subscription_state' => SubscriptionState::RUNNING,
            'next_invoice_date' => $nextInvoice, 'recurring_monthly' => $monthly,
            'synced_at' => now(),
        ]);
    }

    #[Test]
    public function a_renewal_coming_up_is_listed_with_the_amount_odoo_carries(): void
    {
        $this->travelTo('2026-06-10 08:00:00');

        $this->mirrorSubscription($this->companyId, 9501, '2026-06-24', '120.000');
        // The same contract shape in a company this reader does not hold.
        $this->mirrorSubscription($this->otherCompanyId, 9502, '2026-06-25', '400.000');

        Sanctum::actingAs($this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_SUBSCRIPTIONS],
            [$this->companyId],
        ));

        $body = $this->getJson('/api/v1/reports/subscription_renewals?'.http_build_query($this->window()))
            ->assertOk()
            ->json();

        $this->assertTrue($body['meta']['available'], 'a mirrored contract makes the report answerable');

        $rows = $body['data']['rows'];
        $this->assertCount(1, $rows, "the other company's renewal is not this reader's row");
        $this->assertSame('SUB/9501', $rows[0]['order_name']);
        $this->assertSame('Monthly care', $rows[0]['plan_name']);
        $this->assertSame('2026-06-24', $rows[0]['due_on']);
        $this->assertSame(14, $rows[0]['days_until']);
        $this->assertSame('120.000', $rows[0]['recurring_monthly']);
        $this->assertSame(SubscriptionState::RUNNING, $rows[0]['subscription_state']);
    }

    #[Test]
    public function the_recurring_revenue_bridge_reports_an_uncovered_window_rather_than_nought(): void
    {
        $this->mirrorSubscription($this->companyId, 9503, '2026-06-24', '120.000');

        Sanctum::actingAs($this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_SUBSCRIPTIONS],
            [$this->companyId],
        ));

        $rows = $this->getJson('/api/v1/reports/subscription_movement?'.http_build_query($this->window()))
            ->assertOk()
            ->json('data.rows');

        $this->assertNotSame([], $rows, 'the bridge prints its figures even when it cannot fill them');

        // Nothing was observed before this window, so no figure in the bridge is a number. A
        // nought here would be a fabricated history, which §17 forbids outright.
        foreach ($rows as $row) {
            $this->assertSame('unavailable', $row['state'], "{$row['figure']} claims to be measured");
            $this->assertNull($row['value'], "{$row['figure']} invented a figure from no history");
            $this->assertNotNull($row['reason'], "{$row['figure']} gives no reason for being empty");
        }

        // The six bridge amounts and the four rates, each named by a code the apps and the
        // exports translate rather than by an English sentence sitting in the cell.
        $this->assertSame(
            ['opening', 'new', 'expansion', 'contraction', 'churned', 'closing',
                'gross_revenue_retention', 'net_revenue_retention', 'revenue_churn', 'customer_churn'],
            array_column($rows, 'figure'),
        );
    }

    #[Test]
    public function the_quality_report_runs_its_checks_and_keeps_certainty_apart_from_severity(): void
    {
        Sanctum::actingAs($this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::DASHBOARD_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$this->companyId],
        ));

        $body = $this->getJson('/api/v1/reports/data_quality?'.http_build_query($this->window()))
            ->assertOk()
            ->json();

        $columns = collect($body['data']['columns'])->keyBy('id');
        $this->assertTrue($columns->has('severity'));
        $this->assertTrue($columns->has('state'), 'certainty is a column of its own, not a severity');

        // Severity and certainty are codes with a vocabulary; the finding itself is prose this
        // platform wrote, so it travels in both languages.
        $this->assertSame('quality_severity', $columns['severity']['status_set']);
        $this->assertSame('quality_certainty', $columns['state']['status_set']);
        $this->assertTrue($columns['title']['localised']);
        $this->assertTrue($columns['detail']['localised']);
        $this->assertTrue($columns['remediation']['localised']);

        // Nothing was read from the accounting system yet, and what could not be checked is in the report.
        $this->assertContains('unknown', array_column($body['data']['rows'], 'state'));

        foreach ($body['data']['rows'] as $row) {
            $this->assertContains($row['state'], ['confirmed', 'warning', 'unknown']);

            // The Arabic reaches the client. It had not: the row was cut down to the declared
            // columns and the sibling went with the cut, so every surface fell back to English.
            foreach (['title', 'detail', 'remediation'] as $prose) {
                $this->assertArrayHasKey(
                    $prose.'_ar',
                    $row,
                    "the {$prose} of a finding reaches the client in English only",
                );
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', (string) $row[$prose.'_ar']);
            }
        }
    }
}
