<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Analytics\Kpi\CounterpartyKey;
use App\Domain\Analytics\Kpi\PartnerIdentity;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\OdooConnection;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The shared contact, across two connected Odoo accounts.
 *
 * `partners.company_id` is nullable on purpose: Odoo lets a `res.partner` be shared by every
 * company of one database, and such a row mirrors with no company. Every counterparty query
 * therefore reads `company_id IN (…) OR company_id IS NULL`, because a hospital shared across
 * a group's three companies must still be found by a reader holding one of them.
 *
 * That `OR` is right inside one account and wrong across two. A second connected account has
 * its own shared contacts, also with `company_id` NULL, and the `IS NULL` branch does not
 * distinguish them — so the predicate reached every shared contact in the installation, and a
 * reader with no company in scope at all matched *only* that branch, which is to say every
 * shared contact of every account. {@see PartnerIdentity} is where
 * all five of those queries live, and it carried no connection predicate.
 *
 * V3 §4 forbids merging records on overlapping Odoo ids and §58 forbids relying on anything but
 * structure for the boundary; the fixture here is the collision itself. Both accounts hold a
 * shared contact at the same `odoo_id`, with a different business behind it. Nothing below
 * proves isolation unless those ids actually clash, so they do.
 *
 * @see CrossConnectionLinkTest for the same boundary proved through the document endpoints.
 */
final class PartnerIdentityIsolationTest extends TestCase
{
    use RefreshDatabase;

    /** Held by a shared contact in BOTH accounts. The collision is the point. */
    private const SHARED_ODOO_ID = 4242;

    /** Inside the default reporting window of every list this file reads. */
    private const TRADED_ON = '2026-12-10';

    private OdooConnection $alpha;

    private OdooConnection $beta;

    private Company $alphaCompany;

    private Company $betaCompany;

    private PartnerIdentity $identity;

    protected function setUp(): void
    {
        parent::setUp();

        // Read ten days after the one day both accounts traded on, whenever the test is run.
        $this->travelTo(CarbonImmutable::parse(self::TRADED_ON.' 09:00:00')->addDays(10));

        [$alpha, $alphaFirst, , $beta, $betaFirst] = $this->seedTwoConnections();

        $this->alpha = $alpha;
        $this->beta = $beta;
        $this->alphaCompany = $alphaFirst;
        $this->betaCompany = $betaFirst;

        /*
         * The same Odoo id in both databases, shared across companies in each, different parties.
         *
         * Beta's row is inserted FIRST, and the order is load-bearing. `heads()` resolves one
         * display row per identity with `DISTINCT ON (…) … ORDER BY is_company DESC, id`, so when
         * two accounts hold the same identity the lower `id` wins. Seeding Alpha first lets an
         * unscoped query still answer an Alpha reader with Alpha's own row — the leak is there and
         * the fixture hides it. Seeded this way round, a missing connection predicate puts Beta's
         * name on Alpha's counterparty, which is what the leak actually does.
         */
        $this->sharedPartner($this->beta, 'Beta Shared Hospital');
        $this->sharedPartner($this->alpha, 'Alpha Shared Hospital');

        $this->identity = app(PartnerIdentity::class);
    }

    // ── The five queries ───────────────────────────────────────────────────────────────

    /** The display row a document joins to, to put a name on a counterparty. */
    #[Test]
    public function heads_does_not_return_the_other_accounts_shared_contact(): void
    {
        $names = $this->identity->heads([$this->alphaCompany->id])->pluck('display_name')->all();

        self::assertContains('Alpha Shared Hospital', $names);
        self::assertNotContains('Beta Shared Hospital', $names, "Beta's shared contact was named to an Alpha reader");
    }

    /** One row per contact — the join `purchase.order` needs, which has no commercial column. */
    #[Test]
    public function contacts_does_not_return_the_other_accounts_shared_contact(): void
    {
        $names = $this->identity->contacts([$this->alphaCompany->id])->pluck('display_name')->all();

        self::assertContains('Alpha Shared Hospital', $names);
        self::assertNotContains('Beta Shared Hospital', $names, "Beta's shared contact was named to an Alpha reader");
    }

    /**
     * Search is the easiest way to reach for a name you were never shown.
     *
     * Both rows match "Shared Hospital", so a connection-blind `matching()` returns both
     * identities — and because the ids collide, the caller cannot even tell them apart.
     */
    #[Test]
    public function matching_does_not_find_the_other_accounts_shared_contact(): void
    {
        $alphaOnly = $this->identity->matching([$this->alphaCompany->id], 'Beta Shared');

        self::assertSame([], $alphaOnly, "Alpha's reader searched up Beta's shared contact");

        /*
         * The identity returned names its account. This assertion used to read
         * `[self::SHARED_ODOO_ID]`, which passed while the identity was the bare Odoo id — and
         * that id is the one both accounts hold, so the assertion could not tell a correct answer
         * from a merged one. Naming the pair is what makes it able to.
         */
        self::assertSame(
            [$this->alpha->id.':'.self::SHARED_ODOO_ID],
            $this->identity->matching([$this->alphaCompany->id], 'Alpha Shared'),
            'the reader lost their own shared contact',
        );
    }

    /**
     * The profile is the disclosure itself: name, email, phone, city, VAT.
     *
     * Asserted from both sides, because a leak that folds two accounts' rows into one profile
     * shows up differently depending on which row sorts first — one reader gets the other's
     * name outright, the other keeps its name and silently gains a contact and an email.
     */
    #[Test]
    public function profiles_for_does_not_disclose_the_other_accounts_shared_contact(): void
    {
        $alphaKey = $this->alphaIdentity();
        $betaKey = $this->betaIdentity();

        $alpha = $this->identity->profilesFor([(string) $alphaKey], [$this->alphaCompany->id]);

        self::assertArrayHasKey((string) $alphaKey, $alpha);
        self::assertSame('Alpha Shared Hospital', $alpha[(string) $alphaKey]['name']);
        self::assertSame('alpha@shared.invalid', $alpha[(string) $alphaKey]['email']);
        self::assertSame('VAT-'.$this->alpha->id, $alpha[(string) $alphaKey]['vat']);
        self::assertSame(1, $alpha[(string) $alphaKey]['contacts'], "Beta's row was folded into Alpha's profile");

        $beta = $this->identity->profilesFor([(string) $betaKey], [$this->betaCompany->id]);

        self::assertSame('Beta Shared Hospital', $beta[(string) $betaKey]['name']);
        self::assertSame('beta@shared.invalid', $beta[(string) $betaKey]['email']);
        self::assertSame(1, $beta[(string) $betaKey]['contacts'], "Alpha's row was folded into Beta's profile");
    }

    /**
     * The contact set a payment or purchase order is filtered by.
     *
     * A leak here is not only a name: it widens a `whereIn` over document ids, so another
     * account's branch contacts become part of this counterparty's money.
     */
    #[Test]
    public function contacts_under_does_not_return_the_other_accounts_branches(): void
    {
        $this->branch($this->alpha, odooId: 5001, name: 'Alpha Ward A');
        $this->branch($this->beta, odooId: 5002, name: 'Beta Ward B');

        $alpha = $this->identity->contactsUnder($this->alphaIdentity(), [$this->alphaCompany->id]);
        sort($alpha);

        self::assertSame([self::SHARED_ODOO_ID, 5001], $alpha, "Alpha's counterparty is its own contact and its own ward");
        self::assertNotContains(5002, $alpha, "Beta's branch was folded into Alpha's counterparty");
    }

    // ── The empty scope ────────────────────────────────────────────────────────────────

    /**
     * No company in scope must mean no counterparty, not every shared contact there is.
     *
     * This is the direction the bug ran worst. `whereIn('company_id', [])` matches nothing, so
     * the `OR company_id IS NULL` branch was the only one left standing, and a reader with an
     * empty scope — a revoked account, a queued job that lost its context, a connection with no
     * company selected — read the shared contacts of every account at once.
     */
    #[Test]
    public function an_empty_company_scope_resolves_no_counterparty_at_all(): void
    {
        self::assertSame([], $this->identity->heads([])->pluck('display_name')->all());
        self::assertSame([], $this->identity->contacts([])->pluck('display_name')->all());
        self::assertSame([], $this->identity->matching([], 'Shared'));
        self::assertSame([], $this->identity->profilesFor([(string) $this->alphaIdentity()], []));
        self::assertSame([self::SHARED_ODOO_ID], $this->identity->contactsUnder($this->alphaIdentity(), []));
    }

    /**
     * `contactsUnder` keeps the identity itself on an empty scope, and that is not a leak.
     *
     * It is an id the caller already holds and already passed in; every query it then feeds is
     * scoped by connection and company in its own right. Returning an empty set instead would
     * silently drop a document whose partner row has not been mirrored yet — the understatement
     * the method's own docblock exists to prevent. What matters is that it adds nothing.
     */
    #[Test]
    public function contacts_under_adds_nothing_to_an_empty_scope(): void
    {
        $this->branch($this->alpha, odooId: 5001, name: 'Alpha Ward A');
        $this->branch($this->beta, odooId: 5002, name: 'Beta Ward B');

        self::assertSame([self::SHARED_ODOO_ID], $this->identity->contactsUnder($this->alphaIdentity(), []));
    }

    // ── The memo ───────────────────────────────────────────────────────────────────────

    /**
     * The per-request memo is keyed by connection, not by identity alone.
     *
     * `contactsUnder` caches its answer for the life of the request. Keyed on the identity by
     * itself, the first caller's scope would be served to the second — so one reader asking
     * about counterparty 4242 in Alpha would hand its contact set to a reader asking about
     * counterparty 4242 in Beta. Both orders are tried because a cache bug is usually only
     * wrong in one of them.
     */
    #[Test]
    public function the_memo_does_not_serve_one_accounts_answer_to_the_other(): void
    {
        $this->branch($this->alpha, odooId: 5001, name: 'Alpha Ward A');
        $this->branch($this->beta, odooId: 5002, name: 'Beta Ward B');

        $first = app(PartnerIdentity::class);
        self::assertNotContains(5002, $first->contactsUnder($this->alphaIdentity(), [$this->alphaCompany->id]));
        self::assertNotContains(5001, $first->contactsUnder($this->betaIdentity(), [$this->betaCompany->id]));

        $second = app(PartnerIdentity::class);
        self::assertNotContains(5001, $second->contactsUnder($this->betaIdentity(), [$this->betaCompany->id]));
        self::assertNotContains(5002, $second->contactsUnder($this->alphaIdentity(), [$this->alphaCompany->id]));
    }

    // ── The combined scope: the one configuration in which the KEY collides ────────────

    /**
     * Two accounts, one reader, both counterparties — end to end through the HTTP surface.
     *
     * The eight cases above all call the queries with ONE company, which is to say one
     * connection. The row filter is the only thing they can be wrong about in that
     * configuration, and the row filter was already right. The **grouping key** is only ever
     * wrong when one scope spans two accounts, and nothing above builds that scope — which is
     * how a total collision (5,700 of 5,700 distinct partner identities on the owner's own
     * benchmark dataset) survived a discovery round and two audits with this file passing 8/8.
     *
     * Reachability: `companies=all` plus `reports.view_combined`, which an owner always clears
     * because `User::hasPermission()` short-circuits on `is_owner`. One deliberate click in the
     * company switcher, and sticky for every silent request afterwards.
     *
     * Every assertion is on a VALUE or a NAME, never on a row count. `assertCount(2)` passes
     * just as happily on two rows of the wrong money, and a count of 1 was not what made this
     * dangerous — the 1,350.000 under the wrong name was.
     */
    #[Test]
    public function a_scope_spanning_two_accounts_keeps_both_counterparties_apart(): void
    {
        $this->seedPermissions();

        // KWD 100 of confirmed order to "the same" partner in each account; an unpaid posted
        // customer invoice of 900 in Alpha and 450 in Beta; a confirmed purchase order of 250 and
        // 550. The figures differ per account on purpose: a merge is then visible as a sum.
        $this->order($this->alpha, $this->alphaCompany, 'SO/A', '100');
        $this->order($this->beta, $this->betaCompany, 'SO/B', '100');
        $this->invoice($this->alpha, $this->alphaCompany, 'INV/A', 'out_invoice', '900');
        $this->invoice($this->beta, $this->betaCompany, 'INV/B', 'out_invoice', '450');
        $this->purchaseOrder($this->alpha, $this->alphaCompany, 'PO/A', '250');
        $this->purchaseOrder($this->beta, $this->betaCompany, 'PO/B', '550');

        Sanctum::actingAs($this->userWithEverything([$this->alphaCompany->id, $this->betaCompany->id]));

        // ── heads(): two display rows, named for their own accounts ────────────────────
        $heads = $this->identity
            ->heads([$this->alphaCompany->id, $this->betaCompany->id])
            ->pluck('display_name', 'identity')
            ->all();

        self::assertSame(
            [
                (string) $this->alphaIdentity() => 'Alpha Shared Hospital',
                (string) $this->betaIdentity() => 'Beta Shared Hospital',
            ],
            $heads,
            'Keyed on the bare Odoo id this returned ONE row named "Beta Shared Hospital" — '
            .'whichever account synced first — with both businesses behind it.',
        );

        // ── profilesFor(): one profile per account, each with its OWN email and VAT ────
        $profiles = $this->identity->profilesFor(
            [(string) $this->alphaIdentity(), (string) $this->betaIdentity()],
            [$this->alphaCompany->id, $this->betaCompany->id],
        );

        self::assertSame('Alpha Shared Hospital', $profiles[(string) $this->alphaIdentity()]['name']);
        self::assertSame('alpha@shared.invalid', $profiles[(string) $this->alphaIdentity()]['email']);
        self::assertSame('VAT-'.$this->alpha->id, $profiles[(string) $this->alphaIdentity()]['vat']);
        self::assertSame(1, $profiles[(string) $this->alphaIdentity()]['contacts']);

        self::assertSame('Beta Shared Hospital', $profiles[(string) $this->betaIdentity()]['name']);
        self::assertSame('beta@shared.invalid', $profiles[(string) $this->betaIdentity()]['email']);
        self::assertSame('VAT-'.$this->beta->id, $profiles[(string) $this->betaIdentity()]['vat']);
        self::assertSame(1, $profiles[(string) $this->betaIdentity()]['contacts']);

        // ── GET /customers: the open balances stay 900 and 450, and 1350 never appears ─
        $customers = $this->getJson($this->acrossCompanies('/api/v1/customers?view=all&sort=name&direction=asc'))
            ->assertOk()
            ->json('data');

        $balances = $this->figures($customers, 'open_balance');

        self::assertSame(
            [
                'Alpha Shared Hospital' => '900.000',
                'Beta Shared Hospital' => '450.000',
            ],
            $balances,
            'One business is owed 900 and another 450. A single row of 1350.000 under one of '
            .'their names is a debt an owner chases a payment on.',
        );
        self::assertNotContains('1350.000', $balances, 'the two accounts were added together');

        self::assertSame(
            ['Alpha Shared Hospital' => '100.000', 'Beta Shared Hospital' => '100.000'],
            $this->figures($customers, 'revenue'),
            'Each account traded 100. One row of 200 is revenue from a customer that account '
            .'has never traded with.',
        );

        // The id a client follows is the pair, so the two rows address two different pages.
        self::assertSame(
            [(string) $this->alphaIdentity(), (string) $this->betaIdentity()],
            array_column($customers, 'id'),
        );

        // ── GET /suppliers: 250 and 550, never 800 ────────────────────────────────────
        $suppliers = $this->getJson($this->acrossCompanies('/api/v1/suppliers?sort=name&direction=asc'))
            ->assertOk()
            ->json('data');

        $committed = $this->figures($suppliers, 'committed');

        self::assertSame(
            [
                'Alpha Shared Hospital' => '250.000',
                'Beta Shared Hospital' => '550.000',
            ],
            $committed,
            'The supplier side was reproduced, not inferred: one row of 800.000 over two orders.',
        );
        self::assertNotContains('800.000', $committed, 'the two accounts were added together');

        // ── GET /customers/{customer}: the page is one account's, and says which ──────
        $page = $this->getJson($this->acrossCompanies('/api/v1/customers/'.$this->alphaIdentity()))
            ->assertOk()
            ->json('data');

        self::assertSame('Alpha Shared Hospital', $page['name']);
        self::assertSame('900.000', $page['open_balance']['value']);
        self::assertSame($this->alpha->id, $page['source']['connection']['id'] ?? null);

        // Not the other account's page, and not a merge of the two.
        self::assertSame(
            'Beta Shared Hospital',
            $this->getJson($this->acrossCompanies('/api/v1/customers/'.$this->betaIdentity()))
                ->assertOk()
                ->json('data.name'),
        );
    }

    /**
     * A bare Odoo id is not an identity and is refused rather than read as "either account".
     *
     * The route constraint takes the first of these and the controller's parse takes the rest.
     * Both matter: a client that kept sending the old shape must get a 404, never a page
     * assembled from whichever account happened to answer.
     */
    #[Test]
    public function an_id_that_does_not_name_an_account_is_not_a_customer(): void
    {
        $this->seedPermissions();

        Sanctum::actingAs($this->userWithEverything([$this->alphaCompany->id, $this->betaCompany->id]));

        foreach ([(string) self::SHARED_ODOO_ID, '0:4242', $this->alpha->id.':', ':4242', 'all:4242'] as $id) {
            $this->getJson($this->acrossCompanies('/api/v1/customers/'.$id))
                ->assertNotFound();
            $this->getJson($this->acrossCompanies('/api/v1/suppliers/'.$id))
                ->assertNotFound();
        }
    }

    // ── Helpers ────────────────────────────────────────────────────────────────────────

    /**
     * A response's money figures, keyed by the row's name.
     *
     * Keyed by name rather than indexed, so the assertion says which business the figure
     * belongs to. An indexed comparison passes when two rows are right and swapped, and fails
     * unreadably when one name is wrong.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, ?string>
     */
    private function figures(array $rows, string $field): array
    {
        $out = [];

        foreach ($rows as $row) {
            $out[(string) $row['name']] = $row[$field]['value'] ?? null;
        }

        ksort($out);

        return $out;
    }

    /** A confirmed sales order to the shared contact, in one account. */
    private function order(OdooConnection $connection, Company $company, string $number, string $net): void
    {
        SalesOrder::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => crc32($number),
            'company_id' => $company->id,
            'name' => $number,
            'partner_odoo_id' => self::SHARED_ODOO_ID,
            'commercial_partner_odoo_id' => self::SHARED_ODOO_ID,
            'partner_name' => 'Shared Hospital',
            'date_order' => CarbonImmutable::parse(self::TRADED_ON.' 09:00:00'),
            'state' => 'sale',
            'currency_code' => 'KWD',
            'amount_untaxed' => $net,
            'amount_tax' => '0',
            'amount_total' => $net,
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
            'amount_untaxed_company' => $net,
            'amount_total_company' => $net,
        ]);
    }

    /** An unpaid posted invoice to the shared contact, in one account. */
    private function invoice(
        OdooConnection $connection,
        Company $company,
        string $number,
        string $moveType,
        string $total,
    ): void {
        Invoice::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => crc32($number),
            'company_id' => $company->id,
            'name' => $number,
            'partner_odoo_id' => self::SHARED_ODOO_ID,
            'commercial_partner_odoo_id' => self::SHARED_ODOO_ID,
            'partner_name' => 'Shared Hospital',
            'move_type' => $moveType,
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'invoice_date' => self::TRADED_ON,
            'date' => self::TRADED_ON,
            'invoice_date_due' => CarbonImmutable::parse(self::TRADED_ON)->addDays(30)->toDateString(),
            'currency_code' => 'KWD',
            'amount_untaxed' => $total,
            'amount_tax' => '0',
            'amount_total' => $total,
            'amount_untaxed_signed' => $total,
            'amount_total_signed' => $total,
            'amount_residual' => $total,
            'amount_residual_signed' => $total,
            // KWD on both sides so no exchange rate is needed to add these up. The accounts'
            // own currencies differ in `seedTwoConnections`, and a missing rate would make the
            // figures unavailable rather than wrong — which would hide the defect, not show it.
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
        ]);
    }

    /** A confirmed purchase order to the shared contact, in one account. */
    private function purchaseOrder(OdooConnection $connection, Company $company, string $number, string $net): void
    {
        PurchaseOrder::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => crc32($number),
            'company_id' => $company->id,
            'name' => $number,
            'partner_odoo_id' => self::SHARED_ODOO_ID,
            'partner_name' => 'Shared Hospital',
            'date_order' => CarbonImmutable::parse(self::TRADED_ON.' 09:00:00'),
            'state' => 'purchase',
            'currency_code' => 'KWD',
            'amount_untaxed' => $net,
            'amount_tax' => '0',
            'amount_total' => $net,
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
        ]);
    }

    /** The shared contact as Alpha's counterparty: the pair, not the id both accounts hold. */
    private function alphaIdentity(): CounterpartyKey
    {
        return CounterpartyKey::of($this->alpha->id, self::SHARED_ODOO_ID);
    }

    /** The same Odoo id in the other account, which is a different counterparty. */
    private function betaIdentity(): CounterpartyKey
    {
        return CounterpartyKey::of($this->beta->id, self::SHARED_ODOO_ID);
    }

    /**
     * A contact Odoo shares across every company of one database: `company_id` NULL.
     *
     * Written through the query builder rather than the model so the global company scope plays
     * no part in building the fixture — the fixture has to exist whatever the scope would allow.
     */
    private function sharedPartner(OdooConnection $connection, string $name): void
    {
        $this->insertPartner($connection, [
            'odoo_id' => self::SHARED_ODOO_ID,
            'company_id' => null,
            'commercial_partner_odoo_id' => null,
            'name' => $name,
            'display_name' => $name,
            'is_company' => true,
            'email' => strtolower(explode(' ', $name)[0]).'@shared.invalid',
            'city' => explode(' ', $name)[0].' City',
            'vat' => 'VAT-'.$connection->id,
        ]);
    }

    /** A branch under the shared contact — a ward, a store, a delivery address. */
    private function branch(OdooConnection $connection, int $odooId, string $name): void
    {
        $this->insertPartner($connection, [
            'odoo_id' => $odooId,
            'company_id' => null,
            'commercial_partner_odoo_id' => self::SHARED_ODOO_ID,
            'name' => $name,
            'display_name' => $name,
            'is_company' => false,
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function insertPartner(OdooConnection $connection, array $attributes): void
    {
        Partner::query()->insert([
            'odoo_connection_id' => $connection->id,
            'is_customer' => true,
            'is_supplier' => false,
            'customer_rank' => 1,
            'supplier_rank' => 0,
            'active' => true,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
            ...$attributes,
        ]);
    }
}
