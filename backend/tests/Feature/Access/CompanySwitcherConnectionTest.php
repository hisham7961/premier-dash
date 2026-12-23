<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Models\Company;
use App\Models\OdooConnection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The Odoo account a company in the global switcher belongs to.
 *
 * V3 §7 describes the active scope as naming "one Odoo connection", then an authorised company
 * or an explicitly combined set, and asks for "company and source connection labels wherever
 * ambiguity is possible". `ScopeSelection` stores company ids and only company ids, which is
 * right — a company determines its connection, so no figure was ever computed against the
 * wrong account — but `CompanySummaryResource` sent nothing about the account, so the web
 * switcher and the handset filter sheet listed a reader's companies with no way to tell which
 * connected Odoo account each one sat in. Two accounts can hold companies whose names read as
 * one, and a reader with companies in both could not say "this account".
 *
 * So the resource names it. Which makes this a disclosure question as well as a labelling one,
 * for the same reason `RecordSourceResource` is: an Odoo account's NAME is itself a fact about
 * the owner's business, and a reader who holds no company in an account must not learn that it
 * exists or what it is called. Half of this file is therefore about what is NOT served, and
 * the fixtures are the two colliding accounts of `seedTwoConnections()`.
 */
final class CompanySwitcherConnectionTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $alpha;

    private OdooConnection $beta;

    private Company $alphaFirst;

    private Company $alphaSecond;

    private Company $betaFirst;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$alpha, $alphaFirst, $alphaSecond, $beta, $betaFirst] = $this->seedTwoConnections();

        $this->alpha = $alpha;
        $this->beta = $beta;
        $this->alphaFirst = $alphaFirst;
        $this->alphaSecond = $alphaSecond;
        $this->betaFirst = $betaFirst;
    }

    // ── What is served ──────────────────────────────────────────────────────────────────

    #[Test]
    public function the_company_list_names_the_odoo_account_each_company_belongs_to(): void
    {
        $user = $this->userWith(
            [Permissions::SALES_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->alphaFirst->id, $this->betaFirst->id],
        );

        $this->actingAs($user);
        $rows = $this->getJson($this->acrossCompanies('/api/v1/companies'))
            ->assertOk()
            ->json('data');

        $accounts = [];
        foreach ($rows as $row) {
            $accounts[$row['name']] = $row['odoo_connection'];
        }

        self::assertSame(
            ['id' => $this->alpha->id, 'name' => 'Test'],
            $accounts['First Company'],
            'the switcher groups its companies under this name',
        );
        self::assertSame(
            ['id' => $this->beta->id, 'name' => 'Second account'],
            $accounts['Beta First Company'],
        );
    }

    #[Test]
    public function the_signed_in_users_own_companies_carry_their_account_too(): void
    {
        // The web switcher reads `/auth/me`, not `/companies`: the list there is the reader's
        // whole grant rather than the narrowed selection, which is what a switcher needs.
        $user = $this->userWith(
            [Permissions::SALES_VIEW],
            [$this->alphaFirst->id, $this->betaFirst->id],
        );

        $this->actingAs($user);
        $companies = $this->getJson('/api/v1/auth/me')->assertOk()->json('user.companies');

        self::assertSame(
            ['Test', 'Second account'],
            array_column(array_column($companies, 'odoo_connection'), 'name'),
        );
    }

    #[Test]
    public function two_companies_of_one_account_report_the_same_account(): void
    {
        // Which is what makes them one group in the switcher rather than two.
        $user = $this->userWith(
            [Permissions::SALES_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->alphaFirst->id, $this->alphaSecond->id],
        );

        $this->actingAs($user);
        $companies = $this->getJson('/api/v1/auth/me')->assertOk()->json('user.companies');

        self::assertCount(2, $companies);
        self::assertSame(
            [$this->alpha->id, $this->alpha->id],
            array_column(array_column($companies, 'odoo_connection'), 'id'),
        );
    }

    // ── What is not served ──────────────────────────────────────────────────────────────

    /**
     * `/auth/me` also says where the figures come from, account by account, and used to name every
     * account there is to whoever was signed in. The badge beside it speaks of the same accounts: one
     * that shows demonstration data makes nobody else's figures invented.
     */
    #[Test]
    public function where_the_figures_come_from_names_no_account_they_hold_nothing_in(): void
    {
        config(['premier.demo_mode' => false]);
        $this->alpha->forceFill(['provider' => 'json2'])->save();
        $everybody = [
            'one account' => [[Permissions::SALES_VIEW], [$this->alphaFirst->id], ['Test'], false],
            'the other' => [[Permissions::SALES_VIEW], [$this->betaFirst->id], ['Second account'], true],
            'both' => [[Permissions::SALES_VIEW], [$this->alphaFirst->id, $this->betaFirst->id], ['Test', 'Second account'], true],
            'neither' => [[Permissions::SALES_VIEW], [], [], false],
            // Whoever looks after the accounts has them all on one page anyway.
            'neither, and looks after them' => [[Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_ODOO], [], ['Test', 'Second account'], true],
        ];

        foreach ($everybody as $who => [$permissions, $companies, $named, $demo]) {
            $told = $this->actingAs($this->userWith($permissions, $companies))->getJson('/api/v1/auth/me')->assertOk();

            self::assertSame([$named, $demo], [array_column($told->json('data_source.connections'), 'name'), $told->json('demo_mode')], $who);

            foreach (array_diff(['Test', 'Second account'], $named) as $other) {
                self::assertStringNotContainsString('"'.$other.'"', (string) $told->getContent(), "{$who} is told of {$other}");
            }
        }
    }

    #[Test]
    public function a_reader_with_one_account_is_never_told_the_other_exists(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->alphaFirst->id]);

        $this->actingAs($user);

        $rows = [
            '/api/v1/auth/me' => $this->getJson('/api/v1/auth/me')->assertOk()->json('user.companies'),
            // No `companies=all` here: this reader holds one company and may not combine, so
            // the silent request is the one they actually make.
            '/api/v1/companies' => $this->getJson('/api/v1/companies')->assertOk()->json('data'),
        ];

        foreach ($rows as $url => $companies) {
            $named = json_encode($companies, JSON_THROW_ON_ERROR);

            self::assertStringNotContainsString(
                'Second account',
                $named,
                "an account the reader holds nothing in was named by {$url}",
            );
            self::assertStringNotContainsString('Beta First Company', $named);
            self::assertSame(
                [$this->alpha->id],
                array_values(array_unique(array_column(array_column($companies, 'odoo_connection'), 'id'))),
                "{$url} named an account id outside the reader's grant",
            );
        }
    }

    #[Test]
    public function the_account_of_a_company_whose_access_was_revoked_goes_with_it(): void
    {
        $user = $this->userWith(
            [Permissions::SALES_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->alphaFirst->id, $this->betaFirst->id],
        );

        $user->companies()->sync([$this->alphaFirst->id]);

        $this->actingAs($user->fresh(['companies']));
        $companies = $this->getJson('/api/v1/auth/me')->assertOk()->json('user.companies');

        self::assertSame(
            ['Test'],
            array_column(array_column($companies, 'odoo_connection'), 'name'),
            'the account was named through a company the reader no longer holds',
        );
    }

    #[Test]
    public function an_account_is_named_by_its_own_name_and_never_by_its_address(): void
    {
        // The connection row carries `base_url`, and a live Odoo hostname is not something any
        // client needs or may have. Only the id and the name leave the server.
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->alphaFirst->id]);

        $this->actingAs($user);
        $row = $this->getJson('/api/v1/auth/me')->assertOk()->json('user.companies.0');

        self::assertSame(['id', 'name'], array_keys($row['odoo_connection']));
        self::assertStringNotContainsString(
            'odoo.example',
            json_encode($row, JSON_THROW_ON_ERROR),
        );
    }

    #[Test]
    public function the_account_name_costs_no_query_per_company(): void
    {
        /*
         * `CompanySummaryResource::connectionName()` falls back to an explicit query when the
         * relation was not eager-loaded, so a path that forgets it still answers — it simply
         * answers with one more query per company. `/auth/me` and the login response are the
         * two paths that forgot, and they are also the two that run on every single request a
         * client makes at start-up.
         *
         * Counted rather than asserted on the shape of a `load()` call, because the point is
         * the query count and a future refactor is free to reach it another way.
         */
        $user = $this->userWith(
            [Permissions::SALES_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->alphaFirst->id, $this->alphaSecond->id, $this->betaFirst->id],
        );

        $this->actingAs($user);

        // Only this resource's own read of the account — the two columns it asks for. The
        // `/auth/me` body also carries `data_source`, which queries the connections table for
        // reasons of its own, and counting those would make this test about something else.
        $nameReads = 0;
        DB::listen(function (QueryExecuted $query) use (&$nameReads): void {
            if (str_contains($query->sql, 'odoo_connections') && str_contains($query->sql, '"id", "name"')) {
                $nameReads++;
            }
        });

        $companies = $this->getJson('/api/v1/auth/me')->assertOk()->json('user.companies');

        self::assertCount(3, $companies);
        $named = array_column(array_column($companies, 'odoo_connection'), 'name');
        sort($named);
        // Every company still carries its own account's name; the order is the next test's.
        self::assertSame(['Second account', 'Test', 'Test'], $named);
        self::assertSame(
            1,
            $nameReads,
            'three companies named their account in '.$nameReads.' reads; one eager load answers all of them',
        );
    }

    #[Test]
    public function the_switchers_companies_arrive_in_the_owners_own_order(): void
    {
        // Both clients group this list under the account each company belongs to and draw it in
        // the order it arrives, so the order has to be the owner's `sequence` rather than
        // whichever row of the grant table was written first.
        $this->alphaFirst->update(['sequence' => 30]);
        $this->alphaSecond->update(['sequence' => 20]);
        $this->betaFirst->update(['sequence' => 10]);

        $user = $this->userWith(
            [Permissions::SALES_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->alphaFirst->id, $this->alphaSecond->id, $this->betaFirst->id],
        );

        $this->actingAs($user);
        $companies = $this->getJson('/api/v1/auth/me')->assertOk()->json('user.companies');

        self::assertSame(
            ['Beta First Company', 'Second Company', 'First Company'],
            array_column($companies, 'name'),
        );
    }
}
