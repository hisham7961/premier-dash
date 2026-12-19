<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Access\Permissions;
use App\Models\ProductBrand;
use App\Models\ProductBrandMapping;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The brand editor refuses a rule it already holds — CFO/money-agg.
 *
 * This is the path a duplicate brand rule actually arrives by. `seedBrandsFromSkuPrefixes()`
 * keys `firstOrCreate` on the three columns and finds the row when nothing is racing it, and
 * nothing races it — the pass is a static method with one caller, the `premier:seed-brands`
 * console command, which no schedule and no job runs. `storeMapping()` validated the match
 * type, field, value and priority and then saved, with no uniqueness rule at either end, so an
 * owner adding the same SKU-prefix rule twice got two rows that behave as one.
 */
final class BrandMappingTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private ProductBrand $brand;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $this->companyId = $first->id;

        $this->brand = ProductBrand::query()->create([
            'slug' => 'acme',
            'name' => 'ACME',
            'is_active' => true,
        ]);
    }

    #[Test]
    public function the_same_rule_cannot_be_added_twice(): void
    {
        $this->actingAs($this->manager())
            ->postJson($this->url(), ['match_type' => 'sku_prefix', 'match_value' => 'ACME-'])
            ->assertCreated();

        $this->actingAs($this->manager())
            ->postJson($this->url(), ['match_type' => 'sku_prefix', 'match_value' => 'ACME-'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('match_value');

        self::assertSame(1, ProductBrandMapping::query()->count());
    }

    #[Test]
    public function the_same_value_under_a_different_match_type_is_a_different_rule(): void
    {
        $this->actingAs($this->manager())
            ->postJson($this->url(), ['match_type' => 'sku_prefix', 'match_value' => 'ACME-'])
            ->assertCreated();

        // Matching a name on the same text is a different rule, not a duplicate of the prefix
        // one, so the refusal must be the three columns together and not the value alone.
        $this->actingAs($this->manager())
            ->postJson($this->url(), ['match_type' => 'name_contains', 'match_value' => 'ACME-'])
            ->assertCreated();

        self::assertSame(2, ProductBrandMapping::query()->count());
    }

    #[Test]
    public function another_brand_may_hold_the_same_rule(): void
    {
        $other = ProductBrand::query()->create(['slug' => 'zenx', 'name' => 'ZENX', 'is_active' => true]);

        $this->actingAs($this->manager())
            ->postJson($this->url(), ['match_type' => 'sku_prefix', 'match_value' => 'ACME-'])
            ->assertCreated();

        // Two brands claiming the same prefix is a conflict for the matcher to resolve by
        // priority, not a row the database should refuse. Narrowing the rule to the value alone
        // would have refused this and quietly made the editor unable to express it.
        $this->actingAs($this->manager())
            ->postJson('/api/v1/admin/brands/'.$other->id.'/mappings', [
                'match_type' => 'sku_prefix',
                'match_value' => 'ACME-',
            ])
            ->assertCreated();

        self::assertSame(2, ProductBrandMapping::query()->count());
    }

    private function url(): string
    {
        return '/api/v1/admin/brands/'.$this->brand->id.'/mappings';
    }

    private function manager(): User
    {
        return $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::PRODUCTS_MANAGE_BRANDS],
            [$this->companyId],
        );
    }
}
