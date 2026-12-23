<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\OdooConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The number Odoo gives a supplier is somebody else in the next account.
 */
final class PurchasesOfOneSupplierTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $account;

    private OdooConnection $other;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [$this->account, $this->company] = $this->seedCompanies();
        $this->other = OdooConnection::query()->findOrFail(DB::table('odoo_connections')->insertGetId(['name' => 'Second', 'provider' => 'json2', 'base_url' => 'https://second.example.test', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]));
        $theirs = Company::query()->create(['odoo_connection_id' => $this->other->id, 'odoo_id' => 1, 'name' => 'Third Company', 'currency_code' => 'KWD', 'is_active' => true, 'synced_at' => now()]);

        $this->order($this->account, $this->company, 1, 'Wholesaler');
        $this->order($this->other, $theirs, 2, 'Printer');
        $this->actingAs($this->userWithEverything([$this->company->id, $theirs->id]));
    }

    #[Test]
    public function a_supplier_is_named_with_the_account_it_is_in(): void
    {
        $names = fn (string $supplier): array => array_column($this->getJson('/api/v1/purchase-orders?companies=all&partner_odoo_id='.$supplier.'&from=2026-06-01&to=2026-06-30')->assertOk()->json('data'), 'number');

        self::assertSame(['PO/1'], $names("{$this->account->id}:500"));
        self::assertSame(['PO/2'], $names("{$this->other->id}:500"));
    }

    #[Test]
    public function a_number_alone_names_nobody_and_is_refused(): void
    {
        $this->getJson('/api/v1/purchase-orders?companies=all&partner_odoo_id=500')->assertUnprocessable()->assertJsonValidationErrors('partner_odoo_id');
    }

    #[Test]
    public function a_heading_between_the_goods_is_marked_as_one(): void
    {
        $order = DB::table('purchase_orders')->where('name', 'PO/1')->first();
        foreach ([[10, null, 'Accessories', 'line_section', '0'], [11, 905, 'Gauze', null, '4']] as [$id, $product, $name, $kind, $quantity]) {
            DB::table('purchase_order_items')->insert([
                'odoo_connection_id' => $this->account->id, 'odoo_id' => $id, 'purchase_order_id' => $order->id, 'order_odoo_id' => 1, 'company_id' => $this->company->id,
                'product_odoo_id' => $product, 'name' => $name, 'display_type' => $kind, 'product_qty' => $quantity, 'qty_received' => '0', 'qty_invoiced' => '0', 'price_unit' => $quantity,
                'price_subtotal' => '0', 'price_total' => '0', 'price_tax' => '0', 'currency_code' => 'KWD', 'order_date' => '2026-06-10 08:00:00', 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        self::assertSame(['Accessories' => true, 'Gauze' => false], array_column($this->getJson("/api/v1/purchase-orders/{$order->id}?companies=all")->assertOk()->json('data.items'), 'is_note', 'description'));
    }

    private function order(OdooConnection $account, Company $company, int $number, string $supplier): void
    {
        DB::table('purchase_orders')->insert([
            'odoo_connection_id' => $account->id, 'odoo_id' => $number, 'company_id' => $company->id, 'name' => 'PO/'.$number, 'partner_odoo_id' => 500, 'partner_name' => $supplier,
            'date_order' => '2026-06-10 08:00:00', 'state' => 'purchase', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '10', 'amount_tax' => '0', 'amount_total' => '10', 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
