<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Domain\Access\Permissions;
use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Brick\Math\BigDecimal;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The per-item breakdown: where an item's stock is, and what it adds up to.
 *
 * The owner's note: *"المخازن والمجموع من الصنف … لازم يكون عارفين هذا الصنف وين وكم باقي"*. The
 * quant list could only answer that by being scrolled and added up by eye, and a page boundary in
 * the middle of a product made even that wrong.
 *
 * Four properties are held here, because each of them is a way the screen could lie while looking
 * finished:
 *
 *  1. **The parts add to the whole.** A total that does not decompose into the rows shown beneath
 *     it is worse than no breakdown: a reader checks one against the other and trusts whichever
 *     they read second. The sum is asserted as exact decimal, not as a float.
 *  2. **Stock the mirror cannot place is a row of its own.**
 *     `Quality\Checks\MissingWarehouseMappings` names the failure this avoids — stock counted in
 *     the company total and absent from every per-warehouse figure, "the quiet kind of wrong:
 *     both screens look finished and they disagree".
 *  3. **A warehouse with no quant for the item is absent, never zero.** Odoo writes no
 *     `stock.quant` for a product that has never been in a location and deletes it when the last
 *     unit leaves, so absence is the mirror having nothing to say. A confident 0 against a branch
 *     is a figure somebody orders against.
 *  4. **The breakdown is scoped to the reader's companies.** Where another company's stock sits is
 *     that company's business, and the breakdown reaches warehouses and locations the quant list
 *     did not join, so the isolation has to be re-proven at the new grain rather than assumed from
 *     the old one.
 */
final class StockByItemTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    private Warehouse $main;

    private Warehouse $cold;

    private Warehouse $theirs;

    private Product $widget;

    private int $shelf;

    private int $bay;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $this->main = $this->warehouse('Main Store', 'WH', $this->companyId);
        $this->cold = $this->warehouse('Cold Room', 'CR', $this->companyId);
        $this->theirs = $this->warehouse('Partner Depot', 'PD', $this->otherCompanyId);

        $this->shelf = $this->location('Shelf A', 'WH/Stock/Shelf A', $this->main);
        $this->bay = $this->location('Bay 2', 'WH/Stock/Bay 2', $this->main);

        $this->widget = $this->product('WIDGET-1', $this->companyId);
    }

    #[Test]
    public function an_items_total_is_exactly_the_sum_of_the_places_beneath_it(): void
    {
        // Two shelves in one warehouse, one in another, and one quant whose warehouse the mirror
        // never resolved: four rows, three places, one total.
        $this->balance($this->widget, '40.500000', warehouse: $this->main, locationId: $this->shelf);
        $this->balance($this->widget, '12.250000', warehouse: $this->main, locationId: $this->bay);
        $this->balance($this->widget, '7.000000', warehouse: $this->cold, locationId: $this->shelf);
        $this->balance($this->widget, '3.125000', warehouse: null, locationId: null);

        $row = $this->item();

        $this->assertSame('62.875', $row['total']['on_hand']);

        /*
         * Four storage records over three places. The two are different numbers and the payload
         * says which it is reporting: one warehouse holding the item on two shelves is one place
         * and two records, and a summary that called it "2 warehouses" would contradict the
         * three lines the row opens on.
         */
        $this->assertSame(4, $row['storage_records']);
        $this->assertCount(3, $row['places']);

        $sum = BigDecimal::zero();
        foreach ($row['places'] as $place) {
            $sum = $sum->plus(BigDecimal::of($place['on_hand']));
        }

        $this->assertTrue(
            $sum->isEqualTo(BigDecimal::of($row['total']['on_hand'])),
            'The places add to '.$sum.' and the total says '.$row['total']['on_hand'].'.',
        );
    }

    #[Test]
    public function a_warehouses_figure_is_exactly_the_sum_of_its_locations(): void
    {
        $this->balance($this->widget, '40.500000', warehouse: $this->main, locationId: $this->shelf);
        $this->balance($this->widget, '12.250000', warehouse: $this->main, locationId: $this->bay);

        $places = collect($this->item()['places']);
        $store = $places->firstWhere('warehouse.id', $this->main->id);

        $this->assertNotNull($store);
        $this->assertSame('52.75', $store['on_hand']);
        $this->assertCount(2, $store['locations']);

        $sum = BigDecimal::zero();
        foreach ($store['locations'] as $location) {
            $sum = $sum->plus(BigDecimal::of($location['on_hand']));
        }

        $this->assertTrue($sum->isEqualTo(BigDecimal::of($store['on_hand'])));

        // The path, not the leaf name: "Bay 2" on its own does not say where it is.
        $this->assertContains('WH/Stock/Shelf A', array_column($store['locations'], 'name'));
    }

    #[Test]
    public function stock_the_mirror_cannot_place_is_its_own_row_and_is_named_as_such(): void
    {
        $this->balance($this->widget, '10.000000', warehouse: $this->main, locationId: $this->shelf);
        $this->balance($this->widget, '4.000000', warehouse: null, locationId: null);

        $row = $this->item();

        $this->assertTrue($row['has_unplaced_stock'], 'A collapsed row has to be able to say so.');

        $unplaced = collect($row['places'])->firstWhere('warehouse', null);
        $this->assertNotNull($unplaced, 'Unplaced stock must be a place, not a silent omission.');
        $this->assertSame('4', $unplaced['on_hand']);

        // Last, whatever its size: it is a caveat about the breakdown, not a branch to compare.
        $this->assertNull($row['places'][count($row['places']) - 1]['warehouse']);
    }

    #[Test]
    public function a_warehouse_holding_none_of_the_item_is_absent_rather_than_zero(): void
    {
        // `Cold Room` exists, belongs to this company, and has no quant for this product.
        $this->balance($this->widget, '10.000000', warehouse: $this->main, locationId: $this->shelf);

        $response = $this->actingAs($this->reader())->getJson('/api/v1/inventory/by-item');
        $response->assertOk();

        $row = $response->json('data.0');
        $named = array_column(array_column($row['places'], 'warehouse'), 'id');

        $this->assertSame([$this->main->id], $named);
        $this->assertNotContains($this->cold->id, $named, 'An empty warehouse must not be invented as a zero.');

        /*
         * And the payload says how many warehouses there are, so a client can write "held in 1 of
         * 2" rather than either inventing the second row or leaving the reader to assume the
         * breakdown is exhaustive.
         */
        $this->assertSame(2, $response->json('meta.warehouses_in_scope'));
    }

    #[Test]
    public function the_breakdown_never_names_another_companys_warehouse_or_its_stock(): void
    {
        $this->balance($this->widget, '10.000000', warehouse: $this->main, locationId: $this->shelf);

        // The same product id held by a company this reader has no grant for, in that company's
        // own depot. The quant list already excludes it; this is the new grain, which joins
        // `warehouses` and `inventory_locations` and so has to be proven again.
        $theirWidget = $this->product('WIDGET-1', $this->otherCompanyId);
        $this->balance($theirWidget, '900.000000', warehouse: $this->theirs, locationId: null, companyId: $this->otherCompanyId);

        $response = $this->actingAs($this->reader())->getJson('/api/v1/inventory/by-item');
        $response->assertOk();

        $rows = $response->json('data');
        $this->assertCount(1, $rows, 'Only the reader’s own company holds this item as far as they are concerned.');
        $this->assertSame($this->companyId, $rows[0]['company_id']);
        $this->assertSame('10', $rows[0]['total']['on_hand']);

        $body = $response->getContent();
        $this->assertStringNotContainsString('Partner Depot', (string) $body);
        $this->assertStringNotContainsString('900', (string) $body);
    }

    #[Test]
    public function every_row_names_the_company_it_belongs_to(): void
    {
        // The reader holds both companies, and both hold a product of the same name — the state
        // that made the old list read as duplicate rows of one item.
        $theirs = $this->product('WIDGET-1', $this->otherCompanyId);
        $this->balance($this->widget, '10.000000', warehouse: $this->main, locationId: $this->shelf);
        $this->balance($theirs, '25.000000', warehouse: $this->theirs, locationId: null, companyId: $this->otherCompanyId);

        /*
         * Combining is a permission of its own (V3 §8) and the default scope is one company, so
         * the reader has to hold `reports.view_combined` and ask for both — which is exactly the
         * state the owner's note is about: several companies on screen at once, and no figure
         * saying whose it is.
         */
        $reader = $this->userWith(
            [Permissions::INVENTORY_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->companyId, $this->otherCompanyId],
        );

        $rows = $this->actingAs($reader)
            ->getJson('/api/v1/inventory/by-item?companies='.$this->companyId.','.$this->otherCompanyId)
            ->json('data');

        $this->assertCount(2, $rows);
        $this->assertEqualsCanonicalizing(
            [$this->companyId, $this->otherCompanyId],
            array_column($rows, 'company_id'),
        );
    }

    #[Test]
    public function the_figures_say_which_of_the_three_quantities_they_are(): void
    {
        $this->balance($this->widget, '10.000000', warehouse: $this->main, locationId: $this->shelf, reserved: '4.000000');

        $response = $this->actingAs($this->reader())->getJson('/api/v1/inventory/by-item');

        $row = $response->json('data.0');
        $this->assertSame('10', $row['total']['on_hand']);
        $this->assertSame('4', $row['total']['reserved']);
        $this->assertSame('6', $row['total']['free_to_use']);
        $this->assertSame('Units', $row['unit']);

        /*
         * The three figures are bound to the registry entries that define them, which is how the
         * clients show a definition without carrying prose of their own. The owner's question —
         * "الكمية المتوفرة شو هي؟" — is answered by the screen, from the same dictionary the
         * query engine computes from.
         */
        $this->assertSame([
            'on_hand' => 'stock_quantity',
            'reserved' => 'reserved_quantity',
            'free_to_use' => 'available_quantity',
        ], $response->json('meta.figures'));
    }

    #[Test]
    public function an_item_whose_branches_cancel_out_is_not_hidden_as_in_stock(): void
    {
        /*
         * 40 on a shelf and a −40 correction elsewhere. Filtering each quant by `quantity > 0`
         * would list this item with a total of nought and a single place, so the breakdown would
         * not add up to anything. Filtering the sum drops it from the in-stock list entirely,
         * which is the honest answer: there is none of it.
         */
        $this->balance($this->widget, '40.000000', warehouse: $this->main, locationId: $this->shelf);
        $this->balance($this->widget, '-40.000000', warehouse: $this->cold, locationId: null);

        $inStock = $this->actingAs($this->reader())->getJson('/api/v1/inventory/by-item');
        $this->assertSame([], $inStock->json('data'));

        $all = $this->actingAs($this->reader())->getJson('/api/v1/inventory/by-item?in_stock_only=0');
        $row = $all->json('data.0');
        $this->assertSame('0', $row['total']['on_hand']);
        $this->assertCount(2, $row['places'], 'Both sides of the correction are still where they are.');
    }

    #[Test]
    public function a_warehouse_filter_narrows_the_total_and_says_that_it_did(): void
    {
        $this->balance($this->widget, '40.000000', warehouse: $this->main, locationId: $this->shelf);
        $this->balance($this->widget, '7.000000', warehouse: $this->cold, locationId: null);

        $response = $this->actingAs($this->reader())
            ->getJson('/api/v1/inventory/by-item?warehouse_id='.$this->cold->id);

        $response->assertOk();
        $row = $response->json('data.0');

        // The total is the total of what is in that warehouse, so the one place beneath it still
        // adds to it. A total of 47 over a single place of 7 would be a figure that contradicts
        // its own breakdown.
        $this->assertSame('7', $row['total']['on_hand']);
        $this->assertCount(1, $row['places']);
        $this->assertSame($this->cold->id, $row['places'][0]['warehouse']['id']);
        $this->assertSame($this->cold->id, $response->json('meta.warehouse_id'));
    }

    #[Test]
    public function the_breakdown_is_two_queries_whatever_the_page_holds(): void
    {
        /*
         * The N+1 this screen invites. Twelve items against one: if the breakdown were fetched
         * per row the query count would grow with the page, and a per-warehouse breakdown over a
         * paginated product list is the obvious place for that to happen unnoticed — the screen
         * looks identical either way.
         */
        for ($i = 0; $i < 12; $i++) {
            $product = $this->product('BULK-'.$i, $this->companyId);
            $this->balance($product, '5.000000', warehouse: $this->main, locationId: $this->shelf);
            $this->balance($product, '5.000000', warehouse: $this->cold, locationId: null);
        }

        $reader = $this->reader();

        /*
         * Counted over `inventory_balances` alone, and not over every statement the request
         * makes. A first request warms the permission catalogue and the settings, so a plain
         * total compares a cold request with a warm one and reports a difference that has
         * nothing to do with this screen. What is being asserted is narrower and exact: reading
         * the stock table costs the same number of statements whatever the page holds.
         */
        $one = $this->stockQueries(fn () => $this->actingAs($reader)
            ->getJson('/api/v1/inventory/by-item?per_page=1')->assertOk());

        $twelve = $this->stockQueries(fn () => $this->actingAs($reader)
            ->getJson('/api/v1/inventory/by-item?per_page=50')->assertOk());

        $this->assertSame(
            $one,
            $twelve,
            "A page of 12 read the stock table {$twelve} times and a page of 1 read it {$one} "
            .'times: the breakdown is being fetched per row.',
        );

        // The count for the paginator, the page itself, and one breakdown for the whole page.
        $this->assertSame(3, $twelve);
    }

    #[Test]
    public function reading_the_breakdown_needs_the_inventory_permission(): void
    {
        $this->balance($this->widget, '10.000000', warehouse: $this->main, locationId: $this->shelf);

        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $this->actingAs($user)->getJson('/api/v1/inventory/by-item')->assertForbidden();
    }

    #[Test]
    public function what_the_stock_is_worth_is_withheld_rather_than_shown_as_nothing(): void
    {
        // One quant Odoo priced, one it did not, and a third priced in another currency.
        $this->balance($this->widget, '10.000000', warehouse: $this->main, locationId: $this->shelf, value: '100.000000');

        $noValue = $this->product('NOVALUE-1', $this->companyId);
        $this->balance($noValue, '5.000000', warehouse: $this->main, locationId: $this->shelf, value: null);

        $mixed = $this->product('MIXED-1', $this->companyId);
        $this->balance($mixed, '5.000000', warehouse: $this->main, locationId: $this->shelf, value: '10.000000');
        $this->balance($mixed, '5.000000', warehouse: $this->cold, locationId: null, value: '20.000000', currency: 'AED');

        $reader = $this->userWith(
            [Permissions::INVENTORY_VIEW, Permissions::INVENTORY_VIEW_VALUATION],
            [$this->companyId],
        );

        $rows = collect($this->actingAs($reader)->getJson('/api/v1/inventory/by-item')->json('data'))
            ->keyBy(fn (array $row): string => (string) $row['product']['sku']);

        $this->assertSame('100.000000', $rows['WIDGET-1']['value']['amount']);
        $this->assertSame('KWD', $rows['WIDGET-1']['value']['currency']);
        $this->assertSame(3, $rows['WIDGET-1']['value']['currency_decimals']);

        $this->assertNull($rows['NOVALUE-1']['value']['amount']);
        $this->assertSame('not_recorded', $rows['NOVALUE-1']['value']['unavailable_reason']);

        $this->assertNull($rows['MIXED-1']['value']['amount']);
        $this->assertSame('mixed_currencies', $rows['MIXED-1']['value']['unavailable_reason']);
    }

    #[Test]
    public function a_reader_without_the_valuation_permission_is_told_nothing_about_value(): void
    {
        $this->balance($this->widget, '10.000000', warehouse: $this->main, locationId: $this->shelf, value: '100.000000');

        $response = $this->actingAs($this->reader())->getJson('/api/v1/inventory/by-item');

        $this->assertArrayNotHasKey('value', $response->json('data.0'));
        $this->assertFalse($response->json('meta.valuation_visible'));
        $this->assertSame('not_permitted', $response->json('meta.valuation_unavailable_reason'));
    }

    #[Test]
    public function stock_that_has_already_changed_hands_is_not_on_a_shelf(): void
    {
        // A quant in a customer location: delivered, and counted by nothing on this screen. The
        // same rule `InventoryBalance::scopePhysical()` applies to the tile above the list, so
        // the breakdown decomposes the figure the reader is actually looking at.
        $this->balance($this->widget, '10.000000', warehouse: $this->main, locationId: $this->shelf);
        $this->balance($this->widget, '99.000000', warehouse: $this->main, locationId: null, usage: 'customer');

        $row = $this->item();

        $this->assertSame('10', $row['total']['on_hand']);
    }

    /** The one item on the first page, as the endpoint returns it. */
    private function item(): array
    {
        $response = $this->actingAs($this->reader())->getJson('/api/v1/inventory/by-item');
        $response->assertOk();

        return $response->json('data.0');
    }

    private function reader(): User
    {
        return $this->userWith([Permissions::INVENTORY_VIEW], [$this->companyId]);
    }

    /**
     * How many statements one request runs against `inventory_balances`.
     *
     * A listener registered here cannot be removed again, so the counter it closes over is reset
     * rather than the listener detached: a second measurement runs with both listeners attached
     * and each one counts into its own total, so the figure read immediately after each call is
     * that call's own.
     */
    private function stockQueries(callable $run): int
    {
        $seen = [];

        DB::listen(function (QueryExecuted $query) use (&$seen): void {
            if (str_contains($query->sql, 'inventory_balances')) {
                $seen[] = $query->sql;
            }
        });

        $run();

        return count($seen);
    }

    private function warehouse(string $name, string $code, int $companyId): Warehouse
    {
        return Warehouse::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($name),
            'company_id' => $companyId,
            'name' => $name,
            'code' => $code,
            'active' => true,
        ]);
    }

    private function location(string $name, string $path, Warehouse $warehouse): int
    {
        return InventoryLocation::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($path),
            'company_id' => $warehouse->company_id,
            'name' => $name,
            'complete_name' => $path,
            'usage' => 'internal',
            'warehouse_id' => $warehouse->id,
            'is_leaf' => true,
            'depth' => 2,
            'active' => true,
        ])->id;
    }

    private function product(string $sku, int $companyId): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($sku.':'.$companyId),
            'template_odoo_id' => crc32($sku.':'.$companyId),
            'company_id' => $companyId,
            'name' => $sku,
            'default_code' => $sku,
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '10.000000',
            'standard_price' => '4.000000',
            'currency_code' => 'KWD',
            'active' => true,
        ]);
    }

    private function balance(
        Product $product,
        string $quantity,
        ?Warehouse $warehouse,
        ?int $locationId,
        ?int $companyId = null,
        string $reserved = '0.000000',
        ?string $value = null,
        string $currency = 'KWD',
        string $usage = 'internal',
    ): void {
        static $sequence = 0;
        $sequence++;

        InventoryBalance::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 900000 + $sequence,
            'company_id' => $companyId ?? $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'inventory_location_id' => $locationId,
            'location_odoo_id' => $locationId ?? 1,
            'location_usage' => $usage,
            'warehouse_id' => $warehouse?->id,
            'quantity' => $quantity,
            'reserved_quantity' => $reserved,
            'available_quantity' => (string) BigDecimal::of($quantity)->minus(BigDecimal::of($reserved)),
            'value' => $value,
            'currency_code' => $value === null ? null : $currency,
        ]);
    }
}
