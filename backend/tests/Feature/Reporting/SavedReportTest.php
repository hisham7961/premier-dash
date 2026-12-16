<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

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
 * Reports somebody set up the way they want them.
 *
 * The questions here are about authority rather than arithmetic: what may be stored, what a
 * stored setup is allowed to promise, and what happens when the person running it is not
 * the person who saved it. The fixture is the same two orders the Reports Centre test uses
 * — 100.000 KWD on one company, 40.000 on the other — so a figure below is that arithmetic.
 */
final class SavedReportTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $otherCompanyId;

    private User $owner;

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
                'amount_untaxed' => $amount, 'amount_tax' => '0', 'amount_total' => $amount,
                'salesperson_name' => 'Dana', 'synced_at' => now(),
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

        $this->owner = $this->userWithEverything([$this->companyId, $this->otherCompanyId]);
    }

    /** @return array<string, mixed> */
    private function saved(array $overrides = []): array
    {
        return [
            'name' => 'Monthly product ranking',
            'report' => 'sales_by_product',
            'dimensions' => ['brand'],
            'sort' => 'revenue',
            'direction' => 'desc',
            'per_page' => 10,
            'visualisation' => 'bar',
            'range' => 'last_month',
            ...$overrides,
        ];
    }

    #[Test]
    public function a_setup_is_stored_as_configuration_and_read_back_whole(): void
    {
        Sanctum::actingAs($this->owner);

        $id = $this->postJson('/api/v1/reports/saved', $this->saved())
            ->assertCreated()
            ->json('data.id');

        $row = SavedAnalysis::query()->findOrFail($id);

        $this->assertSame(SavedAnalysis::KIND_REPORT, $row->kind);
        $this->assertSame('sales_by_product', $row->definition['report']);
        $this->assertSame(['brand'], $row->definition['dimensions']);
        $this->assertSame('bar', $row->definition['visualisation']);
        $this->assertSame('last_month', $row->definition['range']);
        // Nothing executable, and no page number: a page is where somebody had got to.
        $this->assertArrayNotHasKey('page', $row->definition);
        $this->assertArrayNotHasKey('sql', $row->definition);
    }

    #[Test]
    public function a_setup_may_only_promise_what_the_report_offers(): void
    {
        Sanctum::actingAs($this->owner);

        // Grouping a product report by warehouse: the executor would silently drop it, so a
        // saved setup must refuse it rather than store a promise it will not keep.
        $this->postJson('/api/v1/reports/saved', $this->saved(['dimensions' => ['warehouse']]))
            ->assertStatus(422)
            ->assertJsonPath('error', 'invalid_query');

        $this->postJson('/api/v1/reports/saved', $this->saved(['sort' => 'nonsense']))
            ->assertStatus(422);

        // A register of records has no chart to be drawn as.
        $this->postJson('/api/v1/reports/saved', $this->saved([
            'report' => 'sales_orders', 'dimensions' => [], 'sort' => null, 'visualisation' => 'line',
        ]))->assertStatus(422);

        $this->postJson('/api/v1/reports/saved', $this->saved(['report' => 'no_such_report', 'dimensions' => []]))
            ->assertStatus(422);
    }

    #[Test]
    public function saving_the_same_name_again_replaces_rather_than_accumulates(): void
    {
        Sanctum::actingAs($this->owner);

        $first = $this->postJson('/api/v1/reports/saved', $this->saved())->assertCreated()->json('data.id');
        $second = $this->postJson('/api/v1/reports/saved', $this->saved(['per_page' => 50]))
            ->assertCreated()->json('data.id');

        $this->assertSame($first, $second);
        $this->assertSame(1, SavedAnalysis::query()->where('kind', SavedAnalysis::KIND_REPORT)->count());
        $this->assertSame(50, SavedAnalysis::query()->findOrFail($first)->definition['per_page']);
    }

    #[Test]
    public function running_a_saved_setup_answers_with_the_engines_figures(): void
    {
        Sanctum::actingAs($this->owner);

        $id = $this->postJson('/api/v1/reports/saved', $this->saved([
            'dimensions' => ['product'], 'range' => null,
        ]))->assertCreated()->json('data.id');

        // `companies=all`: the stored setup groups by product across both companies' trade,
        // and since V3 §7 a request that names no company is answered for one of them.
        $response = $this->getJson(
            "/api/v1/reports/saved/{$id}/run?range=custom&start=2026-06-01&end=2026-06-30&companies=".ScopeSelection::ALL,
        )->assertOk();

        $this->assertSame('Olive Oil 1L', $response->json('data.rows.0.labels.product'));
        $this->assertSame('140.000', $response->json('data.rows.0.metrics.revenue.value'));
        $this->assertSame('Monthly product ranking', $response->json('meta.saved_report.name'));
        // The stored page size travels with the setup.
        $this->assertSame(10, $response->json('meta.per_page'));
    }

    #[Test]
    public function the_stored_period_applies_until_the_reader_asks_for_another(): void
    {
        Sanctum::actingAs($this->owner);

        $id = $this->postJson('/api/v1/reports/saved', $this->saved([
            'dimensions' => ['product'], 'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
        ]))->assertCreated()->json('data.id');

        $stored = $this->getJson("/api/v1/reports/saved/{$id}/run?companies=".ScopeSelection::ALL)->assertOk();
        $this->assertSame('2026-06-01', substr((string) $stored->json('meta.range.start'), 0, 10));
        $this->assertSame('140.000', $stored->json('data.totals.revenue.value'));

        // Asking for a period with nothing in it answers for that period, not for the saved
        // one: the stored dates are a preference, not a lock.
        $elsewhere = $this->getJson(
            "/api/v1/reports/saved/{$id}/run?range=custom&start=2026-01-01&end=2026-01-31&companies=".ScopeSelection::ALL,
        )->assertOk();
        $this->assertSame('2026-01-01', substr((string) $elsewhere->json('meta.range.start'), 0, 10));
    }

    #[Test]
    public function a_half_written_custom_period_is_refused(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/reports/saved', $this->saved(['range' => 'custom', 'start' => '2026-06-01']))
            ->assertStatus(422);

        $this->postJson('/api/v1/reports/saved', $this->saved([
            'range' => 'custom', 'start' => '2026-06-30', 'end' => '2026-06-01',
        ]))->assertStatus(422);
    }

    #[Test]
    public function a_shared_setup_answers_each_reader_with_their_own_access(): void
    {
        Sanctum::actingAs($this->owner);

        $id = $this->postJson('/api/v1/reports/saved', $this->saved([
            'dimensions' => ['product'], 'range' => null, 'shared' => true,
        ]))->assertCreated()->json('data.id');

        // A colleague granted one company runs the same saved setup and gets that company's
        // figures: 100.000, not the 140.000 the author sees.
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->userWith(
            ['reports.view', 'dashboard.view', 'sales.view'],
            [$this->companyId],
        ));

        $response = $this->getJson("/api/v1/reports/saved/{$id}/run?range=custom&start=2026-06-01&end=2026-06-30")
            ->assertOk();

        $this->assertSame('100.000', $response->json('data.totals.revenue.value'));
        $this->assertFalse($response->json('meta.saved_report.mine'));
    }

    #[Test]
    public function a_shared_setup_for_a_report_the_reader_may_not_run_is_not_even_listed(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/reports/saved', [
            'name' => 'Ageing', 'report' => 'receivables_ageing', 'shared' => true,
        ])->assertCreated();

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->userWith(
            ['reports.view', 'dashboard.view', 'sales.view'],
            [$this->companyId],
        ));

        // Not in the list, and not runnable: the name of a report would otherwise disclose
        // both the report and a colleague's interest in it.
        $this->assertSame([], $this->getJson('/api/v1/reports/saved')->assertOk()->json('data'));
    }

    #[Test]
    public function a_reader_may_not_run_a_shared_setup_their_role_excludes(): void
    {
        Sanctum::actingAs($this->owner);

        $id = $this->postJson('/api/v1/reports/saved', [
            'name' => 'Ageing', 'report' => 'receivables_ageing', 'shared' => true,
        ])->assertCreated()->json('data.id');

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->userWith(
            ['reports.view', 'dashboard.view', 'sales.view'],
            [$this->companyId],
        ));

        $this->getJson("/api/v1/reports/saved/{$id}/run")->assertNotFound();
    }

    #[Test]
    public function only_the_author_may_change_or_delete_a_shared_setup(): void
    {
        Sanctum::actingAs($this->owner);

        $id = $this->postJson('/api/v1/reports/saved', $this->saved(['shared' => true]))
            ->assertCreated()->json('data.id');

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->userWithEverything([$this->companyId, $this->otherCompanyId]));

        $this->putJson("/api/v1/reports/saved/{$id}", $this->saved(['name' => 'Hijacked']))->assertForbidden();
        $this->deleteJson("/api/v1/reports/saved/{$id}")->assertForbidden();
        $this->assertSame('Monthly product ranking', SavedAnalysis::query()->findOrFail($id)->name);
    }

    #[Test]
    public function somebody_elses_private_setup_does_not_exist(): void
    {
        Sanctum::actingAs($this->owner);
        $id = $this->postJson('/api/v1/reports/saved', $this->saved())->assertCreated()->json('data.id');

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $this->getJson("/api/v1/reports/saved/{$id}")->assertNotFound();
        $this->getJson("/api/v1/reports/saved/{$id}/run")->assertNotFound();
    }
}
