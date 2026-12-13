<?php

declare(strict_types=1);

namespace Tests\Feature\Purchasing;

use App\Domain\Access\Permissions;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The purchase order endpoints.
 *
 * Two things are being guarded here. A list headed "purchase orders" must not quietly include
 * cancelled and never-confirmed ones, because the next thing anyone does with such a list is
 * add up the column. And the unit prices inside an order sit behind their own permission:
 * what a company pays its suppliers reveals the margin on everything it sells, so a manager
 * who may see that 40 units were ordered has no automatic business seeing what they cost.
 */
final class PurchaseOrderTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    private int $orderId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7000,
            'company_id' => $this->companyId,
            'name' => 'Falcon Instruments',
            'display_name' => 'Falcon Instruments',
            'is_company' => true,
            'is_supplier' => true,
            'active' => true,
        ]);

        $this->orderId = $this->order('PO-OPEN', '4000.000', '2026-06-10')->id;
        $this->order('PO-DONE', '2000.000', '2026-06-11', state: 'done');
        $this->order('PO-CANCELLED', '9000.000', '2026-06-12', state: 'cancel');
        $this->order('PO-DRAFT', '7000.000', '2026-06-13', state: 'draft');
        $this->order('PO-OTHER', '5000.000', '2026-06-14', companyId: $this->otherCompanyId);

        PurchaseOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 90001,
            'purchase_order_id' => $this->orderId,
            'order_odoo_id' => crc32('PO-OPEN'),
            'company_id' => $this->companyId,
            'name' => 'Nitrile gloves, box of 100',
            'product_qty' => '40.000',
            'qty_received' => '10.000',
            'qty_invoiced' => '0.000',
            'price_unit' => '100.000',
            'discount' => '0.0000',
            'price_subtotal' => '4000.000',
            'price_total' => '4000.000',
            'price_tax' => '0.000',
            'currency_code' => 'KWD',
            'order_date' => CarbonImmutable::parse('2026-06-10 09:00:00'),
        ]);
    }

    #[Test]
    public function the_list_leaves_out_cancelled_and_unconfirmed_orders_by_default(): void
    {
        $response = $this->actingAs($this->buyer())->getJson('/api/v1/purchase-orders');

        $response->assertOk();

        self::assertSame(['PO-DONE', 'PO-OPEN'], array_column($response->json('data'), 'number'));
        self::assertSame(PurchaseOrder::ELIGIBLE_STATES, $response->json('meta.states_included'));
        self::assertStringContainsString('commitment', (string) $response->json('meta.basis'));
    }

    #[Test]
    public function a_cancelled_order_can_still_be_asked_for_explicitly(): void
    {
        // Leaving them out of the default list is not the same as hiding them. Someone
        // reconciling against Odoo needs to see the cancellation.
        $response = $this->actingAs($this->buyer())->getJson('/api/v1/purchase-orders?state[]=cancel');

        $response->assertOk();
        self::assertSame(['PO-CANCELLED'], array_column($response->json('data'), 'number'));
    }

    #[Test]
    public function unit_prices_are_withheld_without_the_supplier_pricing_permission(): void
    {
        $limited = $this->userWith([Permissions::PURCHASES_VIEW], [$this->companyId]);

        $response = $this->actingAs($limited)->getJson('/api/v1/purchase-orders/'.$this->orderId);

        $response->assertOk();

        $line = $response->json('data.items.0');

        // Quantities stay: knowing 40 were ordered and 10 arrived reveals no margin, and the
        // warehouse needs exactly that.
        self::assertSame('40.000000', $line['quantity']);
        self::assertSame('10.000000', $line['received']);
        // The money does not, and the response says so rather than omitting the key.
        self::assertNull($line['unit_price']);
        self::assertNull($line['subtotal']);
        self::assertSame('not_permitted', $line['pricing_unavailable_reason']);
        self::assertSame('not_permitted', $response->json('data.pricing_unavailable_reason'));
    }

    #[Test]
    public function unit_prices_are_served_with_the_supplier_pricing_permission(): void
    {
        $response = $this->actingAs($this->buyer())->getJson('/api/v1/purchase-orders/'.$this->orderId);

        $response->assertOk();

        $line = $response->json('data.items.0');

        self::assertSame('100.000000', $line['unit_price']);
        self::assertSame('4000.000000', $line['subtotal']);
        self::assertArrayNotHasKey('pricing_unavailable_reason', $line);
        self::assertNull($response->json('data.pricing_unavailable_reason'));
    }

    #[Test]
    public function an_order_of_another_company_is_not_found(): void
    {
        $other = PurchaseOrder::withoutGlobalScopes()->where('name', 'PO-OTHER')->firstOrFail();

        $this->actingAs($this->buyer())
            ->getJson('/api/v1/purchase-orders/'.$other->id)
            ->assertNotFound();
    }

    #[Test]
    public function the_endpoint_is_closed_without_the_purchases_permission(): void
    {
        $stranger = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $this->actingAs($stranger)->getJson('/api/v1/purchase-orders')->assertForbidden();
        $this->actingAs($stranger)->getJson('/api/v1/purchase-orders/'.$this->orderId)->assertForbidden();
    }

    #[Test]
    public function a_date_filter_reads_the_business_day_and_not_the_utc_one(): void
    {
        // 21:30 UTC on 30 June is 00:30 on 1 July in Kuwait, so an order placed then belongs
        // to July. Comparing a UTC midnight against the timestamp instead would file it under
        // June and list a different set of orders than the figures count.
        $this->order('PO-MIDNIGHT', '1000.000', '2026-06-30', hour: '21:30:00');

        $june = $this->actingAs($this->buyer())
            ->getJson('/api/v1/purchase-orders?from=2026-06-01&to=2026-06-30');
        self::assertNotContains('PO-MIDNIGHT', array_column($june->json('data'), 'number'));

        $this->app['auth']->forgetGuards();

        $july = $this->actingAs($this->buyer())
            ->getJson('/api/v1/purchase-orders?from=2026-07-01&to=2026-07-31');
        self::assertSame(['PO-MIDNIGHT'], array_column($july->json('data'), 'number'));
    }

    #[Test]
    public function a_search_matches_the_number_and_the_supplier_reference(): void
    {
        $byNumber = $this->actingAs($this->buyer())->getJson('/api/v1/purchase-orders?search=PO-OPEN');
        self::assertSame(['PO-OPEN'], array_column($byNumber->json('data'), 'number'));

        $this->app['auth']->forgetGuards();

        $byReference = $this->actingAs($this->buyer())->getJson('/api/v1/purchase-orders?search=REF-PO-DONE');
        self::assertSame(['PO-DONE'], array_column($byReference->json('data'), 'number'));
    }

    #[Test]
    public function a_receipt_status_filter_narrows_to_what_has_not_arrived(): void
    {
        $response = $this->actingAs($this->buyer())->getJson('/api/v1/purchase-orders?receipt_status=pending');

        $response->assertOk();
        self::assertSame(['PO-OPEN'], array_column($response->json('data'), 'number'));
    }

    #[Test]
    public function the_query_the_phone_builds_is_read_whole(): void
    {
        // Written out parameter for parameter as the Flutter client sends it. The app's
        // period filter used to be translated into a count of days back from today, and its
        // company filter used to be sent as `company_ids`, which no endpoint reads: the list
        // under a figure answered a different question from the one the filter sheet showed.
        // Both now go out as the names below, so this is the guard on that.
        $response = $this->actingAs($this->buyer())->getJson(
            '/api/v1/purchase-orders?page=1&per_page=25&sort=date&direction=desc'
            .'&receipt_status=pending&from=2026-06-01&to=2026-06-30'
            .'&companies[]='.$this->companyId,
        );

        $response->assertOk();
        $response->assertJsonPath('meta.sort', 'date');
        $response->assertJsonPath('meta.direction', 'desc');
        $response->assertJsonPath('meta.per_page', 25);
        $response->assertJsonPath('meta.company_scope', [$this->companyId]);
        // PO-OPEN is the only confirmed June order of this company still awaiting receipt.
        self::assertSame(['PO-OPEN'], array_column($response->json('data'), 'number'));
    }

    private function buyer(): User
    {
        return $this->userWith(
            [Permissions::PURCHASES_VIEW, Permissions::PURCHASES_VIEW_SUPPLIER_PRICING],
            [$this->companyId],
        );
    }

    private function order(
        string $number,
        string $amount,
        string $date,
        string $state = 'purchase',
        ?int $companyId = null,
        string $hour = '09:00:00',
    ): PurchaseOrder {
        return PurchaseOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $companyId ?? $this->companyId,
            'name' => $number,
            'partner_odoo_id' => 7000,
            'partner_name' => 'Falcon Instruments',
            'partner_ref' => 'REF-'.$number,
            'state' => $state,
            'date_order' => CarbonImmutable::parse($date.' '.$hour),
            'date_planned' => CarbonImmutable::parse($date.' '.$hour)->addDays(14),
            'receipt_status' => match ($state) {
                'purchase' => 'pending',
                'done' => 'full',
                default => null,
            },
            'invoice_status' => $state === 'purchase' ? 'to invoice' : 'no',
            'amount_untaxed' => $amount,
            'amount_tax' => '0.000',
            'amount_total' => $amount,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed_company' => $amount,
            'amount_total_company' => $amount,
            'rate_to_company' => '1.000000000000',
        ]);
    }
}
