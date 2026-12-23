<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\SyncRunner;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\Product;
use App\Models\ProductBrand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TableOdooProvider;
use Tests\TestCase;

/**
 * A line says when, for whom and of which brand it is as its order and its product say it now, and only
 * what is for goods or a service is a line of a purchase.
 */
final class LinesFollowTheirDocumentTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $account;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [$connection, $this->company] = $this->seedCompanies();
        $this->account = $this->readyToSynchronise($connection);
    }

    #[Test]
    public function a_purchase_moved_to_another_month_moves_with_its_lines(): void
    {
        $this->product($this->account, 905);
        $before = $this->purchase('2026-03-01 08:00:00', [$this->line(500)]);

        foreach (['purchase_orders', 'purchase_order_lines'] as $step) {
            self::assertSame('succeeded', (new SyncRunner($this->account, $before))->run($step, 'initial')->status);
        }

        // Somebody corrects the date of the order. Odoo writes the order and leaves the line as it was.
        $this->travel(1)->hours();
        $after = $this->purchase('2026-05-10 08:00:00', [$this->line(500)]);

        foreach (['purchase_orders', 'purchase_order_lines'] as $step) {
            (new SyncRunner($this->account->refresh(), $after))->run($step, 'incremental');
        }
        (new PostSyncPasses($this->account))->runAll();

        self::assertStringStartsWith('2026-05-10', (string) DB::table('purchase_orders')->value('date_order'));
        self::assertStringStartsWith('2026-05-10', (string) DB::table('purchase_order_items')->value('order_date'), 'The cost by product stays in March and the total of orders is in May.');
    }

    #[Test]
    public function a_heading_on_a_purchase_is_no_line_of_goods(): void
    {
        $this->product($this->account, 905);
        $odoo = $this->purchase('2026-03-01 08:00:00', [
            $this->line(500),
            $this->line(501, ['product_id' => false, 'name' => 'Accessories', 'product_qty' => 0.0, 'price_unit' => 0.0, 'price_subtotal' => 0.0, 'price_total' => 0.0, 'display_type' => 'line_section']),
            $this->line(502, ['product_id' => false, 'name' => 'To the back door', 'product_qty' => 0.0, 'price_unit' => 0.0, 'price_subtotal' => 0.0, 'price_total' => 0.0, 'display_type' => 'line_note']),
        ]);

        foreach (['purchase_orders', 'purchase_order_lines'] as $step) {
            (new SyncRunner($this->account, $odoo))->run($step, 'initial');
        }

        $user = $this->userWithEverything([$this->company->id]);
        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->company->id]),
            DateRange::of('2026-03-01', '2026-03-31'), 'KWD');
        $read = static fn () => app(QueryEngine::class)->run(AnalyticsQuery::fromArray(['metrics' => ['purchase_line_count']], $user, $context->range), $context);
        $count = $read();

        $said = '1';
        self::assertSame($said, (string) $count->totals['purchase_line_count']->value, 'One product was bought.');

        // The same lines as they stand where they were read before Odoo was asked what they are.
        DB::table('purchase_order_items')->update(['display_type' => null]);
        $count = $read();
        self::assertSame($said, (string) $count->totals['purchase_line_count']->value);
    }

    #[Test]
    public function a_brand_given_by_hand_reaches_the_sales_of_the_product(): void
    {
        $brand = ProductBrand::query()->create(['name' => 'Aster', 'slug' => 'aster', 'is_active' => true]);
        $product = $this->product($this->account, 905);
        $this->sold($product);

        $this->actingAs($this->userWithEverything([$this->company->id]));
        $this->postJson("/api/v1/admin/brands/{$brand->id}/products", ['product_ids' => [$product->id]])->assertOk();
        self::assertSame($brand->id, DB::table('sales_order_items')->value('product_brand_id'));

        // A second reading of the line leaves the brand, and one that lost it has it again after the next.
        DB::table('sales_order_items')->update(['product_brand_id' => null]);
        (new PostSyncPasses($this->account))->runAll();
        self::assertSame($brand->id, DB::table('sales_order_items')->value('product_brand_id'));
    }

    #[Test]
    public function a_second_reading_of_a_purchase_line_leaves_its_brand(): void
    {
        $brand = ProductBrand::query()->create(['name' => 'Aster', 'slug' => 'aster', 'is_active' => true]);
        $this->product($this->account, 905, ['product_brand_id' => $brand->id, 'brand_locked' => true]);
        $odoo = $this->purchase('2026-03-01 08:00:00', [$this->line(500)]);

        foreach (['purchase_orders', 'purchase_order_lines'] as $step) {
            (new SyncRunner($this->account, $odoo))->run($step, 'initial');
        }
        (new PostSyncPasses($this->account))->runAll();
        (new SyncRunner($this->account->refresh(), $odoo))->run('purchase_order_lines', 'initial');

        self::assertSame($brand->id, DB::table('purchase_order_items')->value('product_brand_id'));
    }

    /** @param array<string, mixed> $more */
    private function product(OdooConnection $account, int $odooId, array $more = []): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $account->id, 'odoo_id' => $odooId, 'name' => "Product {$odooId}", 'product_type' => 'consu',
            'is_storable' => true, 'currency_code' => 'KWD', 'synced_at' => now(), ...$more,
        ]);
    }

    private function purchase(string $date, array $lines): TableOdooProvider
    {
        return new TableOdooProvider([
            'purchase.order' => [[
                'id' => 50, 'name' => 'P00050', 'company_id' => [1, 'First Company'], 'partner_id' => [700, 'Supplier'], 'state' => 'purchase',
                'date_order' => $date, 'currency_id' => [1, 'KWD'], 'amount_untaxed' => 100.0, 'amount_tax' => 0.0, 'amount_total' => 100.0,
                'write_date' => now()->toDateTimeString(),
            ]],
            'purchase.order.line' => $lines,
        ]);
    }

    /** @return array<string, mixed> */
    private function line(int $id, array $more = []): array
    {
        return ['id' => $id, 'order_id' => [50, 'P00050'], 'company_id' => [1, 'First Company'], 'product_id' => [905, 'Product 905'], 'name' => 'Line',
            'product_qty' => 10.0, 'qty_received' => 0.0, 'qty_invoiced' => 0.0, 'price_unit' => 10.0, 'price_subtotal' => 100.0, 'price_total' => 100.0,
            'price_tax' => 0.0, 'currency_id' => [1, 'KWD'], 'write_date' => '2026-03-01 08:00:00', 'display_type' => false, ...$more];
    }

    private function sold(Product $product): void
    {
        $order = DB::table('sales_orders')->insertGetId([
            'odoo_connection_id' => $this->account->id, 'odoo_id' => 9, 'company_id' => $this->company->id, 'name' => 'SO/9',
            'partner_odoo_id' => 500, 'commercial_partner_odoo_id' => 500, 'date_order' => '2026-03-01 08:00:00', 'state' => 'sale',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'amount_untaxed' => '10', 'amount_tax' => '0', 'amount_total' => '10',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('sales_order_items')->insert([
            'odoo_connection_id' => $this->account->id, 'odoo_id' => 90, 'sales_order_id' => $order, 'order_odoo_id' => 9, 'company_id' => $this->company->id,
            'product_id' => $product->id, 'product_odoo_id' => $product->odoo_id, 'name' => 'Line', 'product_uom_qty' => '1', 'price_unit' => '10',
            'price_subtotal' => '10', 'price_total' => '10', 'price_tax' => '0', 'currency_code' => 'KWD', 'order_date' => '2026-03-01 08:00:00',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
