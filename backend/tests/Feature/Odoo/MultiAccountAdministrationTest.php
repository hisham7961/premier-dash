<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Access\Permissions;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\Partner;
use App\Models\SyncError;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Administering more than one Odoo account.
 *
 * The server has always supported several: `odoo_connections` is a list, each account has its
 * own credentials, health, circuit breaker and queue lane, and `companies` hangs off the
 * account that was read to discover them. The administration screen did not. It addressed one
 * connection through a hardcoded id, so a second account could be created through the API and
 * then never seen, tested, re-keyed or disabled again.
 *
 * The screen is now a list of accounts, which puts three obligations on this endpoint, and
 * they are what this test is about:
 *
 *  - Every account is listed, and every account is addressable on its own. Administering one
 *    must not reach the other — not its settings, not its key, not its health.
 *  - Each account's companies are listed UNDER that account and nowhere else. The fixtures
 *    give both accounts companies with the same `odoo_id`, because two Odoo databases both
 *    number their first company 1 and nothing in the number says which database it came from.
 *  - Nothing the screen now reads is reachable without `admin.manage_odoo`, and no part of it
 *    carries key material.
 *
 * {@see ConnectionRetentionTest} covers the removal workflow itself; what is asserted here is
 * that the guard still refuses through the path the screen now calls, because a screen that
 * offers a delete button is a screen that will have it pressed.
 */
final class MultiAccountAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-horse-battery-staple';

    #[Test]
    public function both_accounts_are_listed_with_their_own_health_and_their_own_key(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        $alpha->setApiKey('alpha-key-long-enough-00000-1111');
        $alpha->api_key_expires_at = now()->addDays(71);
        $alpha->health_state = 'healthy';
        $alpha->save();

        // The second account's key expires on a different day, which is the whole point: with
        // several accounts there is no such thing as "the key's expiry date".
        $beta->setApiKey('beta-key-long-enough-00000-2222');
        $beta->api_key_expires_at = now()->addDays(9);
        $beta->health_state = 'degraded';
        $beta->save();

        $response = $this->actingAs($this->admin())->getJson('/api/v1/admin/odoo')->assertOk();

        self::assertSame([$alpha->id, $beta->id], $response->json('data.*.id'));
        self::assertSame(['1111', '2222'], $response->json('data.*.api_key.last_four'));
        self::assertSame([71, 9], $response->json('data.*.api_key.days_remaining'));
        self::assertSame(['healthy', 'degraded'], $response->json('data.*.health.state'));
        self::assertSame([false, false], $response->json('data.*.api_key.expired'));
    }

    #[Test]
    public function each_accounts_companies_are_listed_under_that_account_only(): void
    {
        [$alpha, $alphaFirst, , $beta, $betaFirst] = $this->seedTwoConnections();

        // The fixtures already collide: both accounts hold companies with odoo_id 1 and 2.
        self::assertSame($alphaFirst->odoo_id, $betaFirst->odoo_id, 'the fixtures must collide for this to prove anything');

        $response = $this->actingAs($this->admin())->getJson('/api/v1/admin/odoo')->assertOk();

        self::assertSame(
            ['First Company', 'Second Company'],
            $response->json('data.0.companies.*.name'),
        );
        self::assertSame(
            ['Beta First Company', 'Beta Second Company'],
            $response->json('data.1.companies.*.name'),
        );

        // And the other direction, said explicitly: no company of one account appears anywhere
        // in the other account's block, whatever its internal id.
        $alphaIds = Company::withoutGlobalScopes()->where('odoo_connection_id', $alpha->id)->pluck('id')->all();
        $betaIds = Company::withoutGlobalScopes()->where('odoo_connection_id', $beta->id)->pluck('id')->all();

        self::assertSame($alphaIds, $response->json('data.0.companies.*.id'));
        self::assertSame($betaIds, $response->json('data.1.companies.*.id'));
        self::assertSame([], array_intersect($alphaIds, $response->json('data.1.companies.*.id')));
    }

    #[Test]
    public function the_company_rows_carry_the_colour_and_the_two_states_the_screen_needs(): void
    {
        [, $first] = $this->seedCompanies();

        $first->forceFill(['accent_color' => '#1d4ed8', 'is_selected' => false])->save();

        $response = $this->actingAs($this->admin())->getJson('/api/v1/admin/odoo')->assertOk();

        self::assertSame('#1d4ed8', $response->json('data.0.companies.0.accent_color'));
        // Odoo's answer and the owner's answer are different questions and are reported
        // separately: a company the owner has taken out of Premier is still active in Odoo,
        // and collapsing the two would make a hidden company look deleted.
        self::assertTrue($response->json('data.0.companies.0.is_active'));
        self::assertFalse($response->json('data.0.companies.0.is_selected'));
    }

    #[Test]
    public function the_outstanding_errors_counted_for_an_account_are_its_own(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        $this->seedError($beta);
        $this->seedError($beta);
        $resolved = $this->seedError($beta);
        $resolved->forceFill(['resolved_at' => now()])->save();

        $response = $this->actingAs($this->admin())->getJson('/api/v1/admin/odoo')->assertOk();

        self::assertSame(0, $response->json('data.0.unresolved_errors'), 'the first account raised none of these');
        self::assertSame(2, $response->json('data.1.unresolved_errors'));

        self::assertSame($alpha->id, $response->json('data.0.id'));
    }

    #[Test]
    public function each_account_is_administered_on_its_own(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        $admin = $this->admin();

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/odoo/{$beta->id}", ['page_size' => 500, 'timeout_seconds' => 90])
            ->assertOk()
            ->assertJsonPath('data.id', $beta->id)
            ->assertJsonPath('data.transport.page_size', 500);

        self::assertSame(100, $alpha->fresh()->page_size, 'administering one account reached into the other');
        self::assertSame(30, $alpha->fresh()->timeout_seconds);

        // Disabling one leaves the other reading.
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/odoo/{$beta->id}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        self::assertTrue((bool) $alpha->fresh()->is_active);
    }

    #[Test]
    public function a_key_installed_on_one_account_is_not_installed_on_the_other(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        $this->actingAs($this->admin())
            ->putJson("/api/v1/admin/odoo/{$beta->id}/key", [
                'api_key' => 'beta-only-key-0000000000000-3333',
                'expires_at' => now()->addDays(60)->toDateString(),
                'current_password' => self::PASSWORD,
            ])
            ->assertOk();

        self::assertNotNull($beta->fresh()->api_key_encrypted);
        self::assertNull($alpha->fresh()->api_key_encrypted, 'a key installed on one account appeared on the other');
        self::assertSame('3333', $beta->fresh()->api_key_last_four);
        self::assertNull($alpha->fresh()->api_key_last_four);
    }

    #[Test]
    public function no_key_material_leaves_the_server_for_any_account(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        $alpha->setApiKey('alpha-plaintext-must-never-leave');
        $alpha->save();
        $beta->setApiKey('beta-plaintext-must-never-leave!');
        $beta->save();

        foreach ([
            '/api/v1/admin/odoo',
            "/api/v1/admin/odoo/{$alpha->id}",
            "/api/v1/admin/odoo/{$beta->id}",
            "/api/v1/admin/odoo/{$beta->id}/data",
        ] as $url) {
            $body = $this->actingAs($this->admin())->getJson($url)->assertOk()->getContent();

            self::assertStringNotContainsString('plaintext-must-never-leave', $body, "key material reached {$url}");
            self::assertStringNotContainsString('api_key_encrypted', $body, "the ciphertext field reached {$url}");
        }
    }

    #[Test]
    public function two_accounts_cannot_be_given_the_same_name(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        /*
         * The name is the owner's own label and it is what both destructive steps ask to be
         * typed back — the confirmation whose purpose is to stop the right action being taken
         * against the wrong account. Two accounts called the same thing would make that
         * confirmation unable to tell them apart, so `update` refuses it the way `store`
         * always has.
         */
        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/odoo/{$beta->id}", ['name' => $alpha->name])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name');

        self::assertSame('Second account', $beta->fresh()->name);

        // Saving an account's own name back is not a clash.
        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/odoo/{$beta->id}", ['name' => $beta->name])
            ->assertOk();
    }

    #[Test]
    public function an_account_that_holds_data_still_refuses_to_be_removed_from_the_screen(): void
    {
        [, , , $beta, $betaFirst] = $this->seedTwoConnections();

        $this->seedPartner($beta);
        $beta->forceFill(['is_active' => false])->save();

        // Exactly the request the screen's removal dialog sends, with both safeguards
        // satisfied. The guard refuses anyway, because every foreign key to the connection
        // cascades and the account still holds rows.
        $this->actingAs($this->admin())
            ->deleteJson("/api/v1/admin/odoo/{$beta->id}", [
                'current_password' => self::PASSWORD,
                'confirm_name' => $beta->name,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error', 'connection_holds_data');

        self::assertDatabaseHas('odoo_connections', ['id' => $beta->id]);
        self::assertDatabaseHas('companies', ['id' => $betaFirst->id]);
        self::assertSame(1, Partner::withoutGlobalScopes()->count());
    }

    #[Test]
    public function the_inventory_the_removal_dialog_reads_counts_only_that_account(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        $this->seedPartner($alpha, 500, 'Alpha Contact');
        $this->seedPartner($alpha, 501, 'Another Alpha Contact');
        $this->seedPartner($beta, 500, 'Beta Contact');

        $response = $this->actingAs($this->admin())
            ->getJson("/api/v1/admin/odoo/{$beta->id}/data")
            ->assertOk();

        self::assertSame(1, $response->json('data.mirror.partners'));
        self::assertSame(
            ['Beta First Company', 'Beta Second Company'],
            array_column($response->json('data.companies'), 'name'),
            'the dialog must show what THIS account holds; the other account\'s rows are not its business',
        );
    }

    // ── The boundary ──────────────────────────────────────────────────────────────────

    #[Test]
    public function a_reader_scoped_to_one_account_cannot_reach_the_integration_center_at_all(): void
    {
        [, $alphaFirst, , $beta] = $this->seedTwoConnections();

        $this->seedPermissions();

        /*
         * Somebody who may read the first account's companies and nothing else. Everything the
         * administration screen now shows — the account list, each account's companies, its
         * key's expiry, what it holds — is behind `admin.manage_odoo`, which this reader does
         * not hold. So none of it is reachable, for either account, including the one they can
         * otherwise see figures for.
         */
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$alphaFirst->id]);

        foreach ([
            '/api/v1/admin/odoo',
            "/api/v1/admin/odoo/{$beta->id}",
            "/api/v1/admin/odoo/{$beta->id}/data",
            "/api/v1/admin/odoo/{$beta->id}/capabilities",
        ] as $url) {
            $this->actingAs($reader)->getJson($url)->assertForbidden();
        }
    }

    #[Test]
    public function the_other_accounts_records_stay_out_of_a_scope_that_has_no_access_to_it(): void
    {
        [$alpha, $alphaFirst, , $beta] = $this->seedTwoConnections();

        $this->seedPermissions();

        // The same contact id in both databases. Two different businesses.
        $this->seedPartner($alpha, 500, 'Alpha Contact');
        $this->seedPartner($beta, 500, 'Beta Contact');

        $reader = $this->userWith([Permissions::SALES_VIEW_CUSTOMERS], [$alphaFirst->id]);
        $this->contextFor($reader, [$alphaFirst->id]);

        self::assertSame(
            ['Alpha Contact'],
            Partner::query()->orderBy('name')->pluck('name')->all(),
            'a record from the other Odoo account reached a scope with no access to that account',
        );

        /*
         * And the reader's own list of companies — the one every screen outside the
         * administration area is driven by — holds only the account they were granted. It is
         * asserted through the endpoint rather than through `Company::query()`, because the
         * company table carries no global scope by design: a company IS the unit of scope, so
         * what narrows it is the resolved `CompanyContext` and not a predicate on the model.
         * Asserting on the model would prove nothing about what a reader can see.
         */
        $visible = $this->actingAs($reader)->getJson('/api/v1/companies')->assertOk();

        self::assertSame(['First Company'], $visible->json('data.*.name'));
        self::assertSame([$alphaFirst->id], $visible->json('meta.scope'));
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    private function admin(): User
    {
        $this->seedPermissions();

        $admin = $this->userWith([Permissions::ADMIN_MANAGE_ODOO], [], isOwner: true);

        $admin->forceFill([
            'password' => bcrypt(self::PASSWORD),
            'two_factor_secret' => 'unused',
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $admin;
    }

    private function seedPartner(OdooConnection $connection, int $odooId = 500, string $name = 'A Customer'): void
    {
        Partner::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId,
            'company_id' => null,
            'name' => $name,
            'is_company' => true,
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
            'customer_rank' => 1,
            'supplier_rank' => 0,
            'synced_at' => now(),
        ]);
    }

    private function seedError(OdooConnection $connection): SyncError
    {
        return SyncError::query()->create([
            'odoo_connection_id' => $connection->id,
            'model' => 'res.partner',
            'severity' => 'warning',
            'error_code' => 'mapper_failed',
            'message' => 'A mapper refused a row.',
            'occurred_at' => now(),
        ]);
    }
}
