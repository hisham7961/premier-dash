<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Products\BatchView;
use App\Models\Company;
use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\InventoryLot;
use App\Models\OdooCapability;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\TestCase;

/**
 * Which batches a product has and where they are, or why nobody can say.
 */
final class ProductBatchViewTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithOneProduct();
    }

    private function batches(?Product $product = null): TestResponse
    {
        return $this->ask($this->reader, 'GET', 'products/'.($product ?? $this->product)->id.'/batches')->assertOk();
    }

    private function lot(string $name, ?string $expires = null, ?Product $product = null): InventoryLot
    {
        $product ??= $this->product;

        return InventoryLot::query()->create([
            'odoo_connection_id' => $product->odoo_connection_id, 'odoo_id' => ++$this->sequence,
            'company_id' => $this->company->id, 'name' => $name, 'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id, 'expiration_date' => $expires, 'product_qty' => 0,
        ]);
    }

    private function place(string $name, string $usage = 'internal'): InventoryLocation
    {
        return InventoryLocation::query()->create([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => ++$this->sequence, 'company_id' => $this->company->id,
            'name' => $name, 'complete_name' => 'WH/'.$name, 'usage' => $usage, 'is_leaf' => true, 'active' => true,
        ]);
    }

    private function stock(InventoryLot $lot, InventoryLocation $place, string $quantity): void
    {
        InventoryBalance::query()->create([
            'odoo_connection_id' => $lot->odoo_connection_id, 'odoo_id' => ++$this->sequence, 'company_id' => $this->company->id,
            'product_id' => $lot->product_id, 'product_odoo_id' => $lot->product_odoo_id, 'inventory_location_id' => $place->id,
            'location_odoo_id' => $place->odoo_id, 'location_usage' => $place->usage, 'inventory_lot_id' => $lot->id,
            'quantity' => $quantity, 'reserved_quantity' => '0', 'available_quantity' => $quantity,
        ]);
    }

    #[Test]
    public function a_batch_shows_when_it_runs_out_and_where_every_unit_of_it_is(): void
    {
        $lot = $this->lot('L-7', '2027-03-01');
        $this->lot('L-8');
        $this->stock($lot, $this->place('Shelf A'), '0.100000');
        $this->stock($lot, $this->place('Shelf B'), '0.200000');
        // Sold. It is where the customer has it, and is not stock.
        $this->stock($lot, $this->place('Customers', 'customer'), '40');

        $view = $this->batches();

        self::assertSame(BatchView::TRACKED, $view->json('data.state'));
        self::assertSame(['L-7', 'L-8'], array_column($view->json('data.batches'), 'name'));
        self::assertSame('2027-03-01', $view->json('data.batches.0.expires_on'));
        self::assertSame('0.3', $view->json('data.batches.0.on_hand'));
        self::assertSame([['location' => 'WH/Shelf A', 'quantity' => '0.1'], ['location' => 'WH/Shelf B', 'quantity' => '0.2']], $view->json('data.batches.0.places'));

        // Where it has been is not held, and the answer says so rather than leaving it to be assumed.
        self::assertFalse($view->json('data.history.available'));
        self::assertNotSame('', $view->json('data.history.text_ar'));
    }

    #[Test]
    public function an_account_without_batch_tracking_says_so_instead_of_showing_an_empty_table(): void
    {
        self::assertSame(BatchView::NONE_READ, $this->batches()->json('data.state'));

        OdooCapability::query()->create([
            'odoo_connection_id' => $this->connection->id, 'model' => 'stock.lot', 'available' => false, 'readable' => false,
        ]);

        $view = $this->batches();
        self::assertSame(BatchView::NOT_ENABLED, $view->json('data.state'));
        self::assertStringContainsString('not enabled', (string) $view->json('data.state_text'));
        self::assertNotSame($view->json('data.state_text'), $view->json('data.state_text_ar'));
        self::assertSame([], $view->json('data.batches'));
    }

    #[Test]
    public function a_product_without_batches_in_an_account_that_tracks_them_is_another_answer(): void
    {
        $this->lot('L-1', null, $this->mirrored($this->company, 502));

        self::assertSame(BatchView::NONE_FOR_THIS_PRODUCT, $this->batches()->json('data.state'));
    }

    #[Test]
    public function a_batch_that_is_being_recalled_says_which_case(): void
    {
        $this->lot('L-7');

        $recall = $this->ask($this->clerk, 'POST', 'product-recalls', [
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'product_id' => $this->product->id,
            'kind' => 'recall', 'title' => 'A fixture recall', 'reason' => 'One report.', 'batches' => ['L-7'],
        ])->assertCreated();

        self::assertSame([['id' => $recall->json('data.id'), 'reference' => $recall->json('data.reference'), 'state' => 'open']],
            $this->batches()->json('data.batches.0.recalls'));
    }

    #[Test]
    public function the_same_batch_name_in_another_account_is_another_batch(): void
    {
        [, $alpha, , , $beta] = $this->seedTwoConnections();
        $inAlpha = $this->mirrored($alpha, 9);
        $inBeta = $this->mirrored($beta, 9);

        InventoryLot::query()->create([
            'odoo_connection_id' => $beta->odoo_connection_id, 'odoo_id' => 5, 'company_id' => $beta->id,
            'name' => 'L-7', 'product_id' => $inBeta->id, 'product_odoo_id' => 9, 'product_qty' => 0,
        ]);

        $this->reader = $this->userWith(['legal.view'], [(int) $alpha->id]);

        self::assertSame([], $this->batches($inAlpha)->json('data.batches'));
        $this->ask($this->reader, 'GET', "products/{$inBeta->id}/batches")->assertNotFound();
    }

    #[Test]
    public function a_batch_odoo_ties_to_no_company_is_shown_to_whoever_has_it_on_a_shelf(): void
    {
        $other = Company::query()->create([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 901, 'name' => 'Another company of this account',
            'currency_code' => 'KWD', 'country_code' => 'KW', 'is_active' => true, 'sequence' => 9,
        ]);
        $this->reader = $this->userWith(['legal.view'], [(int) $this->company->id]);
        $ours = $this->lot('SHARED-OURS', '2027-01-31');
        $theirs = $this->lot('SHARED-THEIRS', '2027-01-31');
        $nowhere = $this->lot('SHARED-NOWHERE', '2027-02-28');
        InventoryLot::query()->withoutGlobalScopes()->whereKey([$ours->id, $theirs->id, $nowhere->id])->update(['company_id' => null]);
        $shelf = $this->place('Shelf');
        $this->stock($ours, $shelf, '5');
        $this->stock($theirs, $shelf, '7');
        InventoryBalance::query()->withoutGlobalScopes()->where('inventory_lot_id', $theirs->id)->update(['company_id' => $other->id]);

        self::assertSame(['SHARED-OURS', 'SHARED-NOWHERE'], array_column($this->batches()->json('data.batches'), 'name'));
        self::assertSame('5', $this->batches()->json('data.batches.0.on_hand'));
    }
}
