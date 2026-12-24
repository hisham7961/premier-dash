<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\UnitKinds;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Models\Company;
use App\Models\OdooConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TradesInUnits;
use Tests\TestCase;

/**
 * Quantities of two Odoo accounts are added where both count in the same thing, by its name.
 *
 * Odoo's number of a unit category belongs to one account: 5 is volume here and weight there. The
 * first account sells ten of its unit and the second three of its own.
 */
final class UnitsOfTwoAccountsTest extends TestCase
{
    use RefreshDatabase, TradesInUnits;

    private int $here;

    private int $there;

    private int $companyHere;

    private int $companyThere;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-15 09:00:00');
        $this->seedPermissions();
        [$connection, $company] = $this->seedCompanies();
        $this->here = $connection->id;
        $this->companyHere = $company->id;
        $this->there = OdooConnection::query()->create([
            'name' => 'Second account', 'base_url' => 'https://second.odoo.example', 'provider' => 'mock', 'is_active' => true,
            'timeout_seconds' => 30, 'max_concurrency' => 2, 'max_retries' => 1, 'page_size' => 100,
            'circuit_state' => 'closed', 'consecutive_failures' => 0, 'health_state' => 'unknown',
        ])->id;
        $this->companyThere = Company::query()->create([
            'odoo_connection_id' => $this->there, 'odoo_id' => 1, 'name' => 'Third Company', 'currency_code' => 'KWD',
            'country_code' => 'KW', 'is_active' => true, 'sequence' => 1,
        ])->id;
    }

    #[Test]
    public function one_number_that_is_volume_here_and_weight_there_is_not_added(): void
    {
        $this->sold($this->here, '10', $this->unit($this->here, 1, 'Litre', 'category:5', 'Litre'));
        $this->sold($this->there, '3', $this->unit($this->there, 1, 'kg', 'category:5', 'kg'));

        $quantity = $this->ordered();

        self::assertFalse($quantity->isAvailable());
        self::assertSame('units_do_not_convert', $quantity->reason);
        self::assertSame(['Litre', 'kg'], $quantity->meta['units'], 'What does not go together is named.');
        self::assertFalse($this->onHand()->isAvailable(), 'And on the shelf no more than in sales.');
    }

    #[Test]
    public function units_of_an_account_with_categories_and_of_one_with_root_units_are_added(): void
    {
        $this->sold($this->here, '10', $this->unit($this->here, 1, 'Units', 'category:1', 'Units'));
        // Three boxes of twenty, by the ratio of the second account.
        $this->sold($this->there, '3', $this->unit($this->there, 27, 'Box', 'reference:9', ' units', '20'));

        $quantity = $this->ordered();

        self::assertSame('70', (string) $quantity->value, 'Ten, and three times twenty.');
        self::assertSame('70', (string) $this->onHand()->value);
    }

    #[Test]
    public function rows_of_two_accounts_stand_beside_each_other_in_the_unit_they_share(): void
    {
        $this->sold($this->here, '10', $this->unit($this->here, 1, 'Units', 'category:1', 'Units'));
        $this->sold($this->there, '3', $this->unit($this->there, 27, 'Dozen', 'reference:9', 'Units', '12'));

        $rows = collect($this->ask(['company'])->rows)->map(fn ($row): string => (string) $row->metrics['qty_ordered']->value)->sort()->values()->all();

        self::assertSame(['10', '36'], $rows, 'A dozen is not set beside a piece as it was written.');
    }

    #[Test]
    public function a_reference_unit_without_a_name_goes_with_nothing_of_another_account(): void
    {
        $this->sold($this->here, '10', $this->unit($this->here, 1, 'Units', 'category:1', 'Units'));
        $this->sold($this->there, '3', $this->unit($this->there, 1, 'Units', 'category:1', null));

        self::assertFalse($this->ordered()->isAvailable());
    }

    #[Test]
    public function a_name_an_account_uses_for_two_kinds_says_nothing_to_another_account(): void
    {
        $this->sold($this->here, '10', $this->unit($this->here, 1, 'Unit', 'category:1', 'Unit'));
        $this->sold($this->there, '3', $this->unit($this->there, 1, 'Unit', 'category:1', 'Unit'));
        self::assertSame('13', (string) $this->ordered()->value);

        $this->unit($this->there, 2, 'Unit', 'category:8', 'Unit');
        $this->app->forgetInstance(UnitKinds::class);

        self::assertFalse($this->ordered()->isAvailable());
    }

    #[Test]
    public function one_account_alone_goes_by_its_own_number_whatever_the_names(): void
    {
        $this->sold($this->here, '10', $this->unit($this->here, 1, 'Units', 'category:1', null));
        $this->sold($this->here, '3', $this->unit($this->here, 2, 'Dozen', 'category:1', null, '12'));

        self::assertSame('46', (string) $this->ordered()->value);

        $this->sold($this->here, '1', $this->unit($this->here, 3, 'Units', 'category:2', null));

        self::assertFalse($this->ordered()->isAvailable());
    }

    private function unit(int $account, int $odoo, string $name, string $group, ?string $reference, string $holds = '1'): int
    {
        return (int) DB::table('units_of_measure')->insertGetId([
            'odoo_connection_id' => $account, 'odoo_id' => $odoo, 'name' => $name, 'unit_group' => $group, 'reference_name' => $reference,
            'factor' => (string) round(1 / (int) $holds, 12), 'factor_inv' => $holds, 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** So many sold and as many on the shelf. */
    private function sold(int $account, string $quantity, int $unit): void
    {
        static $number = 9000;
        $number++;

        $this->connectionId = $account;
        $this->companyId = $account === $this->here ? $this->companyHere : $this->companyThere;
        $this->productId = $this->product($number, 'Product '.$number);
        DB::table('products')->where('id', $this->productId)->update(['uom_id' => $unit]);
        $this->salesOrder($number, '2026-06-10 10:00:00', $this->companyId, $number, $quantity);
        DB::table('sales_order_items')->where('odoo_id', $number * 10)->update(['uom_id' => $unit]);
        $this->balance($quantity);
        DB::table('inventory_balances')->where('product_id', $this->productId)->update(['odoo_id' => $number]);
    }

    private function ordered(): Metric
    {
        return $this->ask([])->totals['qty_ordered'];
    }

    private function onHand(): Metric
    {
        return app(InventoryMetrics::class)->quantityOnHand($this->context());
    }

    /** @param  list<string>  $dimensions */
    private function ask(array $dimensions): QueryResult
    {
        return app(QueryEngine::class)->run(AnalyticsQuery::fromArray(
            ['metrics' => ['qty_ordered'], 'dimensions' => $dimensions],
            $this->userWithEverything([$this->companyHere, $this->companyThere]),
            DateRange::of('2026-01-01', '2026-12-31'),
        ), $this->context());
    }

    private function context(): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->userWithEverything([$this->companyHere, $this->companyThere]), [$this->companyHere, $this->companyThere]),
            DateRange::of('2026-01-01', '2026-12-31'), 'KWD',
        );
    }
}
