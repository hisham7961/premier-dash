<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Analytics\Kpi\PartnerIdentity;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    private OdooConnection $alpha;

    private OdooConnection $beta;

    private Company $alphaCompany;

    private Company $betaCompany;

    private PartnerIdentity $identity;

    protected function setUp(): void
    {
        parent::setUp();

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
        self::assertSame(
            [self::SHARED_ODOO_ID],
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
        $alpha = $this->identity->profilesFor([self::SHARED_ODOO_ID], [$this->alphaCompany->id]);

        self::assertArrayHasKey(self::SHARED_ODOO_ID, $alpha);
        self::assertSame('Alpha Shared Hospital', $alpha[self::SHARED_ODOO_ID]['name']);
        self::assertSame('alpha@shared.invalid', $alpha[self::SHARED_ODOO_ID]['email']);
        self::assertSame('VAT-'.$this->alpha->id, $alpha[self::SHARED_ODOO_ID]['vat']);
        self::assertSame(1, $alpha[self::SHARED_ODOO_ID]['contacts'], "Beta's row was folded into Alpha's profile");

        $beta = $this->identity->profilesFor([self::SHARED_ODOO_ID], [$this->betaCompany->id]);

        self::assertSame('Beta Shared Hospital', $beta[self::SHARED_ODOO_ID]['name']);
        self::assertSame('beta@shared.invalid', $beta[self::SHARED_ODOO_ID]['email']);
        self::assertSame(1, $beta[self::SHARED_ODOO_ID]['contacts'], "Alpha's row was folded into Beta's profile");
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

        $alpha = $this->identity->contactsUnder(self::SHARED_ODOO_ID, [$this->alphaCompany->id]);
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
        self::assertSame([], $this->identity->profilesFor([self::SHARED_ODOO_ID], []));
        self::assertSame([self::SHARED_ODOO_ID], $this->identity->contactsUnder(self::SHARED_ODOO_ID, []));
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

        self::assertSame([self::SHARED_ODOO_ID], $this->identity->contactsUnder(self::SHARED_ODOO_ID, []));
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
        self::assertNotContains(5002, $first->contactsUnder(self::SHARED_ODOO_ID, [$this->alphaCompany->id]));
        self::assertNotContains(5001, $first->contactsUnder(self::SHARED_ODOO_ID, [$this->betaCompany->id]));

        $second = app(PartnerIdentity::class);
        self::assertNotContains(5001, $second->contactsUnder(self::SHARED_ODOO_ID, [$this->betaCompany->id]));
        self::assertNotContains(5002, $second->contactsUnder(self::SHARED_ODOO_ID, [$this->alphaCompany->id]));
    }

    // ── Helpers ────────────────────────────────────────────────────────────────────────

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
