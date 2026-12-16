<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\ScopeSelection;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SavedAnalysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The Statistics Centre, the Data Explorer and saved questions, over HTTP.
 *
 * Two companies, one product, one order each: Kuwait 100.000 KWD and the Emirates 40.000 KWD,
 * both on 2026-06-05, 20 units apiece at 5.000 with a recorded cost of 3.000. So revenue across
 * both is 140.000, profit is 140.000 − 120.000 = 20.000, and Kuwait alone is 100.000.
 */
final class StatisticsApiTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $otherCompanyId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $brand = ProductBrand::query()->create([
            'name' => 'Olive House', 'name_ar' => 'بيت الزيتون', 'slug' => 'olive-house',
            'is_active' => true, 'sort_order' => 1,
        ])->id;

        $product = Product::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 801, 'company_id' => null,
            'name' => 'Olive Oil 1L', 'default_code' => 'OIL-1L', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'product_brand_id' => $brand,
            'list_price' => '5.000', 'standard_price' => '3.000', 'currency_code' => 'KWD',
            'active' => true, 'synced_at' => now(),
        ]);

        foreach ([[$this->companyId, 8001, '100.000', '20'], [$this->otherCompanyId, 8002, '40.000', '8']] as [$companyId, $odooId, $amount, $qty]) {
            $order = SalesOrder::query()->create([
                'odoo_connection_id' => $connection->id, 'odoo_id' => $odooId, 'company_id' => $companyId,
                'name' => 'SO/'.$odooId, 'partner_odoo_id' => 900 + $companyId,
                'commercial_partner_odoo_id' => 900 + $companyId, 'partner_name' => 'Customer '.$companyId,
                'date_order' => '2026-06-05 10:00:00', 'state' => 'sale', 'invoice_status' => 'to invoice',
                'delivery_status' => 'full', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
                'amount_untaxed' => $amount, 'amount_tax' => '0', 'amount_total' => $amount, 'synced_at' => now(),
            ]);

            SalesOrderItem::query()->create([
                'odoo_connection_id' => $connection->id, 'odoo_id' => $odooId * 10,
                'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id, 'company_id' => $companyId,
                'product_id' => $product->id, 'product_odoo_id' => $product->odoo_id,
                'product_brand_id' => $brand, 'name' => $product->name,
                'product_uom_qty' => $qty, 'qty_delivered' => $qty, 'qty_invoiced' => '0',
                'price_unit' => '5.000', 'discount' => '0', 'price_subtotal' => $amount,
                'price_total' => $amount, 'price_tax' => '0', 'purchase_price' => '3.000',
                'currency_code' => 'KWD', 'sequence' => 10, 'order_date' => $order->date_order, 'synced_at' => now(),
            ]);
        }

        $this->user = $this->userWithEverything([$this->companyId, $this->otherCompanyId]);
    }

    /** The period the fixture sits in. */
    private function june(): array
    {
        return ['range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30'];
    }

    /**
     * June, across every company the reader may see.
     *
     * The panels that group BY company are asking about more than one of them, and since
     * V3 §7 a request that does not say lands on a single company. `all` resolves per reader,
     * so a colleague granted one company still gets their own answer — it widens nothing.
     */
    private function juneAcrossCompanies(): array
    {
        return [...$this->june(), 'companies' => ScopeSelection::ALL];
    }

    // ── The workspace ────────────────────────────────────────────────────────────────

    #[Test]
    public function the_workspace_lists_sections_each_holding_panels(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->getJson('/api/v1/statistics?'.http_build_query($this->june()))->assertOk();

        $sections = $response->json('data');
        self::assertNotEmpty($sections);

        foreach ($sections as $section) {
            self::assertNotEmpty($section['label_ar'], "Section {$section['id']} has no Arabic label.");
            self::assertNotEmpty($section['panels'], "Section {$section['id']} is listed with no panels.");

            foreach ($section['panels'] as $panel) {
                self::assertSame($section['id'], $panel['section']);
                self::assertNotEmpty($panel['label_ar']);
                self::assertNotEmpty($panel['metrics']);
            }
        }

        self::assertSame($response->json('meta.of'), $response->json('meta.total_panels'));
    }

    #[Test]
    public function a_reader_who_cannot_see_profit_is_not_offered_the_profit_panels(): void
    {
        Sanctum::actingAs($this->userWith(['dashboard.view', 'sales.view'], [$this->companyId]));

        $response = $this->getJson('/api/v1/statistics?'.http_build_query($this->june()))->assertOk();

        $ids = [];

        foreach ($response->json('data') as $section) {
            foreach ($section['panels'] as $panel) {
                $ids[] = $panel['id'];
            }
        }

        self::assertContains('company_trend', $ids, 'Revenue over time needs nothing but the dashboard permission.');
        self::assertNotContains('product_profitability', $ids, 'Profitability asks for gross profit, which this reader may not see.');
        self::assertLessThan($response->json('meta.of'), $response->json('meta.total_panels'));
    }

    #[Test]
    public function the_workspace_reports_how_far_back_the_data_reaches(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->getJson('/api/v1/statistics?'.http_build_query($this->june()))->assertOk();

        self::assertSame('2026-06-05', $response->json('meta.coverage.earliest'));
        self::assertSame('2026-06-05', $response->json('meta.coverage.latest'));
        self::assertSame('2026-06-05', $response->json('meta.coverage.full_range.start'));
    }

    // ── Running a panel ──────────────────────────────────────────────────────────────

    #[Test]
    public function a_panel_answers_with_the_question_it_actually_ran(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->getJson(
            '/api/v1/statistics/panels/company_comparison?'.http_build_query($this->juneAcrossCompanies()),
        )->assertOk();

        self::assertSame('140.000', $response->json('data.totals.revenue.value'));
        self::assertSame('KWD', $response->json('data.totals.revenue.currency'));
        self::assertCount(2, $response->json('data.rows'), 'One row per company.');

        $definition = $response->json('meta.definition');
        self::assertSame(['company'], $definition['dimensions']);
        self::assertContains('revenue', $definition['metrics']);
        self::assertSame('bar', $definition['visualisation'], 'The panel declares how it is drawn.');
        self::assertSame('2026-06-01', $definition['start']);
    }

    #[Test]
    public function an_automatic_grain_follows_the_period_the_reader_chose(): void
    {
        Sanctum::actingAs($this->user);

        $month = $this->getJson('/api/v1/statistics/panels/company_trend?'.http_build_query($this->june()))->assertOk();
        self::assertSame('day', $month->json('meta.definition.grain'), 'A single month is bucketed by day.');
        self::assertCount(30, $month->json('data.rows'), 'June has thirty days and every one is on the axis.');

        $year = $this->getJson('/api/v1/statistics/panels/company_trend?'.http_build_query([
            'range' => 'custom', 'start' => '2026-01-01', 'end' => '2026-12-31',
        ]))->assertOk();
        self::assertSame('month', $year->json('meta.definition.grain'), 'A whole year is bucketed by month.');
        self::assertCount(12, $year->json('data.rows'));
    }

    #[Test]
    public function a_reader_can_override_the_panels_grain(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->getJson('/api/v1/statistics/panels/company_trend?'.http_build_query([
            ...$this->june(), 'grain' => 'week',
        ]))->assertOk();

        self::assertSame('week', $response->json('meta.definition.grain'));
        self::assertLessThan(10, count($response->json('data.rows')));
    }

    #[Test]
    public function a_balance_panel_is_not_plotted_over_time(): void
    {
        Sanctum::actingAs($this->user);

        // `outstanding_balance` is semi-additive: summing it across days would count the same
        // unpaid invoice once a day. Asking for a grain has to be refused, not quietly obeyed.
        $this->getJson('/api/v1/statistics/panels/outstanding_position?'.http_build_query([
            ...$this->june(), 'grain' => 'day',
        ]))->assertStatus(422)->assertJsonPath('error', 'invalid_query');
    }

    #[Test]
    public function an_unknown_panel_is_refused_by_name(): void
    {
        Sanctum::actingAs($this->user);

        $this->getJson('/api/v1/statistics/panels/revenue_by_zodiac_sign?'.http_build_query($this->june()))
            ->assertStatus(422)
            ->assertJsonPath('error', 'invalid_query')
            ->assertJsonPath('errors.panel.0', "There is no statistics panel called 'revenue_by_zodiac_sign'.");
    }

    #[Test]
    public function a_company_the_reader_cannot_see_narrows_the_panel_rather_than_widening_it(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->getJson('/api/v1/statistics/panels/company_comparison?'.http_build_query([
            ...$this->june(), 'companies' => [$this->companyId, $this->otherCompanyId],
        ]))->assertOk();

        self::assertSame('100.000', $response->json('data.totals.revenue.value'));
        self::assertSame([$this->companyId], $response->json('meta.companies'));
    }

    // ── The Data Explorer ────────────────────────────────────────────────────────────

    #[Test]
    public function an_ad_hoc_question_gives_the_same_answer_as_the_panel_it_came_from(): void
    {
        Sanctum::actingAs($this->user);

        $panel = $this->getJson('/api/v1/statistics/panels/company_comparison?'.http_build_query($this->june()))->assertOk();

        $explored = $this->postJson('/api/v1/statistics/explore', [
            ...$this->june(),
            'definition' => $panel->json('meta.definition'),
        ])->assertOk();

        self::assertSame(
            $panel->json('data.totals.revenue.value'),
            $explored->json('data.totals.revenue.value'),
            'The explorer and the panel are the same engine, so they cannot disagree.',
        );
        self::assertSame($panel->json('data.rows'), $explored->json('data.rows'));
    }

    #[Test]
    public function an_exploration_cannot_smuggle_sql_through_a_metric_name(): void
    {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/statistics/explore', [
            ...$this->june(),
            'definition' => ['metrics' => ['revenue); drop table sales_orders; --'], 'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30'],
        ])->assertStatus(422)->assertJsonPath('error', 'invalid_query');

        self::assertDatabaseCount('sales_orders', 2);
    }

    #[Test]
    public function an_exploration_asking_for_a_metric_the_reader_cannot_see_is_refused(): void
    {
        Sanctum::actingAs($this->userWith(['dashboard.view', 'sales.view'], [$this->companyId]));

        $this->postJson('/api/v1/statistics/explore', [
            ...$this->june(),
            'definition' => ['metrics' => ['gross_profit'], 'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30'],
        ])->assertStatus(403)->assertJsonPath('error', 'forbidden');
    }

    // ── Saved questions ──────────────────────────────────────────────────────────────

    #[Test]
    public function a_saved_question_comes_back_with_the_same_answer_when_it_is_run(): void
    {
        Sanctum::actingAs($this->user);

        $saved = $this->postJson('/api/v1/saved-analyses', [
            'name' => 'Revenue by company',
            'description' => 'What each company brought in.',
            'definition' => [
                'metrics' => ['revenue', 'order_count'],
                'dimensions' => ['company'],
                'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
                'visualisation' => 'bar',
            ],
        ])->assertCreated();

        $id = $saved->json('data.id');
        self::assertTrue($saved->json('data.mine'));
        self::assertFalse($saved->json('data.shared'));
        self::assertSame(1, $saved->json('data.definition_version'));

        $run = $this->getJson($this->acrossCompanies("/api/v1/saved-analyses/{$id}/run"))->assertOk();

        self::assertSame('140.000', $run->json('data.totals.revenue.value'));
        self::assertCount(2, $run->json('data.rows'));
        self::assertNotNull($run->json('meta.saved_analysis.last_run_at'), 'Running one records that it was run.');
    }

    #[Test]
    public function saving_the_same_name_twice_replaces_rather_than_duplicates(): void
    {
        Sanctum::actingAs($this->user);

        $payload = [
            'name' => 'My view',
            'definition' => ['metrics' => ['revenue'], 'range' => 'last_30_days'],
        ];

        $first = $this->postJson('/api/v1/saved-analyses', $payload)->assertCreated();
        $second = $this->postJson('/api/v1/saved-analyses', [
            ...$payload,
            'definition' => ['metrics' => ['revenue', 'order_count'], 'range' => 'last_30_days'],
        ])->assertCreated();

        self::assertSame($first->json('data.id'), $second->json('data.id'));
        self::assertSame(['revenue', 'order_count'], $second->json('data.definition.metrics'));
        self::assertDatabaseCount('saved_analyses', 1);
    }

    #[Test]
    public function a_question_that_cannot_be_answered_is_not_saved(): void
    {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/saved-analyses', [
            'name' => 'Nonsense',
            'definition' => ['metrics' => ['revenue_in_doubloons'], 'range' => 'last_30_days'],
        ])->assertStatus(422)->assertJsonPath('error', 'invalid_query');

        $this->postJson('/api/v1/saved-analyses', [
            'name' => 'Empty',
            'definition' => ['metrics' => [], 'range' => 'last_30_days'],
        ])->assertStatus(422)->assertJsonPath('errors.metrics.0', 'An analysis needs at least one figure to show.');

        self::assertDatabaseCount('saved_analyses', 0);
    }

    #[Test]
    public function a_shared_question_answers_each_reader_within_their_own_access(): void
    {
        Sanctum::actingAs($this->user);

        $saved = $this->postJson('/api/v1/saved-analyses', [
            'name' => 'Both companies',
            'shared' => true,
            'definition' => [
                'metrics' => ['revenue'],
                'dimensions' => ['company'],
                'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
            ],
        ])->assertCreated();

        $id = $saved->json('data.id');

        // The author sees both companies.
        self::assertSame(
            '140.000',
            $this->getJson($this->acrossCompanies("/api/v1/saved-analyses/{$id}/run"))->assertOk()
                ->json('data.totals.revenue.value'),
        );

        // A colleague granted one company runs the same saved question and gets their own
        // answer. Same URL, same `all`, a different scope resolved behind it: a shared
        // analysis is a question, not a grant.
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $run = $this->getJson($this->acrossCompanies("/api/v1/saved-analyses/{$id}/run"))->assertOk();

        self::assertSame('100.000', $run->json('data.totals.revenue.value'), 'Sharing shares the question, not the data behind it.');
        self::assertCount(1, $run->json('data.rows'));
        self::assertFalse($run->json('meta.saved_analysis.mine'));
    }

    #[Test]
    public function a_shared_question_still_refuses_a_metric_the_reader_may_not_see(): void
    {
        Sanctum::actingAs($this->user);

        $id = $this->postJson('/api/v1/saved-analyses', [
            'name' => 'Profit by company',
            'shared' => true,
            'definition' => ['metrics' => ['gross_profit'], 'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30'],
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->userWith(['dashboard.view', 'sales.view'], [$this->companyId]));

        $this->getJson("/api/v1/saved-analyses/{$id}/run")
            ->assertStatus(403)
            ->assertJsonPath('error', 'forbidden');
    }

    #[Test]
    public function a_private_question_is_invisible_to_everybody_else(): void
    {
        Sanctum::actingAs($this->user);

        $id = $this->postJson('/api/v1/saved-analyses', [
            'name' => 'Mine alone',
            'definition' => ['metrics' => ['revenue'], 'range' => 'last_30_days'],
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->userWithEverything([$this->companyId, $this->otherCompanyId]));

        $this->getJson("/api/v1/saved-analyses/{$id}")->assertNotFound();
        $this->getJson("/api/v1/saved-analyses/{$id}/run")->assertNotFound();
        $this->deleteJson("/api/v1/saved-analyses/{$id}")->assertNotFound();
        self::assertEmpty($this->getJson('/api/v1/saved-analyses')->assertOk()->json('data'));
    }

    #[Test]
    public function only_the_author_may_change_a_shared_question(): void
    {
        Sanctum::actingAs($this->user);

        $id = $this->postJson('/api/v1/saved-analyses', [
            'name' => 'Shared view',
            'shared' => true,
            'definition' => ['metrics' => ['revenue'], 'range' => 'last_30_days'],
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $this->getJson("/api/v1/saved-analyses/{$id}")->assertOk();

        $this->putJson("/api/v1/saved-analyses/{$id}", [
            'name' => 'Hijacked',
            'definition' => ['metrics' => ['revenue'], 'range' => 'last_30_days'],
        ])->assertStatus(403);

        $this->deleteJson("/api/v1/saved-analyses/{$id}")->assertStatus(403);

        self::assertSame('Shared view', SavedAnalysis::query()->findOrFail($id)->name);
    }

    #[Test]
    public function a_question_saved_by_a_newer_version_is_refused_rather_than_misread(): void
    {
        Sanctum::actingAs($this->user);

        $id = $this->postJson('/api/v1/saved-analyses', [
            'name' => 'From the future',
            'definition' => ['metrics' => ['revenue'], 'range' => 'last_30_days'],
        ])->assertCreated()->json('data.id');

        SavedAnalysis::query()->whereKey($id)->update(['definition_version' => SavedAnalysis::DEFINITION_VERSION + 1]);

        $this->getJson("/api/v1/saved-analyses/{$id}/run")
            ->assertStatus(422)
            ->assertJsonPath('errors.definition.0', 'This analysis was saved by a newer version of Premier than the one answering you.');
    }

    #[Test]
    public function reopening_a_saved_question_over_a_different_period_does_not_resave_it(): void
    {
        Sanctum::actingAs($this->user);

        $id = $this->postJson('/api/v1/saved-analyses', [
            'name' => 'June revenue',
            'definition' => ['metrics' => ['revenue'], 'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30'],
        ])->assertCreated()->json('data.id');

        $elsewhere = $this->getJson("/api/v1/saved-analyses/{$id}/run?".http_build_query([
            'range' => 'custom', 'start' => '2026-07-01', 'end' => '2026-07-31',
        ]))->assertOk();

        self::assertSame('0.000', $elsewhere->json('data.totals.revenue.value'), 'July has no trade in this fixture.');
        self::assertSame('2026-06-01', $elsewhere->json('meta.saved_analysis.definition.start'), 'The stored question is unchanged.');
    }

    #[Test]
    public function the_statistics_endpoints_refuse_an_unauthenticated_caller(): void
    {
        $this->getJson('/api/v1/statistics')->assertUnauthorized();
        $this->getJson('/api/v1/statistics/panels/company_trend')->assertUnauthorized();
        $this->getJson('/api/v1/saved-analyses')->assertUnauthorized();
    }
}
