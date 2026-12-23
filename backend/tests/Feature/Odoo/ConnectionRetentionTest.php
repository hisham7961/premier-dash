<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Access\Permissions;
use App\Domain\Odoo\ConnectionRetention;
use App\Models\Company;
use App\Models\Dashboard;
use App\Models\OdooConnection;
use App\Models\Partner;
use App\Models\SalesTarget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * Removing an Odoo account must be a decision, not a click.
 *
 * Every one of the 35 foreign keys referencing `odoo_connections.id` is ON DELETE CASCADE,
 * and `companies` is one of them with 33 more cascading keys of its own. A single
 * `$connection->delete()` would therefore take every mirrored invoice, payment, order,
 * customer and product of that account — and with them the owner's own sales targets,
 * inventory thresholds, notification rules, tax settings and per-company staff access, none
 * of which can be re-read from Odoo.
 *
 * V3 §9: "Deleting a connection must not silently delete its data. Provide a separate
 * explicit local-data retention or deletion workflow with safeguards."
 */
final class ConnectionRetentionTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-horse-battery-staple';

    #[Test]
    public function the_table_list_covers_every_table_keyed_by_a_connection(): void
    {
        $inSchema = collect(DB::select(<<<'SQL'
            select distinct tc.table_name
            from information_schema.table_constraints tc
            join information_schema.key_column_usage kcu on kcu.constraint_name = tc.constraint_name
            where tc.constraint_type = 'FOREIGN KEY' and kcu.column_name = 'odoo_connection_id'
        SQL))->pluck('table_name')->sort()->values()->all();

        $listed = collect([
            ...ConnectionRetention::SCOPED_TABLES,
            ...ConnectionRetention::CONNECTION_RECORD_TABLES,
            ...ConnectionRetention::CONNECTION_FILTER_TABLES,
            ...ConnectionRetention::LEGAL_IDENTITY_TABLES,
            // What the owner recorded about a law stops the removal, whichever of its keys is asked.
            ...array_intersect(array_column(ConnectionRetention::LEGAL_RECORDS, 0), $inSchema),
        ])->sort()->values()->all();

        // A table added later must not escape the inventory: it would be counted as nothing
        // and then deleted by the cascade anyway, which is the silent deletion §9 forbids.
        self::assertSame(
            $inSchema,
            $listed,
            'Every table keyed by odoo_connection_id must be named in one of ConnectionRetention\'s '
                .'lists: the mirror, the connection\'s own records, the tables that name a '
                .'connection as a filter and survive its removal, the owner\'s own legal work '
                .'that cascades away with it, or the legal records that stop the removal.',
        );
    }

    #[Test]
    public function a_connection_that_still_holds_data_refuses_to_be_deleted(): void
    {
        [$connection] = $this->seedCompanies();
        $this->seedPartner($connection);

        try {
            $connection->delete();
            self::fail('deleting a connection that still holds mirrored rows should have been refused');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('still holds', $e->getMessage());
            self::assertStringContainsString('cascade', $e->getMessage());
        }

        self::assertDatabaseHas('odoo_connections', ['id' => $connection->id]);
        self::assertSame(1, Partner::withoutGlobalScopes()->count(), 'nothing should have been cascaded away');
    }

    #[Test]
    public function the_guard_holds_for_a_bulk_delete_through_the_model_too(): void
    {
        [$connection] = $this->seedCompanies();
        $this->seedPartner($connection);

        // Eloquent's query-builder delete fires the model events for each row, so the guard
        // covers a script that reached for the collection rather than the instance.
        try {
            OdooConnection::query()->whereKey($connection->id)->get()->each->delete();
            self::fail('a bulk delete through the model should have been refused as well');
        } catch (RuntimeException) {
            // expected
        }

        self::assertDatabaseHas('odoo_connections', ['id' => $connection->id]);
    }

    #[Test]
    public function an_empty_connection_can_be_deleted(): void
    {
        $connection = OdooConnection::query()->create([
            'name' => 'Never used', 'base_url' => 'https://never-used.odoo.com',
            'provider' => 'mock', 'is_active' => false,
            'timeout_seconds' => 30, 'max_concurrency' => 2, 'max_retries' => 1, 'page_size' => 100,
            'circuit_state' => 'closed', 'consecutive_failures' => 0, 'health_state' => 'unknown',
        ]);

        $connection->delete();

        self::assertDatabaseMissing('odoo_connections', ['id' => $connection->id]);
    }

    #[Test]
    public function the_inventory_reports_the_mirror_and_the_owners_own_work_separately(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $this->seedPartner($connection);
        $this->seedTarget($first);

        $inventory = ConnectionRetention::inventory($connection);

        self::assertSame(1, $inventory['mirror']['partners'] ?? 0);
        self::assertSame(2, $inventory['mirror']['companies'] ?? 0);
        self::assertSame(3, $inventory['mirror_total']);

        self::assertSame(
            ['sales_targets' => 1],
            $inventory['local_configuration'],
            'a sales target is the owner\'s work, not Odoo\'s, and must be reported as its own category',
        );

        self::assertSame(
            ['First Company', 'Second Company'],
            array_column($inventory['companies'], 'name'),
        );
    }

    #[Test]
    public function purging_removes_the_mirror_and_then_the_connection_can_go(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $this->seedPartner($connection);
        $this->seedTarget($first);

        $removed = ConnectionRetention::purge($connection);

        self::assertSame(3, $removed['mirror_total']);
        self::assertSame(0, Partner::withoutGlobalScopes()->count());
        self::assertSame(0, Company::withoutGlobalScopes()->count());
        self::assertSame(0, DB::table('sales_targets')->count(), 'the cascade through companies takes these with it');

        // The claim that history was imported goes with the history.
        self::assertNull($connection->fresh()->initial_sync_completed_at);

        $connection->fresh()->delete();
        self::assertDatabaseMissing('odoo_connections', ['id' => $connection->id]);
    }

    #[Test]
    public function a_dashboard_pointed_at_a_connection_outlives_it_with_the_filter_cleared(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $this->seedPartner($connection);

        $owner = $this->userWith([Permissions::DASHBOARD_VIEW], [$first->id], isOwner: true);

        $dashboard = Dashboard::query()->create([
            'user_id' => $owner->id,
            'name' => 'Morning read',
            'name_ar' => 'قراءة الصباح',
            'company_id' => $first->id,
            'odoo_connection_id' => $connection->id,
            'widgets' => [],
            'layout_version' => 1,
            'is_default' => false,
            'shared' => false,
        ]);

        ConnectionRetention::purge($connection);
        $connection->fresh()->delete();

        /*
         * A dashboard is the owner's own work, so §9's purge does not count it as mirrored data
         * and its key is `nullOnDelete` rather than a cascade: removing the account widens the
         * dashboard back to everything its reader may see and keeps the layout they built. The
         * company filter goes the same way, because the companies went with the account.
         */
        $survivor = $dashboard->fresh();

        self::assertNotNull($survivor, 'the owner\'s dashboard was deleted with the account');
        self::assertNull($survivor->odoo_connection_id);
        self::assertNull($survivor->company_id);
        self::assertSame('Morning read', $survivor->name);
    }

    #[Test]
    public function purging_one_account_leaves_the_other_untouched(): void
    {
        [$alpha, $alphaFirst, , $beta, $betaFirst] = $this->seedTwoConnections();
        $this->seedPartner($alpha, 500, 'Alpha Pharmacy');
        $this->seedPartner($beta, 500, 'Beta Pharmacy');
        $this->seedTarget($alphaFirst);
        $this->seedTarget($betaFirst);

        ConnectionRetention::purge($beta);

        self::assertSame(
            ['Alpha Pharmacy'],
            Partner::withoutGlobalScopes()->pluck('name')->all(),
            'purging the second account must not reach into the first',
        );
        self::assertSame(2, Company::withoutGlobalScopes()->where('odoo_connection_id', $alpha->id)->count());
        self::assertSame(1, DB::table('sales_targets')->count(), 'the first account keeps its targets');
    }

    // ── The endpoints ─────────────────────────────────────────────────────────────────

    #[Test]
    public function the_integration_center_lists_every_account(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();
        $beta->forceFill(['is_active' => false])->save();

        $response = $this->actingAs($this->admin())->getJson('/api/v1/admin/odoo')->assertOk();

        self::assertSame([$alpha->id, $beta->id], $response->json('data.*.id'));
        self::assertSame([true, false], $response->json('data.*.is_active'));
        self::assertSame(2, $response->json('meta.total'));
        self::assertSame(1, $response->json('meta.active'));
        self::assertSame(
            ['Beta First Company', 'Beta Second Company'],
            $response->json('data.1.companies.*.name'),
        );
    }

    #[Test]
    public function the_api_key_is_never_listed(): void
    {
        [$connection] = $this->seedCompanies();
        $connection->setApiKey('a-key-that-is-long-enough-000000');
        $connection->save();

        $response = $this->actingAs($this->admin())->getJson('/api/v1/admin/odoo')->assertOk();

        $body = $response->getContent();
        self::assertStringNotContainsString('a-key-that-is-long-enough', $body);
        self::assertStringNotContainsString('api_key_encrypted', $body);
        self::assertSame('0000', $response->json('data.0.api_key.last_four'));
    }

    #[Test]
    public function an_added_account_starts_disabled_on_demo_data_with_no_key(): void
    {
        config(['odoo.allowed_hosts' => ['second.odoo.example'], 'odoo.resolve_dns' => false]);

        $response = $this->actingAs($this->admin())
            ->postJson('/api/v1/admin/odoo', [
                'name' => 'Second account',
                'base_url' => 'https://second.odoo.example',
            ])
            ->assertCreated();

        self::assertFalse($response->json('data.is_active'), 'adding an account must not start it reading');
        self::assertTrue($response->json('data.is_demo'));
        self::assertFalse($response->json('data.api_key.installed'));
        self::assertDatabaseHas('odoo_connections', ['name' => 'Second account', 'is_active' => false]);
    }

    #[Test]
    public function an_added_account_must_pass_the_host_guard(): void
    {
        config(['odoo.allowed_hosts' => ['allowed.odoo.example'], 'odoo.resolve_dns' => false]);

        $this->actingAs($this->admin())
            ->postJson('/api/v1/admin/odoo', [
                'name' => 'Metadata service',
                'base_url' => 'https://169.254.169.254',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error', 'host_not_allowed');

        self::assertDatabaseMissing('odoo_connections', ['name' => 'Metadata service']);
    }

    #[Test]
    public function deleting_an_account_that_holds_data_is_refused_with_the_numbers(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $this->seedPartner($connection);
        $this->seedTarget($first);
        $connection->forceFill(['is_active' => false])->save();

        $this->actingAs($this->admin())
            ->deleteJson("/api/v1/admin/odoo/{$connection->id}", [
                'current_password' => self::PASSWORD,
                'confirm_name' => $connection->name,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error', 'connection_holds_data')
            ->assertJsonPath('data.mirror_total', 3)
            ->assertJsonPath('data.local_configuration.sales_targets', 1);

        self::assertDatabaseHas('odoo_connections', ['id' => $connection->id]);
        self::assertSame(1, Partner::withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_wrong_connection_name_stops_the_right_action_hitting_the_wrong_account(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();
        $this->seedPartner($beta);
        $beta->forceFill(['is_active' => false])->save();

        $this->actingAs($this->admin())
            ->deleteJson("/api/v1/admin/odoo/{$beta->id}/data", [
                'current_password' => self::PASSWORD,
                'confirm_name' => $alpha->name,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('confirm_name');

        self::assertSame(1, Partner::withoutGlobalScopes()->count(), 'nothing should have been purged');
    }

    #[Test]
    public function a_wrong_password_stops_a_purge(): void
    {
        [$connection] = $this->seedCompanies();
        $this->seedPartner($connection);
        $connection->forceFill(['is_active' => false])->save();

        $this->actingAs($this->admin())
            ->deleteJson("/api/v1/admin/odoo/{$connection->id}/data", [
                'current_password' => 'not-the-password',
                'confirm_name' => $connection->name,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('current_password');

        self::assertSame(1, Partner::withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_live_account_must_be_disabled_before_its_data_is_purged(): void
    {
        [$connection] = $this->seedCompanies();
        $this->seedPartner($connection);
        $connection->forceFill(['provider' => 'json2', 'is_active' => true])->save();

        $this->actingAs($this->admin())
            ->deleteJson("/api/v1/admin/odoo/{$connection->id}/data", [
                'current_password' => self::PASSWORD,
                'confirm_name' => $connection->name,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error', 'connection_is_live');

        self::assertSame(1, Partner::withoutGlobalScopes()->count());
    }

    #[Test]
    public function the_full_removal_runs_in_two_authorised_steps(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $this->seedPartner($connection);
        $this->seedTarget($first);
        $connection->forceFill(['is_active' => false])->save();

        $admin = $this->admin();

        // 1. See what it holds.
        $this->actingAs($admin)
            ->getJson("/api/v1/admin/odoo/{$connection->id}/data")
            ->assertOk()
            ->assertJsonPath('data.mirror_total', 3)
            ->assertJsonPath('data.local_configuration.sales_targets', 1);

        // 2. Delete that, explicitly.
        $this->actingAs($admin)
            ->deleteJson("/api/v1/admin/odoo/{$connection->id}/data", [
                'current_password' => self::PASSWORD,
                'confirm_name' => $connection->name,
            ])
            ->assertOk()
            ->assertJsonPath('data.removed.mirror_total', 3);

        // 3. Only now will the connection go.
        $this->actingAs($admin)
            ->deleteJson("/api/v1/admin/odoo/{$connection->id}", [
                'current_password' => self::PASSWORD,
                'confirm_name' => $connection->name,
            ])
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        self::assertDatabaseMissing('odoo_connections', ['id' => $connection->id]);
        self::assertDatabaseHas('audit_logs', ['action' => 'admin.odoo_connection_data_purged']);
        self::assertDatabaseHas('audit_logs', ['action' => 'admin.odoo_connection_deleted']);
    }

    #[Test]
    public function keeping_the_data_means_disabling_the_account(): void
    {
        [$connection] = $this->seedCompanies();
        $this->seedPartner($connection);

        $this->actingAs($this->admin())
            ->patchJson("/api/v1/admin/odoo/{$connection->id}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        self::assertSame(
            1,
            Partner::withoutGlobalScopes()->count(),
            'disabling an account keeps every mirrored row exactly where it is',
        );
        self::assertDatabaseHas('odoo_connections', ['id' => $connection->id]);
    }

    #[Test]
    public function an_account_can_be_administered_while_no_account_is_active(): void
    {
        [$connection] = $this->seedCompanies();
        $connection->forceFill(['is_active' => false])->save();

        // Laravel resolves a typed route parameter through the container. While
        // OdooConnection::class was bound there to "the active connection", every
        // /admin/odoo/{connection} route resolved that binding before it looked at the route
        // key — and threw OdooNotConfiguredException when nothing was active. The Integration
        // Center exists to administer exactly these accounts, and one that has just been
        // added starts disabled, so this has to work.
        $this->actingAs($this->admin())
            ->getJson("/api/v1/admin/odoo/{$connection->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $connection->id)
            ->assertJsonPath('data.is_active', false);

        $this->actingAs($this->admin())
            ->getJson("/api/v1/admin/odoo/{$connection->id}/data")
            ->assertOk();
    }

    // ── V4: the owner's own legal work, which cascades with the connection ────────────

    #[Test]
    public function the_inventory_counts_the_legal_links_that_name_this_connection(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $this->legalLink($connection, $first, 'A Legal Entity');

        $inventory = ConnectionRetention::inventory($connection);

        self::assertSame(1, $inventory['legal_identity_total']);
        self::assertSame(['legal_entity_companies' => 1], $inventory['legal_identity']);

        // Counted apart from the mirror, and not inside it. Odoo has never heard of this row and a
        // resync cannot restore it, so counting it as mirrored data would misreport what a purge
        // can recover. The two companies this fixture mirrors are the only mirror rows.
        self::assertSame(['companies' => 2], $inventory['mirror']);
        self::assertArrayNotHasKey('legal_entity_companies', $inventory['mirror']);
        self::assertSame(
            ['A Legal Entity'],
            array_column($inventory['legal_entities_losing_their_last_company'], 'name'),
        );
    }

    #[Test]
    public function an_entity_that_also_holds_a_company_in_another_account_is_not_counted_as_orphaned(): void
    {
        [$alpha, $alphaCompany] = $this->seedCompanies();
        $entity = $this->legalLink($alpha, $alphaCompany, 'Two Sets Of Books');

        $beta = OdooConnection::query()->create([
            'name' => 'Beta', 'base_url' => 'https://beta.odoo.example', 'provider' => 'mock',
            'is_active' => false, 'timeout_seconds' => 30, 'max_concurrency' => 2, 'max_retries' => 1,
            'page_size' => 100, 'circuit_state' => 'closed', 'consecutive_failures' => 0,
            'health_state' => 'unknown',
        ]);
        $betaCompany = Company::query()->create([
            'odoo_connection_id' => $beta->id, 'odoo_id' => 1, 'name' => 'Beta Company',
            'currency_code' => 'USD', 'country_code' => 'US', 'is_active' => true, 'sequence' => 9,
        ]);
        $this->legalLink($beta, $betaCompany, null, $entity);

        // One business keeping two sets of books. Removing one account still costs it a route,
        // which the count reports; it does not leave the entity with no company at all, which
        // is the number the refusal names.
        $inventory = ConnectionRetention::inventory($alpha);
        self::assertSame(1, $inventory['legal_identity_total']);
        self::assertSame([], $inventory['legal_entities_losing_their_last_company']);
    }

    #[Test]
    public function an_unlinked_row_is_history_and_holds_nothing_back(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $entity = $this->legalLink($connection, $first, 'Already Ended');

        DB::table('legal_entity_companies')
            ->where('legal_entity_id', $entity)
            ->update(['link_state' => 'unlinked', 'unlinked_at' => now()]);

        self::assertFalse(ConnectionRetention::holdsLegalIdentity($connection));
        self::assertSame([], ConnectionRetention::entitiesLosingTheirLastCompany($connection));

        // Still counted in the inventory, because the row is still there and the purge will
        // take it; what it no longer does is refuse the removal.
        self::assertSame(1, ConnectionRetention::inventory($connection)['legal_identity_total']);
    }

    #[Test]
    public function the_refusal_names_the_legal_links_before_it_names_the_mirrored_rows(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $this->legalLink($connection, $first, 'Holds The Link');

        // A live link implies a mirrored company — a link needs one, and `companies` is itself a
        // mirror table — so `holdsData()` is true here too and would refuse this on its own. The
        // legal check runs FIRST all the same, because the two refusals are not interchangeable:
        // "3 mirrored rows, purge them" tells the owner to do something that silently takes the
        // legal links with it. The message has to say what is actually at stake.
        self::assertTrue(ConnectionRetention::holdsData($connection));
        self::assertTrue(ConnectionRetention::holdsLegalIdentity($connection));

        try {
            $connection->delete();
            self::fail('deleting a connection named by a live legal link should have been refused');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('legal company link', $e->getMessage());
            self::assertStringContainsString('Holds The Link', $e->getMessage());
        }

        self::assertDatabaseHas('odoo_connections', ['id' => $connection->id]);
        self::assertSame(1, DB::table('legal_entity_companies')->count());
    }

    #[Test]
    public function the_api_refuses_the_removal_with_a_reason_rather_than_a_server_error(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $this->legalLink($connection, $first, 'Named By A Link');
        $connection->forceFill(['is_active' => false])->save();

        $this->actingAs($this->admin())
            ->deleteJson("/api/v1/admin/odoo/{$connection->id}", [
                'current_password' => self::PASSWORD,
                'confirm_name' => $connection->name,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error', 'connection_holds_legal_links')
            ->assertJsonPath('data.legal_identity_total', 1);

        self::assertDatabaseHas('odoo_connections', ['id' => $connection->id]);
    }

    #[Test]
    public function the_purge_removes_the_links_and_says_so_and_keeps_the_entity(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $entity = $this->legalLink($connection, $first, 'Survives The Purge');

        $removed = ConnectionRetention::purge($connection);

        self::assertSame(1, $removed['legal_identity_total']);
        self::assertSame(0, DB::table('legal_entity_companies')->count());

        // The legal entity is not keyed on any connection and is NOT Odoo's to delete. What it
        // loses is its route to this account's books, which is exactly what the warning said.
        self::assertDatabaseHas('legal_entities', ['id' => $entity, 'name' => 'Survives The Purge']);

        $connection->refresh();
        self::assertFalse(ConnectionRetention::holdsLegalIdentity($connection));
        $connection->delete();
        self::assertDatabaseMissing('odoo_connections', ['id' => $connection->id]);
    }

    #[Test]
    public function the_data_inventory_endpoint_warns_about_the_links_under_its_own_heading(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $this->legalLink($connection, $first, 'Named In The Warning');

        $this->actingAs($this->admin())
            ->getJson("/api/v1/admin/odoo/{$connection->id}/data")
            ->assertOk()
            ->assertJsonPath('data.legal_identity_total', 1)
            ->assertJsonPath('data.legal_entities_losing_their_last_company.0.name', 'Named In The Warning')
            // Apart from the mirror warning and apart from the local-configuration warning,
            // because the three have different remedies.
            ->assertJsonPath('meta.local_configuration_warning', null)
            ->assertJsonPath(
                'meta.legal_identity_warning',
                'This connection is named by legal company links (1). Purging removes them with the '
                .'companies they point at, and Odoo cannot restore what it never held; Named In '
                .'The Warning would be left with no company at all. The legal entities themselves '
                .'are kept; only their route to this account\'s books is lost.',
            );
    }

    /**
     * A key that restricts stops a purge with a database error. Each table that has one is counted
     * beforehand, and a new one fails here until it is.
     */
    #[Test]
    public function every_table_that_would_stop_a_purge_is_counted_first(): void
    {
        $mirrored = implode("', '", ConnectionRetention::SCOPED_TABLES);
        $restricting = collect(DB::select(<<<SQL
            select distinct conrelid::regclass::text as t
            from pg_constraint
            where contype = 'f' and confdeltype::text in ('r', 'a')
              and confrelid::regclass::text in ('{$mirrored}')
              and conrelid::regclass::text not in ('{$mirrored}')
        SQL))->pluck('t')->sort()->values()->all();

        self::assertNotSame([], $restricting);
        self::assertSame($restricting, collect(ConnectionRetention::LEGAL_RECORDS)->pluck(0)->unique()->sort()->values()->all());
    }

    #[Test]
    public function an_account_that_legal_evidence_rests_on_keeps_its_data_and_says_why(): void
    {
        [$connection, $first] = $this->seedCompanies();
        $entity = $this->legalLink($connection, $first, 'Keeps A Description');
        $invoice = (int) DB::table('invoices')->insertGetId([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 9, 'company_id' => $first->id, 'name' => 'SYN/9', 'move_type' => 'out_invoice',
            'state' => 'posted', 'payment_state' => 'not_paid', 'invoice_date' => '2026-11-10', 'date' => '2026-11-10',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'amount_untaxed' => '1', 'amount_tax' => '0', 'amount_total' => '1',
            'amount_residual' => '1', 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('cross_border_facts')->insert([
            'legal_entity_id' => $entity, 'invoice_id' => $invoice, 'record_kind' => 'supply', 'supply_kind' => 'goods', 'provenance' => 'asserted',
            'effective_from' => '2026-11-10', 'recorded_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $connection->forceFill(['is_active' => false])->save();
        $confirmed = ['current_password' => self::PASSWORD, 'confirm_name' => $connection->name];
        $admin = $this->admin();

        $refused = $this->actingAs($admin)->deleteJson("/api/v1/admin/odoo/{$connection->id}/data", $confirmed)
            ->assertStatus(409)
            ->assertJsonPath('error', 'connection_holds_legal_records')
            ->assertJsonPath('data.legal_records', ['cross-border descriptions' => 1]);
        self::assertStringContainsString('1 cross-border descriptions', (string) $refused->json('message'));
        self::assertSame(
            $refused->json('message'),
            $this->actingAs($admin)->getJson("/api/v1/admin/odoo/{$connection->id}/data")->assertOk()->json('meta.legal_records_warning'),
            'it is said before anybody types a password',
        );

        // Not through the controller either, and nothing is half gone.
        try {
            ConnectionRetention::purge($connection);
            self::fail('the purge ran');
        } catch (RuntimeException $refusal) {
            self::assertStringContainsString('They are kept', $refusal->getMessage());
        }

        self::assertDatabaseHas('invoices', ['id' => $invoice]);
        self::assertSame(1, DB::table('legal_entity_companies')->count());

        DB::table('cross_border_facts')->delete();
        self::assertNull(ConnectionRetention::whyItIsKept($connection));
        ConnectionRetention::purge($connection);
        self::assertDatabaseMissing('invoices', ['id' => $invoice]);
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

    private function seedTarget(Company $company): void
    {
        if (! Schema::hasTable('sales_targets')) {
            self::markTestSkipped('sales_targets does not exist in this schema');
        }

        SalesTarget::query()->create([
            'company_id' => $company->id,
            'metric' => 'net_invoiced_sales',
            'period_type' => 'month',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'target_amount' => '100000.000000',
            'currency_code' => $company->currency_code,
        ]);
    }

    /**
     * A legal entity verified-linked to one company of this account.
     *
     * Written against the tables rather than the V4 models so this test keeps testing retention
     * rather than the Legal & Compliance Center's own rules, and keeps the Odoo module's test
     * free of a dependency on Legal's classes.
     *
     * @return int the legal entity's id
     */
    private function legalLink(
        OdooConnection $connection,
        Company $company,
        ?string $name,
        ?int $entityId = null,
    ): int {
        $entityId ??= (int) DB::table('legal_entities')->insertGetId([
            'kind' => 'registered',
            'status' => 'active',
            'name' => $name ?? 'An Entity',
            'country_code' => $company->country_code ?? 'KW',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entityId,
            'company_id' => $company->id,
            'odoo_connection_id' => $connection->id,
            'link_state' => 'verified',
            'proposed_by' => null,
            'proposed_at' => now(),
            'verified_by' => $this->admin()->id,
            'verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $entityId;
    }
}
