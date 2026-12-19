<?php

declare(strict_types=1);

namespace Tests\Feature\Navigation;

use App\Domain\Access\Permissions;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\OdooConnection;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Shipment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Which company, and which Odoo account, a 360° record came out of.
 *
 * V3 §21–§25 ask every record view to say this in words: §22 lists "source company" and
 * "source connection" among an order's fields, §23 and §24 repeat it for an invoice and a
 * payment, §21 asks a customer for its company and connection, §25 asks a product for its
 * source. The payloads carried a bare `company_id` and nothing at all about the account, so
 * two connected Odoo databases that both number an order 42 produced two pages headed the
 * same way, with nothing on either saying which business it belonged to.
 *
 * Naming the account is also a disclosure, which is why half of this file is about what is
 * NOT served. An Odoo account's name is a fact about the owner's business; a reader who holds
 * no company in that account must not learn it exists, be told what it is called, or be able
 * to infer either from a record they can otherwise see. So the fixtures here are the two
 * colliding accounts of `seedTwoConnections()`, and the record in each is written with the
 * same `odoo_id` deliberately.
 */
final class RecordSourceTest extends TestCase
{
    use RefreshDatabase;

    /** One id, held by both accounts, behind different documents. */
    private const COLLIDING_ID = 42;

    /** One commercial partner id, held by both accounts, behind different businesses. */
    private const COLLIDING_PARTNER = 3000;

    private OdooConnection $alpha;

    private OdooConnection $beta;

    private Company $alphaCompany;

    private Company $alphaSecond;

    private Company $betaCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$alpha, $alphaFirst, $alphaSecond, $beta, $betaFirst] = $this->seedTwoConnections();

        $this->alpha = $alpha;
        $this->beta = $beta;
        $this->alphaCompany = $alphaFirst;
        $this->alphaSecond = $alphaSecond;
        $this->betaCompany = $betaFirst;
    }

    // ── What is served ──────────────────────────────────────────────────────────────────

    #[Test]
    public function an_orders_page_names_its_source_company_and_its_source_connection(): void
    {
        $order = $this->salesOrder($this->alpha, $this->alphaCompany, self::COLLIDING_ID, 'SO/ALPHA/0001');

        $source = $this->read('/api/v1/orders/'.$order->id)['source'];

        self::assertSame(['First Company'], array_column($source['companies'], 'name'));
        self::assertSame('Test', $source['connection']['name']);
        self::assertSame($this->alpha->id, $source['connection']['id']);
        self::assertNull($source['connection_unavailable_reason']);
    }

    #[Test]
    public function an_invoices_page_names_both(): void
    {
        $invoice = $this->invoice($this->alpha, $this->alphaCompany, self::COLLIDING_ID, 'INV/ALPHA/0001');

        $source = $this->read('/api/v1/invoices/'.$invoice->id)['source'];

        self::assertSame(['First Company'], array_column($source['companies'], 'name'));
        self::assertSame('Test', $source['connection']['name']);
    }

    #[Test]
    public function a_payments_page_names_both(): void
    {
        $payment = $this->payment($this->alpha, $this->alphaCompany, self::COLLIDING_ID, 'PAY/ALPHA/0001');

        $source = $this->read('/api/v1/payments/'.$payment->id)['source'];

        self::assertSame(['First Company'], array_column($source['companies'], 'name'));
        self::assertSame('Test', $source['connection']['name']);
    }

    #[Test]
    public function a_products_page_names_both(): void
    {
        $product = $this->product($this->alpha, $this->alphaCompany, self::COLLIDING_ID, 'Alpha Widget');

        $source = $this->read('/api/v1/products/'.$product->id)['source'];

        self::assertSame(['First Company'], array_column($source['companies'], 'name'));
        self::assertSame('Test', $source['connection']['name']);
    }

    /**
     * Odoo shares a product between the companies of one database by leaving company_id unset.
     * There is then no source company to name, and the account carries the whole answer —
     * which is a different statement from "the company could not be read".
     */
    #[Test]
    public function a_purchase_order_names_both(): void
    {
        $order = $this->purchaseOrder($this->alpha, $this->alphaCompany, self::COLLIDING_ID, 'PO/ALPHA/0001');

        $source = $this->read('/api/v1/purchase-orders/'.$order->id)['source'];

        self::assertSame(['First Company'], array_column($source['companies'], 'name'));
        self::assertSame('Test', $source['connection']['name']);
        self::assertSame($this->alpha->id, $source['connection']['id']);
    }

    #[Test]
    public function a_transfer_names_both(): void
    {
        $shipment = $this->shipment($this->alpha, $this->alphaCompany, self::COLLIDING_ID, 'WH/OUT/0001');

        $source = $this->read('/api/v1/deliveries/'.$shipment->id)['source'];

        self::assertSame(['First Company'], array_column($source['companies'], 'name'));
        self::assertSame('Test', $source['connection']['name']);
        self::assertSame($this->alpha->id, $source['connection']['id']);
    }

    #[Test]
    public function a_product_shared_across_the_account_names_the_account_and_no_company(): void
    {
        $product = $this->product($this->alpha, null, self::COLLIDING_ID, 'Shared Widget');

        $source = $this->read('/api/v1/products/'.$product->id)['source'];

        self::assertSame([], $source['companies']);
        self::assertSame('Test', $source['connection']['name']);
    }

    // ── §25's selling companies ────────────────────────────────────────────────────────

    #[Test]
    public function a_shared_product_names_the_companies_that_actually_sell_it(): void
    {
        // The ordinary case: Odoo pinned the product to no company, so `source.companies` is
        // empty and the only answer to "whose product is this" comes from the order lines.
        $product = $this->product($this->alpha, null, self::COLLIDING_ID, 'Shared Widget');
        $this->sold($product, $this->alphaCompany, 1);
        $this->sold($product, $this->alphaSecond, 2);

        $detail = $this->readAcrossAlpha('/api/v1/products/'.$product->id);

        self::assertSame([], $detail['source']['companies'], 'Odoo pinned it to no company');
        self::assertSame(
            ['First Company', 'Second Company'],
            array_column($detail['selling_companies'], 'name'),
        );
        self::assertNull($detail['selling_companies_unavailable_reason']);
    }

    #[Test]
    public function a_company_outside_the_grant_is_not_listed_as_selling_it(): void
    {
        $product = $this->product($this->alpha, null, self::COLLIDING_ID, 'Shared Widget');
        $this->sold($product, $this->alphaCompany, 1);
        // A line in Alpha's second company, which this reader does not hold.
        $this->sold($product, $this->alphaSecond, 2);

        $detail = $this->read('/api/v1/products/'.$product->id);

        self::assertSame(['First Company'], array_column($detail['selling_companies'], 'name'));
    }

    #[Test]
    public function a_reader_without_sales_is_told_the_sellers_are_withheld_rather_than_none(): void
    {
        $product = $this->product($this->alpha, null, self::COLLIDING_ID, 'Shared Widget');
        $this->sold($product, $this->alphaCompany, 1);

        // Products and inventory, but no sales. An empty list with no reason would read as
        // "nobody sells it", which is a different and false statement.
        $user = $this->userWith([
            Permissions::PRODUCTS_VIEW,
            Permissions::INVENTORY_VIEW,
        ], [$this->alphaCompany->id]);

        $detail = $this->actingAs($user)
            ->getJson('/api/v1/products/'.$product->id)
            ->assertOk()
            ->json('data');

        self::assertSame([], $detail['selling_companies']);
        self::assertSame('not_permitted', $detail['selling_companies_unavailable_reason']);
    }

    #[Test]
    public function a_customers_page_names_the_companies_it_trades_with_and_the_account(): void
    {
        $this->partner($this->alpha, $this->alphaCompany, self::COLLIDING_PARTNER, 'Alpha Hospital');
        // The same identity, trading with a second company of the same account. §21 asks for
        // the company; an identity that spans two of them has two.
        $this->partner($this->alpha, $this->alphaSecond, self::COLLIDING_PARTNER, 'Alpha Hospital', odooId: 3001);

        $source = $this->readAcrossAlpha('/api/v1/customers/'.$this->identityIn($this->alpha))['source'];

        self::assertSame(['First Company', 'Second Company'], array_column($source['companies'], 'name'));
        self::assertSame('Test', $source['connection']['name']);
    }

    #[Test]
    public function a_suppliers_page_names_both(): void
    {
        $this->partner($this->alpha, $this->alphaCompany, self::COLLIDING_PARTNER, 'Alpha Distributor', supplier: true);
        $this->purchaseOrder($this->alpha, $this->alphaCompany, self::COLLIDING_ID, 'PO/ALPHA/0001');

        $source = $this->read('/api/v1/suppliers/'.$this->identityIn($this->alpha))['source'];

        self::assertSame(['First Company'], array_column($source['companies'], 'name'));
        self::assertSame('Test', $source['connection']['name']);
    }

    /**
     * Odoo shares a contact between the companies of one database by leaving company_id unset,
     * so such an identity resolves to no company row and there is nothing to read the account
     * off. One account in scope makes it certain rather than guessed: a shared contact is
     * matched by connection, so there is only one account the row could have come from.
     */
    #[Test]
    public function a_contact_shared_across_one_account_is_still_told_which_account(): void
    {
        $this->sharedPartner($this->alpha, self::COLLIDING_PARTNER, 'Alpha Hospital');

        $source = $this->read('/api/v1/customers/'.$this->identityIn($this->alpha))['source'];

        self::assertSame([], $source['companies']);
        self::assertSame('Test', $source['connection']['name']);
    }

    /**
     * The same shared contact in both accounts, read by someone who holds a company in each.
     *
     * This case used to assert that NO account was named, and that was the right answer while a
     * counterparty identity was a bare Odoo id: two accounts held that id, the identity resolved
     * to no company row, and naming either would have been a guess. That withheld account name
     * was the one place in the whole platform that noticed a scope spanning two accounts — and
     * it withheld the NAME while every figure beside it was quietly merged.
     *
     * It is no longer a guess, and so no longer withheld. The identity IS the pair — the URL
     * carries `<connectionId>:<odooId>` — so the account is half of what the reader asked for,
     * and the two accounts' contacts are two counterparties with their own names and their own
     * pages rather than one merged row. Naming it is a strengthening: the reader is told more,
     * and what they are told is true.
     *
     * The disclosure rule is unchanged, and the case below it asserts the unchanged half: an
     * account the reader holds no company in is still not named, and its identity is not found.
     */
    #[Test]
    public function a_shared_contact_in_both_accounts_is_two_counterparties_each_naming_its_own(): void
    {
        $this->sharedPartner($this->alpha, self::COLLIDING_PARTNER, 'Alpha Hospital');
        $this->sharedPartner($this->beta, self::COLLIDING_PARTNER, 'Beta Hospital');

        $user = $this->reader([$this->alphaCompany->id, $this->betaCompany->id]);

        $alpha = $this->actingAs($user)
            ->getJson($this->acrossCompanies('/api/v1/customers/'.$this->identityIn($this->alpha)))
            ->assertOk()
            ->json('data');

        self::assertSame('Alpha Hospital', $alpha['name']);
        self::assertSame([], $alpha['source']['companies'], 'A shared contact is pinned to no company.');
        self::assertSame('Test', $alpha['source']['connection']['name']);
        self::assertNull($alpha['source']['connection_unavailable_reason']);

        $beta = $this->actingAs($user)
            ->getJson($this->acrossCompanies('/api/v1/customers/'.$this->identityIn($this->beta)))
            ->assertOk()
            ->json('data');

        self::assertSame('Beta Hospital', $beta['name'], 'The other account is the other business.');
        self::assertSame('Second account', $beta['source']['connection']['name']);
    }

    /**
     * An identity from an account the reader holds no company in is not found.
     *
     * The pair makes the account part of what is asked for, which is a disclosure question as
     * well as a correctness one: a reader must not learn that a second account exists by asking
     * for an identity in it. 404 and not 403, for the reason every `show()` here gives — the
     * status code must not become a directory of the other account.
     */
    #[Test]
    public function an_identity_in_an_account_the_reader_cannot_see_is_not_found(): void
    {
        $this->sharedPartner($this->alpha, self::COLLIDING_PARTNER, 'Alpha Hospital');
        $this->sharedPartner($this->beta, self::COLLIDING_PARTNER, 'Beta Hospital');

        $this->actingAs($this->reader([$this->alphaCompany->id]))
            ->getJson('/api/v1/customers/'.$this->identityIn($this->beta))
            ->assertNotFound();

        $this->actingAs($this->reader([$this->alphaCompany->id]))
            ->getJson('/api/v1/suppliers/'.$this->identityIn($this->beta))
            ->assertNotFound();
    }

    /**
     * The owner renames a company for display without touching Odoo. The record view is a
     * screen the owner reads, so it reads the name the owner chose.
     */
    #[Test]
    public function the_company_is_named_as_the_owner_renamed_it(): void
    {
        $this->alphaCompany->update(['display_name_override' => 'Premier Kuwait']);
        $order = $this->salesOrder($this->alpha, $this->alphaCompany, self::COLLIDING_ID, 'SO/ALPHA/0002');

        $source = $this->read('/api/v1/orders/'.$order->id)['source'];

        self::assertSame('Premier Kuwait', $source['companies'][0]['name']);
        self::assertSame('First Company', $source['companies'][0]['odoo_name']);
    }

    /**
     * One account, one company, one name. A document does not state its own filing twice, so
     * the payload says the two names coincide and the screens draw one line.
     */
    #[Test]
    public function a_company_named_after_its_account_is_not_said_twice(): void
    {
        $this->alpha->update(['name' => 'Premier Group']);
        $this->alphaCompany->update(['display_name_override' => 'premier group  ']);
        $order = $this->salesOrder($this->alpha, $this->alphaCompany, self::COLLIDING_ID, 'SO/ALPHA/0003');

        $source = $this->read('/api/v1/orders/'.$order->id)['source'];

        self::assertTrue($source['connection_matches_company']);
    }

    #[Test]
    public function two_different_names_are_both_worth_saying(): void
    {
        $order = $this->salesOrder($this->alpha, $this->alphaCompany, self::COLLIDING_ID, 'SO/ALPHA/0004');

        $source = $this->read('/api/v1/orders/'.$order->id)['source'];

        self::assertFalse($source['connection_matches_company']);
    }

    // ── What is not served ──────────────────────────────────────────────────────────────

    /**
     * The disclosure this is really about.
     *
     * A reader granted one company in Alpha opens an Alpha record. Beta exists, holds a record
     * with the same `odoo_id`, and is called "Second account". Nothing in the answer may say so
     * — not the connection name, not an id that names it, not anywhere in the body.
     */
    #[Test]
    public function another_accounts_name_is_nowhere_in_a_record_this_reader_may_see(): void
    {
        $order = $this->salesOrder($this->alpha, $this->alphaCompany, self::COLLIDING_ID, 'SO/ALPHA/0005');
        $this->salesOrder($this->beta, $this->betaCompany, self::COLLIDING_ID, 'SO/BETA/0005');

        $body = $this->actingAs($this->reader([$this->alphaCompany->id]))
            ->getJson('/api/v1/orders/'.$order->id)
            ->assertOk()
            ->json();

        $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        self::assertStringNotContainsString('Second account', $json, "another Odoo account's name reached a reader who holds nothing in it");
        self::assertStringNotContainsString('Beta First Company', $json);
        self::assertSame($this->alpha->id, $body['data']['source']['connection']['id']);
    }

    /**
     * The guard itself, with the collision arranged so that reading the column alone would
     * leak.
     *
     * The row names a company this reader holds and an account they do not. That is a row no
     * correct sync writes — but the name is served off the row's own `odoo_connection_id`, and
     * a lookup that trusts that column is one mis-stamped row away from naming an account the
     * reader holds nothing in. So the name is served only when the account is inside the
     * grant, and here it is not: the field is null and says which of the two reasons it is.
     */
    #[Test]
    public function a_record_stamped_with_an_account_outside_the_grant_is_served_without_its_name(): void
    {
        $order = $this->salesOrder($this->alpha, $this->alphaCompany, self::COLLIDING_ID, 'SO/ALPHA/0006');
        $order->forceFill(['odoo_connection_id' => $this->beta->id])->saveQuietly();

        $body = $this->actingAs($this->reader([$this->alphaCompany->id]))
            ->getJson('/api/v1/orders/'.$order->id)
            ->assertOk()
            ->json();

        $source = $body['data']['source'];

        self::assertNull($source['connection'], "an Odoo account outside the reader's grant was named");
        self::assertSame('not_permitted', $source['connection_unavailable_reason']);
        self::assertFalse($source['connection_matches_company']);
        self::assertStringNotContainsString(
            'Second account',
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
    }

    /**
     * The same guard on the identity path, which derives the account from the companies rather
     * than from a column: a company outside the grant must not contribute its account either.
     */
    #[Test]
    public function a_customer_naming_a_company_outside_the_grant_does_not_name_that_account(): void
    {
        $this->partner($this->alpha, $this->alphaCompany, self::COLLIDING_PARTNER, 'Alpha Hospital');
        // The same commercial id in the other account, under a different business. A reader of
        // Alpha must see neither the name nor the company.
        $this->partner($this->beta, $this->betaCompany, self::COLLIDING_PARTNER, 'Beta Hospital');

        $body = $this->actingAs($this->reader([$this->alphaCompany->id]))
            ->getJson('/api/v1/customers/'.$this->identityIn($this->alpha))
            ->assertOk()
            ->json();

        self::assertSame(['First Company'], array_column($body['data']['source']['companies'], 'name'));
        self::assertSame('Test', $body['data']['source']['connection']['name']);
        self::assertStringNotContainsString(
            'Second account',
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
    }

    /**
     * A narrowed selection still names the record's own company and account.
     *
     * This test was written to assert something stronger and does not: that a reader who has
     * narrowed the dashboard to one company still gets a record in the *other* one named,
     * because the resource reads `grantedIds()` rather than `ids()`. That scenario cannot be
     * reached through the API at all. `OrderController::show()` opens with
     * `abort_unless($this->companies->allows((int) $order->company_id), 404)`, and `allows()`
     * reads the selection, so a record outside the current selection is a 404 before any
     * resource runs; invoices, payments and products gate identically, and the identity path
     * takes its `company_ids` from `PartnerIdentity::profilesFor(..., $context->companyIds)`,
     * which is also the selection.
     *
     * So the `grantedIds()` choice is defence in depth and nothing more — correct, deliberate,
     * and not what makes any of these answers right. The docblocks in `RecordSourceResource`
     * say so in those words rather than claiming a behaviour the controllers make impossible.
     * What this test does hold is the narrower fact worth holding: narrowing the dashboard to
     * one company does not blank the source block of a record inside it.
     */
    #[Test]
    public function a_narrowed_selection_still_names_the_records_own_company_and_account(): void
    {
        $order = $this->salesOrder($this->alpha, $this->alphaSecond, self::COLLIDING_ID, 'SO/ALPHA/0007');

        $user = $this->reader([$this->alphaCompany->id, $this->alphaSecond->id]);

        $source = $this->actingAs($user)
            ->getJson('/api/v1/orders/'.$order->id.'?companies='.$this->alphaSecond->id)
            ->assertOk()
            ->json('data.source');

        self::assertSame(['Second Company'], array_column($source['companies'], 'name'));
        self::assertSame('Test', $source['connection']['name']);
    }

    /**
     * And the 404 that makes the stronger claim unreachable, asserted rather than assumed.
     *
     * Without this, the next reader of the test above has only a comment telling them the
     * scenario cannot happen. The controller's `allows()` check is the reason, so it is the
     * thing to pin: if it were ever relaxed to the grant, the resource's `grantedIds()` would
     * start to matter and this test would go red where it should.
     */
    #[Test]
    public function a_record_outside_the_current_selection_is_not_found_at_all(): void
    {
        $order = $this->salesOrder($this->alpha, $this->alphaSecond, self::COLLIDING_ID, 'SO/ALPHA/0008');

        $user = $this->reader([$this->alphaCompany->id, $this->alphaSecond->id]);

        $this->actingAs($user)
            ->getJson('/api/v1/orders/'.$order->id.'?companies='.$this->alphaCompany->id)
            ->assertNotFound()
            ->assertJson(['error' => 'not_found']);
    }

    // ── Fixtures ────────────────────────────────────────────────────────────────────────

    /** @param list<int> $companyIds */
    /**
     * The colliding partner as one account's counterparty: the pair, not the id both hold.
     *
     * An Odoo id names a partner only inside one Odoo database. These assertions used to pass
     * that bare id, which both accounts answer to, so none of them could tell a correct answer
     * from a merged one.
     */
    private function identityIn(OdooConnection $connection): string
    {
        return $connection->id.':'.self::COLLIDING_PARTNER;
    }

    private function reader(array $companyIds): User
    {
        return $this->userWith([
            Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_ORDER_DETAIL,
            Permissions::SALES_VIEW_CUSTOMERS,
            Permissions::PURCHASES_VIEW,
            Permissions::PRODUCTS_VIEW,
            Permissions::INVENTORY_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::REPORTS_VIEW_COMBINED,
        ], $companyIds);
    }

    /**
     * @return array<string, mixed>
     */
    private function read(string $url): array
    {
        return $this->actingAs($this->reader([$this->alphaCompany->id]))
            ->getJson($url)
            ->assertOk()
            ->json('data');
    }

    /**
     * Both of Alpha's companies, for the fixtures that deliberately span them.
     *
     * @return array<string, mixed>
     */
    private function readAcrossAlpha(string $url): array
    {
        $user = $this->reader([$this->alphaCompany->id, $this->alphaSecond->id]);

        return $this->actingAs($user)->getJson($this->acrossCompanies($url))->assertOk()->json('data');
    }

    private function salesOrder(OdooConnection $connection, Company $company, int $odooId, string $name): SalesOrder
    {
        return SalesOrder::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId,
            'company_id' => $company->id,
            'name' => $name,
            'partner_odoo_id' => self::COLLIDING_PARTNER,
            'commercial_partner_odoo_id' => self::COLLIDING_PARTNER,
            'partner_name' => 'A Customer',
            'date_order' => CarbonImmutable::parse('2026-06-10 09:00:00'),
            'state' => 'sale',
            'currency_code' => 'KWD',
            'amount_untaxed' => '100',
            'amount_tax' => '0',
            'amount_total' => '100',
            'company_currency_code' => 'KWD',
            'amount_untaxed_company' => '100',
            'amount_total_company' => '100',
            'synced_at' => now(),
        ]);
    }

    /** One order line, so that `$company` counts as selling `$product`. */
    private function sold(Product $product, Company $company, int $n): SalesOrderItem
    {
        $order = $this->salesOrder(
            $this->alpha,
            $company,
            self::COLLIDING_ID + $n,
            'SO/SELLS/'.$n,
        );

        return SalesOrderItem::query()->create([
            'odoo_connection_id' => $product->odoo_connection_id,
            'odoo_id' => 90000 + $n,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $company->id,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'product_brand_id' => null,
            'name' => $product->name,
            'product_uom_qty' => '1',
            'qty_delivered' => '1',
            'qty_invoiced' => '1',
            'price_unit' => '10.000',
            'discount' => '0',
            'price_subtotal' => '10.000',
            'price_tax' => '0',
            'price_total' => '10.000',
            'purchase_price' => '4.000',
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }

    private function purchaseOrder(OdooConnection $connection, Company $company, int $odooId, string $name): PurchaseOrder
    {
        return PurchaseOrder::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId,
            'company_id' => $company->id,
            'name' => $name,
            'partner_odoo_id' => self::COLLIDING_PARTNER,
            'partner_name' => 'A Supplier',
            'date_order' => CarbonImmutable::parse('2026-06-10 09:00:00'),
            'state' => 'purchase',
            'currency_code' => 'KWD',
            'amount_untaxed' => '100',
            'amount_tax' => '0',
            'amount_total' => '100',
            'company_currency_code' => 'KWD',
            'amount_total_company' => '100',
            'synced_at' => now(),
        ]);
    }

    private function shipment(OdooConnection $connection, Company $company, int $odooId, string $name): Shipment
    {
        return Shipment::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId,
            'company_id' => $company->id,
            'name' => $name,
            'partner_odoo_id' => self::COLLIDING_PARTNER,
            'partner_name' => 'A Customer',
            'picking_type_code' => 'outgoing',
            'state' => 'done',
            'scheduled_date' => CarbonImmutable::parse('2026-06-18 09:00:00'),
            'date_done' => CarbonImmutable::parse('2026-06-18 15:00:00'),
        ]);
    }

    private function invoice(OdooConnection $connection, Company $company, int $odooId, string $name): Invoice
    {
        return Invoice::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId,
            'company_id' => $company->id,
            'name' => $name,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'partner_odoo_id' => self::COLLIDING_PARTNER,
            'commercial_partner_odoo_id' => self::COLLIDING_PARTNER,
            'partner_name' => 'A Customer',
            'invoice_date' => '2026-06-10',
            'date' => '2026-06-10',
            'invoice_date_due' => '2026-07-10',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '100',
            'amount_tax' => '0',
            'amount_total' => '100',
            'amount_residual' => '100',
            'amount_untaxed_signed' => '100',
            'amount_total_signed' => '100',
            'amount_residual_signed' => '100',
            'synced_at' => now(),
        ]);
    }

    private function payment(OdooConnection $connection, Company $company, int $odooId, string $name): Payment
    {
        return Payment::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId,
            'company_id' => $company->id,
            'name' => $name,
            'payment_type' => 'inbound',
            'partner_type' => 'customer',
            'partner_odoo_id' => self::COLLIDING_PARTNER,
            'partner_name' => 'A Customer',
            'state' => 'paid',
            'date' => '2026-06-12',
            'amount' => '100',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'journal_type' => 'bank',
            'is_internal_transfer' => false,
            'is_reconciled' => true,
            'synced_at' => now(),
        ]);
    }

    private function product(OdooConnection $connection, ?Company $company, int $odooId, string $name): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId,
            'company_id' => $company?->id,
            'name' => $name,
            'default_code' => 'SKU-'.$odooId,
            'product_type' => 'product',
            'list_price' => '10',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    /** A contact Odoo shares between the companies of one database: no company of its own. */
    private function sharedPartner(OdooConnection $connection, int $identity, string $name): Partner
    {
        return $this->partner($connection, null, $identity, $name);
    }

    private function partner(
        OdooConnection $connection,
        ?Company $company,
        int $identity,
        string $name,
        bool $supplier = false,
        ?int $odooId = null,
    ): Partner {
        return Partner::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId ?? $identity,
            'commercial_partner_odoo_id' => $identity,
            'company_id' => $company?->id,
            'name' => $name,
            'is_company' => true,
            'is_customer' => ! $supplier,
            'is_supplier' => $supplier,
            'active' => true,
            'customer_rank' => $supplier ? 0 : 1,
            'supplier_rank' => $supplier ? 1 : 0,
            'synced_at' => now(),
        ]);
    }
}
