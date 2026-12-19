<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\CompanyContext;
use App\Models\ProductCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A budget subject can only name a category from an Odoo account the reader holds.
 *
 * `product_categories` has no `company_id` — Odoo keeps a category once per database and
 * attributes it to no company — so `CompanyScope` had nothing to match on and the model carried no
 * scope at all. Every `ProductCategory::query()` in the application therefore returned every
 * connected account's categories to every caller.
 *
 * The visible consequence was the budget subject picker: a reader granted one company in one Odoo
 * account was served the names and ids of every product category in the owner's *other* Odoo
 * account, and was then permitted to write one of those onto a budget row in the account they do
 * hold, where it was rendered back to them thereafter. On the default path, because
 * `CompanyContext::resolve()` with no requested ids scopes to every company the reader may see.
 *
 * `ConnectionScope` closes it at the model, which closes every caller at once — the catalogue, the
 * existence check behind a create, and the label a stored row renders with.
 */
final class CategoryCatalogueIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
    }

    #[Test]
    public function the_budget_subject_catalogue_names_only_categories_from_an_account_the_reader_holds(): void
    {
        [$alpha, $alphaFirst, , $beta] = $this->seedTwoConnections();

        ProductCategory::query()->withoutConnectionScope()->create([
            'odoo_connection_id' => $alpha->id, 'odoo_id' => 7,
            'name' => 'Alpha Consumables', 'complete_name' => 'All / Alpha Consumables',
            'active' => true, 'synced_at' => now(),
        ]);
        $betaCategory = ProductCategory::query()->withoutConnectionScope()->create([
            'odoo_connection_id' => $beta->id, 'odoo_id' => 7,
            'name' => 'Beta Spare Parts', 'complete_name' => 'All / Beta Spare Parts',
            'active' => true, 'synced_at' => now(),
        ]);

        Sanctum::actingAs($this->userWithEverything([$alphaFirst->id]));

        $body = $this->getJson('/api/v1/budgets/measures')->assertOk()->json();

        $labels = $this->categoryLabels($body);

        self::assertContains('All / Alpha Consumables', $labels);
        self::assertNotContains(
            'All / Beta Spare Parts',
            $labels,
            'The catalogue named a category from an Odoo account the reader holds no company in.',
        );

        self::assertNotContains(
            (string) $betaCategory->id,
            $this->categoryKeys($body),
            'The catalogue offered the id of another account\'s category as a budget subject key.',
        );
    }

    #[Test]
    public function a_category_from_another_account_is_not_resolvable_as_a_budget_subject(): void
    {
        [$alpha, $alphaFirst, , $beta] = $this->seedTwoConnections();

        ProductCategory::query()->withoutConnectionScope()->create([
            'odoo_connection_id' => $alpha->id, 'odoo_id' => 7,
            'name' => 'Alpha Consumables', 'complete_name' => 'All / Alpha Consumables',
            'active' => true, 'synced_at' => now(),
        ]);
        $betaCategory = ProductCategory::query()->withoutConnectionScope()->create([
            'odoo_connection_id' => $beta->id, 'odoo_id' => 7,
            'name' => 'Beta Spare Parts', 'complete_name' => 'All / Beta Spare Parts',
            'active' => true, 'synced_at' => now(),
        ]);

        $reader = $this->userWithEverything([$alphaFirst->id]);
        Sanctum::actingAs($reader);
        app(CompanyContext::class)->resolve($reader, [$alphaFirst->id]);

        // The model is the boundary, so every caller inherits it: the row exists, and this reader
        // cannot see it.
        self::assertNull(ProductCategory::query()->find($betaCategory->id));
        self::assertNotNull(ProductCategory::query()->withoutConnectionScope()->find($betaCategory->id));
    }

    #[Test]
    public function the_sync_engine_still_writes_and_reads_across_accounts(): void
    {
        // The escape hatch has to work, or a sync of the second account would see none of its own
        // rows. This is the counterweight to the two assertions above.
        [$alpha, , , $beta] = $this->seedTwoConnections();

        foreach ([$alpha->id, $beta->id] as $connectionId) {
            ProductCategory::query()->withoutConnectionScope()->create([
                'odoo_connection_id' => $connectionId, 'odoo_id' => 7,
                'name' => 'Category '.$connectionId, 'complete_name' => 'All / Category '.$connectionId,
                'active' => true, 'synced_at' => now(),
            ]);
        }

        self::assertSame(2, ProductCategory::query()->withoutConnectionScope()->count());
    }

    /** @param  array<string, mixed>  $body */
    private function categoryLabels(array $body): array
    {
        return array_column($this->categoryMembers($body), 'label');
    }

    /** @param  array<string, mixed>  $body */
    private function categoryKeys(array $body): array
    {
        return array_map(strval(...), array_column($this->categoryMembers($body), 'key'));
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<array<string, mixed>>
     */
    private function categoryMembers(array $body): array
    {
        $found = [];

        array_walk_recursive($body, static function ($value, $key) use (&$found): void {
            // walk_recursive flattens, so collect by finding the member arrays instead.
        });

        $scan = static function ($node) use (&$scan, &$found): void {
            if (! is_array($node)) {
                return;
            }

            if (isset($node['key']) && isset($node['label']) && is_scalar($node['key'])) {
                $found[] = $node;
            }

            foreach ($node as $child) {
                $scan($child);
            }
        };

        $scan($body['data'] ?? $body);

        return $found;
    }
}
