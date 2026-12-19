<?php

declare(strict_types=1);

namespace Tests\Feature\Search;

use App\Domain\Access\Permissions;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The one search box.
 *
 * Two properties are being guarded. A group the reader has no permission for is **not
 * searched** — not searched and filtered — because a result list that admits a customer
 * exists is a second, unguarded path to a fact the customer screen withholds. And a result
 * carries no money, for the same reason: every amount in this product sits behind a field
 * permission, and a search result that printed a total would route around all of them.
 */
final class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $this->partner(8100, 'Al-Manar Trading', customer: true);
        $this->partner(8101, 'Al-Manar Trading, Salmiya branch', customer: true, parent: 8100);
        $this->partner(8102, 'Falcon Instruments', supplier: true);

        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 9100,
            'company_id' => $this->companyId, 'name' => 'SO-ALM-001',
            'partner_odoo_id' => 8100, 'commercial_partner_odoo_id' => 8100,
            'partner_name' => 'Al-Manar Trading', 'date_order' => CarbonImmutable::parse('2026-06-01 09:00'),
            'state' => 'sale', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '1000.000', 'amount_tax' => '0.000', 'amount_total' => '1000.000',
        ]);

        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 9101,
            'company_id' => $this->otherCompanyId, 'name' => 'SO-ALM-OTHER',
            'partner_odoo_id' => 8100, 'commercial_partner_odoo_id' => 8100,
            'partner_name' => 'Al-Manar Trading', 'date_order' => CarbonImmutable::parse('2026-06-02 09:00'),
            'state' => 'sale', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '5000.000', 'amount_tax' => '0.000', 'amount_total' => '5000.000',
        ]);

        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 9200,
            'company_id' => $this->companyId, 'name' => 'INV/2026/ALM', 'move_type' => 'out_invoice',
            'state' => 'posted', 'payment_state' => 'not_paid',
            'partner_odoo_id' => 8100, 'commercial_partner_odoo_id' => 8100,
            'partner_name' => 'Al-Manar Trading', 'invoice_date' => '2026-06-03', 'date' => '2026-06-03',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '1000.000', 'amount_tax' => '0.000', 'amount_total' => '1000.000',
            'amount_residual' => '1000.000', 'amount_untaxed_signed' => '1000.000',
            'amount_total_signed' => '1000.000', 'amount_residual_signed' => '1000.000',
        ]);

        PurchaseOrder::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 9300,
            'company_id' => $this->companyId, 'name' => 'PO-FAL-001',
            'partner_odoo_id' => 8102, 'partner_name' => 'Falcon Instruments',
            'date_order' => CarbonImmutable::parse('2026-06-04 09:00'), 'state' => 'purchase',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '400.000', 'amount_tax' => '0.000', 'amount_total' => '400.000',
        ]);

        Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 9400,
            'company_id' => null, 'name' => 'Almond oil, 500ml', 'default_code' => 'ALM-500',
            'product_type' => 'consu', 'is_storable' => true, 'uom_name' => 'Units',
            'list_price' => '12.500', 'standard_price' => '6.000', 'currency_code' => 'KWD',
            'active' => true,
        ]);
    }

    #[Test]
    public function one_term_answers_across_every_group_the_reader_may_open(): void
    {
        $response = $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson('/api/v1/search?q=ALM');

        $response->assertOk();

        $types = array_column($response->json('data.groups'), 'type');

        self::assertContains('order', $types);
        self::assertContains('invoice', $types);
        self::assertContains('customer', $types);
        self::assertContains('product', $types);
        self::assertSame([], $response->json('meta.skipped'));
    }

    #[Test]
    public function a_group_the_reader_cannot_open_is_not_searched_at_all(): void
    {
        // Not searched and filtered out: not searched. "No results" is the only honest answer
        // to a question the reader is not allowed to ask.
        $limited = $this->userWith([Permissions::SALES_VIEW], [$this->companyId]);

        $response = $this->actingAs($limited)->getJson('/api/v1/search?q=ALM');

        $response->assertOk();

        self::assertSame(['order'], array_column($response->json('data.groups'), 'type'));
        self::assertSame(['order'], $response->json('meta.searched'));

        $skipped = collect($response->json('meta.skipped'));

        self::assertTrue($skipped->contains(fn (array $s): bool => $s['type'] === 'customer'));
        self::assertSame(['not_permitted'], $skipped->pluck('reason')->unique()->all());
    }

    #[Test]
    public function the_reader_is_told_a_group_was_skipped_rather_than_shown_a_silent_gap(): void
    {
        // The difference between "there are no customers called that" and "you may not search
        // customers" is the whole value of the skipped list.
        $limited = $this->userWith([Permissions::FINANCE_VIEW], [$this->companyId]);

        $response = $this->actingAs($limited)->getJson('/api/v1/search?q=Falcon');

        $response->assertOk();
        self::assertSame([], $response->json('data.groups'));
        self::assertNotSame([], $response->json('meta.skipped'));
    }

    #[Test]
    public function no_result_carries_an_amount(): void
    {
        $response = $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson('/api/v1/search?q=ALM');

        $response->assertOk();

        foreach ($response->json('data.groups') as $group) {
            foreach ($group['results'] as $result) {
                self::assertSame(
                    ['id', 'title', 'subtitle', 'date', 'status', 'company_id'],
                    array_keys($result),
                    'A search result gained a field; check it is not an amount.',
                );
            }
        }

        self::assertStringNotContainsString('1000.000', $response->getContent());
    }

    #[Test]
    public function another_companys_records_are_not_found(): void
    {
        $response = $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson('/api/v1/search?q=SO-ALM');

        $response->assertOk();

        $orders = collect($response->json('data.groups'))->firstWhere('type', 'order');

        self::assertSame(['SO-ALM-001'], array_column($orders['results'], 'title'));
        self::assertSame(1, $orders['total']);
    }

    #[Test]
    public function a_shared_product_is_found_by_anyone_who_may_see_any_company(): void
    {
        // Products arrive from Odoo with company_id NULL when they are shared, which is every
        // product in this catalogue. A plain company filter would return none of them.
        $response = $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson('/api/v1/search?q=ALM-500');

        $response->assertOk();

        $products = collect($response->json('data.groups'))->firstWhere('type', 'product');

        self::assertNotNull($products);
        self::assertSame('Almond oil, 500ml', $products['results'][0]['title']);
    }

    #[Test]
    public function a_branch_contact_resolves_to_the_customer_it_belongs_to(): void
    {
        // The customer surface is keyed on the commercial entity, so a branch found here has
        // to open the parent's profile or the link goes nowhere.
        //
        // And it is keyed on the ACCOUNT and the entity, not on the Odoo id alone. This case
        // asserted the bare `8100`, which both accounts answer to, so it could not tell a correct
        // hit from one that opened another business's profile. It now names the account, and the
        // token is the one `/customers/{customer}` parses — a bare number is refused there rather
        // than guessing, so a hit carrying one could not be opened at all.
        $response = $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson('/api/v1/search?q=Salmiya');

        $response->assertOk();

        $customers = collect($response->json('data.groups'))->firstWhere('type', 'customer');

        self::assertNotNull($customers);
        self::assertSame($this->connectionId.':8100', $customers['results'][0]['id']);

        // And the hit opens: the same token, straight into the record route.
        $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson('/api/v1/customers/'.$customers['results'][0]['id'])
            ->assertOk();
    }

    #[Test]
    public function a_wildcard_character_matches_itself_and_not_everything(): void
    {
        // '%' is a wildcard in LIKE. Unescaped, this request returns the whole mirror.
        $response = $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson('/api/v1/search?q=%25%25');

        $response->assertOk();
        self::assertSame([], $response->json('data.groups'));
    }

    #[Test]
    public function an_underscore_is_a_literal_and_not_a_single_character_wildcard(): void
    {
        $response = $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson('/api/v1/search?q=SO_ALM');

        $response->assertOk();
        self::assertSame([], $response->json('data.groups'), 'SO_ALM must not match SO-ALM-001.');
    }

    #[Test]
    public function a_group_with_nothing_in_it_is_left_out(): void
    {
        $response = $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson('/api/v1/search?q=Falcon');

        $response->assertOk();

        // Falcon is a supplier with a purchase order, and nothing else.
        self::assertSame(
            ['supplier', 'purchase_order'],
            array_column($response->json('data.groups'), 'type'),
        );
    }

    #[Test]
    public function a_single_character_is_refused(): void
    {
        // One character matches most of the mirror and answers nothing. It is a cost, not a
        // search.
        $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson('/api/v1/search?q=A')
            ->assertStatus(422);
    }

    #[Test]
    public function the_number_of_results_per_group_is_bounded(): void
    {
        $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson('/api/v1/search?q=ALM&per_group=500')
            ->assertStatus(422);
    }

    #[Test]
    public function the_endpoint_is_closed_to_an_unauthenticated_caller(): void
    {
        $this->getJson('/api/v1/search?q=ALM')->assertStatus(401);
    }

    private function partner(int $odooId, string $name, bool $customer = false, bool $supplier = false, ?int $parent = null): void
    {
        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'commercial_partner_odoo_id' => $parent ?? $odooId,
            'parent_odoo_id' => $parent,
            'name' => $name,
            'display_name' => $name,
            'is_company' => $parent === null,
            'is_customer' => $customer,
            'is_supplier' => $supplier,
            'city' => 'Kuwait City',
            'active' => true,
        ]);
    }
}
