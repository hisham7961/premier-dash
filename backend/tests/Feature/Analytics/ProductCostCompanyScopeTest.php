<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\Permissions;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Whose cost "the cost" is.
 *
 * `standard_price` is `company_dependent=True` in Odoo — `addons/product/models/product_product.py`
 * declares it so, and `odoo/orm/fields.py` stores a company-dependent field as a jsonb map keyed by
 * company id, reading it back with `COALESCE(column->%(company_id)s, to_jsonb(fallback))` where
 * `company_id` is `env.company`, which for a multi-company API user is `allowed_company_ids[0]`.
 *
 * So one mirror row cannot hold two costs, and `products.standard_price` holds exactly one
 * company's — whichever the sync read in. The platform knows this: `product_company_costs` exists
 * for precisely this reason and `SyncRunner::syncCompanyDependentFields()` fills it. But only one
 * consumer read it. `InventoryMetrics::estimatedStockValue()` resolves
 * `COALESCE(product_company_costs.standard_price, products.standard_price)` against the company
 * whose stock it is valuing; the product endpoint and the products report read the bare column and
 * label it `cost`.
 *
 * Two consequences, and the second is the sharper one:
 *
 *  1. The owner reads one company's cost as "the product's cost" on the product screen, and a
 *     different, correctly resolved figure in the margin and valuation tiles. Two numbers for the
 *     same thing, neither saying which company it belongs to.
 *  2. A reader granted only the *second* company is served the *first* company's cost, because a
 *     shared product carries no company and the bare column carries no qualifier.
 */
final class ProductCostCompanyScopeTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $first;

    private Company $second;

    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$this->connection, $this->first, $this->second] = $this->seedCompanies();

        // A product Odoo shares between the companies of one database: company_id null, exactly as
        // `ProductMapper` mirrors it.
        $this->productId = Product::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => 7700,
            'company_id' => null,
            'name' => 'Nitrile gloves',
            'default_code' => 'GLV-1',
            'product_type' => 'consu',
            'is_storable' => true,
            'list_price' => '15.000',
            // What the main pass wrote: the first company's value, because that is the company the
            // sync user's `allowed_company_ids[0]` resolved to.
            'standard_price' => '10.000',
            'currency_code' => 'KWD',
            'active' => true,
        ])->id;

        foreach ([[$this->first, '10.000'], [$this->second, '7.500']] as [$company, $cost]) {
            DB::table('product_company_costs')->insert([
                'odoo_connection_id' => $this->connection->id,
                'product_id' => $this->productId,
                'company_id' => $company->id,
                'standard_price' => $cost,
                'currency_code' => 'KWD',
                'synced_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * The same product, read in each company's scope, costs what that company pays for it.
     */
    #[Test]
    public function the_product_endpoint_serves_the_cost_of_the_company_in_scope(): void
    {
        $reader = $this->userWith(
            [Permissions::PRODUCTS_VIEW, Permissions::PRODUCTS_VIEW_COST],
            [$this->first->id, $this->second->id],
        );

        $this->actingAs($reader)
            ->getJson('/api/v1/products/'.$this->productId.'?companies='.$this->first->id)
            ->assertOk()
            ->assertJsonPath('data.cost', '10.000000');

        $this->app['auth']->forgetGuards();

        // The half that was wrong: 10.000 here too, which is 33% above what this company pays.
        $this->actingAs($reader)
            ->getJson('/api/v1/products/'.$this->productId.'?companies='.$this->second->id)
            ->assertOk()
            ->assertJsonPath('data.cost', '7.500000');
    }

    /**
     * A reader granted one company is never served another company's cost.
     *
     * A shared product is visible to anyone who may see any company — which is right, a shared
     * contact or product is legitimately visible to both — but the *cost* on it is not shared, and
     * serving the unqualified column to a reader who holds only the second company hands them the
     * first company's figure.
     */
    #[Test]
    public function a_reader_granted_one_company_is_not_served_anothers_cost(): void
    {
        $reader = $this->userWith(
            [Permissions::PRODUCTS_VIEW, Permissions::PRODUCTS_VIEW_COST],
            [$this->second->id],
        );

        $this->actingAs($reader)
            ->getJson('/api/v1/products/'.$this->productId)
            ->assertOk()
            ->assertJsonPath('data.cost', '7.500000');
    }

    /**
     * The cost carries the company it belongs to, so a reader can tell whose it is.
     *
     * A bare `cost` with no qualifier is the thing that made the two figures above look like one
     * figure disagreeing with itself. The payload names the company now.
     */
    #[Test]
    public function the_cost_names_the_company_it_was_resolved_for(): void
    {
        $reader = $this->userWith(
            [Permissions::PRODUCTS_VIEW, Permissions::PRODUCTS_VIEW_COST],
            [$this->first->id, $this->second->id],
        );

        $response = $this->actingAs($reader)
            ->getJson('/api/v1/products/'.$this->productId.'?companies='.$this->second->id)
            ->assertOk();

        $response->assertJsonPath('data.cost_company_id', $this->second->id);
        $response->assertJsonPath('data.cost_company', 'Second Company');
    }

    /**
     * A reader with no cost permission still sees no cost, and no company qualifier either.
     */
    #[Test]
    public function a_reader_without_the_cost_permission_sees_neither_the_cost_nor_its_company(): void
    {
        $reader = $this->userWith([Permissions::PRODUCTS_VIEW], [$this->first->id, $this->second->id]);

        $response = $this->actingAs($reader)
            ->getJson('/api/v1/products/'.$this->productId)
            ->assertOk();

        $response->assertJsonMissingPath('data.cost');
        $response->assertJsonMissingPath('data.cost_company_id');
        $response->assertJsonMissingPath('data.cost_company');
    }

    /**
     * Across companies whose costs differ there is no "the cost", and none is served.
     *
     * The alternative is picking one and labelling it `cost`, which is what the bare column did.
     * An average would be worse: the mean of two companies' costs is not the cost of anything, and
     * it would read as a figure rather than as a refusal.
     */
    #[Test]
    public function a_scope_spanning_companies_that_disagree_withholds_the_cost_and_names_both(): void
    {
        $reader = $this->userWith(
            [
                Permissions::PRODUCTS_VIEW,
                Permissions::PRODUCTS_VIEW_COST,
                Permissions::REPORTS_VIEW_COMBINED,
            ],
            [$this->first->id, $this->second->id],
        );

        $response = $this->actingAs($reader)
            ->getJson($this->acrossCompanies('/api/v1/products/'.$this->productId))
            ->assertOk();

        $response->assertJsonPath('data.cost', null);
        $response->assertJsonPath('data.cost_unavailable_reason', 'differs_by_company');

        $byCompany = collect($response->json('data.cost_by_company'))
            ->pluck('cost', 'company_id')
            ->all();

        self::assertSame('10.000000', $byCompany[$this->first->id]);
        self::assertSame('7.500000', $byCompany[$this->second->id]);
    }

    /**
     * Companies that agree give one figure, not a refusal.
     *
     * The control for the case above: `differs_by_company` has to mean they differ, not that the
     * scope is wide.
     */
    #[Test]
    public function a_scope_spanning_companies_that_agree_serves_the_one_figure(): void
    {
        DB::table('product_company_costs')
            ->where('product_id', $this->productId)
            ->where('company_id', $this->second->id)
            ->update(['standard_price' => '10.000']);

        $reader = $this->userWith(
            [
                Permissions::PRODUCTS_VIEW,
                Permissions::PRODUCTS_VIEW_COST,
                Permissions::REPORTS_VIEW_COMBINED,
            ],
            [$this->first->id, $this->second->id],
        );

        $this->actingAs($reader)
            ->getJson($this->acrossCompanies('/api/v1/products/'.$this->productId))
            ->assertOk()
            ->assertJsonPath('data.cost', '10.000000')
            ->assertJsonPath('data.cost_unavailable_reason', null);
    }

    /**
     * The products REPORT resolves the cost for the company in scope, as the endpoint does.
     *
     * This is the half that was still reading `products.standard_price` bare: the Reports Centre
     * and every export of the product catalogue served the first company's figure to a reader
     * scoped to the second. The two surfaces are documented to agree and now do.
     */
    #[Test]
    public function the_products_report_serves_the_cost_of_the_company_in_scope(): void
    {
        $reader = $this->userWith(
            [
                Permissions::REPORTS_VIEW,
                Permissions::PRODUCTS_VIEW,
                Permissions::PRODUCTS_VIEW_COST,
            ],
            [$this->first->id, $this->second->id],
        );

        $this->actingAs($reader)
            ->getJson('/api/v1/reports/products?companies='.$this->first->id)
            ->assertOk()
            ->assertJsonPath('data.rows.0.cost', '10.000')
            ->assertJsonPath('data.rows.0.cost_company', 'First Company');

        $this->app['auth']->forgetGuards();

        $this->actingAs($reader)
            ->getJson('/api/v1/reports/products?companies='.$this->second->id)
            ->assertOk()
            ->assertJsonPath('data.rows.0.cost', '7.500')
            ->assertJsonPath('data.rows.0.cost_company', 'Second Company');
    }

    /**
     * A reader granted one company is never served another company's cost in the report either.
     */
    #[Test]
    public function the_products_report_does_not_serve_a_reader_anothers_cost(): void
    {
        $reader = $this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::PRODUCTS_VIEW, Permissions::PRODUCTS_VIEW_COST],
            [$this->second->id],
        );

        $this->actingAs($reader)
            ->getJson('/api/v1/reports/products')
            ->assertOk()
            ->assertJsonPath('data.rows.0.cost', '7.500')
            ->assertJsonPath('data.rows.0.cost_company', 'Second Company');
    }

    /**
     * Across companies that disagree the report withholds the figure, as the endpoint does.
     *
     * A report row has no room for the per-company breakdown the endpoint returns, so the row
     * states the absence instead: no cost and no company. Picking one and labelling it `cost` is
     * the defect, and a row carrying a company name with no figure beside it would be worse than
     * either.
     */
    #[Test]
    public function the_products_report_withholds_a_cost_the_scope_does_not_agree_on(): void
    {
        $reader = $this->userWith(
            [
                Permissions::REPORTS_VIEW,
                Permissions::PRODUCTS_VIEW,
                Permissions::PRODUCTS_VIEW_COST,
                Permissions::REPORTS_VIEW_COMBINED,
            ],
            [$this->first->id, $this->second->id],
        );

        $this->actingAs($reader)
            ->getJson($this->acrossCompanies('/api/v1/reports/products'))
            ->assertOk()
            ->assertJsonPath('data.rows.0.cost', null)
            ->assertJsonPath('data.rows.0.cost_company', null);
    }

    /**
     * Companies that agree give the report one figure, not a refusal.
     *
     * The control for the case above, and the reason the query counts distinct costs rather than
     * counting companies: `differs_by_company` has to mean they differ, not that the scope is wide.
     */
    #[Test]
    public function the_products_report_serves_one_figure_where_the_scope_agrees(): void
    {
        DB::table('product_company_costs')
            ->where('product_id', $this->productId)
            ->where('company_id', $this->second->id)
            ->update(['standard_price' => '10.000']);

        $reader = $this->userWith(
            [
                Permissions::REPORTS_VIEW,
                Permissions::PRODUCTS_VIEW,
                Permissions::PRODUCTS_VIEW_COST,
                Permissions::REPORTS_VIEW_COMBINED,
            ],
            [$this->first->id, $this->second->id],
        );

        $this->actingAs($reader)
            ->getJson($this->acrossCompanies('/api/v1/reports/products'))
            ->assertOk()
            ->assertJsonPath('data.rows.0.cost', '10.000')
            ->assertJsonPath('data.rows.0.cost_company', 'First Company');
    }

    /**
     * A reader without the cost permission sees neither column in the report.
     *
     * The qualifier is gated with the figure it qualifies: a reader told which company's cost is
     * being withheld has been told that a per-company cost exists.
     */
    #[Test]
    public function the_products_report_drops_the_cost_company_with_the_cost(): void
    {
        $reader = $this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::PRODUCTS_VIEW],
            [$this->first->id],
        );

        $response = $this->actingAs($reader)
            ->getJson('/api/v1/reports/products')
            ->assertOk();

        $ids = array_column((array) $response->json('data.columns'), 'id');

        self::assertNotContains('cost', $ids);
        self::assertNotContains('cost_company', $ids);
        self::assertArrayNotHasKey('cost', (array) $response->json('data.rows.0'));
        self::assertArrayNotHasKey('cost_company', (array) $response->json('data.rows.0'));
    }

    /**
     * With no per-company row the bare column is still the answer, which is the single-company
     * case and the state before the per-company pass has run.
     */
    #[Test]
    public function the_bare_column_is_still_the_fallback_where_no_per_company_cost_exists(): void
    {
        DB::table('product_company_costs')->where('product_id', $this->productId)->delete();

        $reader = $this->userWith(
            [Permissions::PRODUCTS_VIEW, Permissions::PRODUCTS_VIEW_COST],
            [$this->first->id, $this->second->id],
        );

        $this->actingAs($reader)
            ->getJson('/api/v1/products/'.$this->productId.'?companies='.$this->second->id)
            ->assertOk()
            ->assertJsonPath('data.cost', '10.000000');
    }
}
