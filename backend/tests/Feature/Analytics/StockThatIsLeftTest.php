<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TradesInUnits;
use Tests\TestCase;

/**
 * What is on a shelf is what is there now: nothing is the lowest stock there is, and a lot is as much
 * as the shelves of the reader's own companies hold of it.
 */
final class StockThatIsLeftTest extends TestCase
{
    use RefreshDatabase, TradesInUnits;

    private int $otherCompanyId;

    private InventoryMetrics $inventory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [$connection, $company, $other] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $company->id;
        $this->otherCompanyId = $other->id;
        $this->inventory = app(InventoryMetrics::class);
        $this->productId = $this->product(601, 'Gauze roll');
        $this->balance('50');
    }

    /** Odoo deletes a quant that has come to nothing, and the reconciliation retires our row. */
    #[Test]
    public function a_product_that_is_sold_out_is_low_on_stock(): void
    {
        $this->threshold('100', $this->productId);
        self::assertCount(1, $this->low(), 'Fifty against a threshold of a hundred.');

        DB::table('inventory_balances')->update(['removed_at' => now()]);

        self::assertCount(1, $this->low(), 'None against a threshold of a hundred.');
    }

    #[Test]
    public function nothing_is_said_of_the_stock_of_an_account_nobody_has_read(): void
    {
        $this->threshold('100', $this->productId);
        DB::table('inventory_balances')->delete();

        self::assertSame([], $this->low());
    }

    #[Test]
    public function a_rule_for_a_whole_company_is_about_what_the_company_has_had(): void
    {
        $this->product(602, 'Never bought here');
        $this->threshold('100', null);

        self::assertSame([$this->productId], array_map(intval(...), array_column($this->low(), 'product_id')));
    }

    #[Test]
    public function an_expiring_lot_counts_only_what_is_still_on_the_shelf(): void
    {
        $lot = $this->lot($this->companyId);
        DB::table('inventory_balances')->update(['inventory_lot_id' => $lot]);
        self::assertCount(1, $this->expiring());

        DB::table('inventory_balances')->update(['removed_at' => now()]);
        self::assertSame([], $this->expiring(), 'The stock is gone.');
    }

    #[Test]
    public function an_expiring_lot_that_odoo_ties_to_no_company_is_still_on_this_companys_shelf(): void
    {
        DB::table('inventory_balances')->update(['inventory_lot_id' => $this->lot(null)]);

        self::assertCount(1, $this->expiring());
    }

    #[Test]
    public function a_shared_lot_shows_each_reader_the_stock_of_their_own_companies(): void
    {
        $this->balance('30', $this->otherCompanyId);
        DB::table('inventory_balances')->update(['inventory_lot_id' => $this->lot(null)]);

        $quantity = function (int $company): float {
            $this->actingAs($this->userWithEverything([$company]));

            return (float) $this->getJson('/api/v1/inventory/lots')->assertOk()->json('data.0.quantity');
        };

        self::assertSame(50.0, $quantity($this->companyId));
        self::assertSame(30.0, $quantity($this->otherCompanyId));
    }

    /** @return list<array<string, mixed>> */
    private function low(): array
    {
        return array_values($this->inventory->lowStockForCompanies([$this->companyId]));
    }

    /** @return array<array-key, mixed> */
    private function expiring(): array
    {
        return $this->inventory->expiringLots(MetricContext::from(
            app(CompanyContext::class)->resolve($this->userWithEverything([$this->companyId]), [$this->companyId]),
            DateRange::of('2026-01-01', '2026-01-31'),
            'KWD',
        ));
    }

    private function threshold(string $quantity, ?int $productId): void
    {
        DB::table('inventory_thresholds')->insert([
            'company_id' => $this->companyId, 'product_id' => $productId, 'low_stock_qty' => $quantity,
            'is_active' => true, 'priority' => 40, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
