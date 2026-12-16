<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Access\Permissions;
use App\Domain\Odoo\ProviderFactory;
use App\Jobs\RefreshOdooCapabilities;
use App\Jobs\SyncOdooStep;
use App\Jobs\VerifySyncCompleteness;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\Partner;
use App\Models\SyncCompletenessCheck;
use App\Models\SyncRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PerConnectionProviderFactory;
use Tests\Support\TableOdooProvider;
use Tests\TestCase;

/**
 * Work queued for one Odoo account must reach that account's server, and no other.
 *
 * `ConnectionIsolationTest` proves two accounts' mirrored rows never meet once they are in
 * the database. This file is about the step before that: which server the row was read FROM.
 *
 * The defect it was written against was not theoretical. The container bound `OdooProvider`
 * to a reader built from `OdooConnection::active()`, and three queued jobs — each already
 * carrying the id of the account it had been queued for — asked the container for it anyway.
 * With one account installed the two always agreed. With two, a sync queued for the second
 * account read the FIRST account's server and wrote what it read into the mirror under the
 * second account's id, stamping `synced_at` and reporting success. A probe against this
 * repository produced a row at `(odoo_connection_id = 2, odoo_id = 1)` holding a company that
 * came from connection 1, in place of connection 2's own.
 *
 * Every test here registers a different "Odoo database" per account and then asks for the
 * second one, because asking for the first would have passed throughout.
 */
final class ConnectionRoutingTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_sync_queued_for_one_account_reads_that_accounts_server(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        $this->twoDatabases(
            $alpha,
            new TableOdooProvider(['res.partner' => [$this->partner(500, 'Alpha Pharmacy')]]),
            $beta,
            new TableOdooProvider(['res.partner' => [$this->partner(500, 'Beta Pharmacy')]]),
        );

        (new SyncOdooStep(connectionId: $beta->id, stepKey: 'partners', mode: 'initial'))->handle();

        $mirrored = Partner::withoutGlobalScopes()->where('odoo_connection_id', $beta->id)->get();

        self::assertCount(1, $mirrored, 'one partner was read, so one partner should be mirrored');
        self::assertSame(
            'Beta Pharmacy',
            $mirrored->first()->name,
            'the sync was queued for the second account, so it must have read the second account\'s server',
        );

        self::assertSame(
            0,
            Partner::withoutGlobalScopes()->where('odoo_connection_id', $alpha->id)->count(),
            'nothing was queued for the first account, so nothing should have been written under it',
        );
    }

    #[Test]
    public function a_second_accounts_record_does_not_overwrite_the_first_accounts_row_of_the_same_id(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        // The same Odoo id in both databases — two different businesses' customers.
        $this->twoDatabases(
            $alpha,
            new TableOdooProvider(['res.partner' => [$this->partner(500, 'Alpha Pharmacy')]]),
            $beta,
            new TableOdooProvider(['res.partner' => [$this->partner(500, 'Beta Pharmacy')]]),
        );

        (new SyncOdooStep(connectionId: $alpha->id, stepKey: 'partners', mode: 'initial'))->handle();
        (new SyncOdooStep(connectionId: $beta->id, stepKey: 'partners', mode: 'initial'))->handle();

        $names = Partner::withoutGlobalScopes()
            ->orderBy('odoo_connection_id')
            ->pluck('name', 'odoo_connection_id')
            ->all();

        self::assertSame(
            [$alpha->id => 'Alpha Pharmacy', $beta->id => 'Beta Pharmacy'],
            $names,
            'two accounts both numbering a customer 500 must end up as two rows, each holding its own',
        );
    }

    #[Test]
    public function a_capability_probe_records_what_the_account_it_was_queued_for_exposes(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        // One account's integration user may not read purchase orders; the other's may. The
        // probe must record that against the account it actually asked.
        $this->twoDatabases(
            $alpha,
            new TableOdooProvider(tables: ['purchase.order' => []]),
            $beta,
            new TableOdooProvider(tables: ['purchase.order' => []], forbidden: ['purchase.order']),
        );

        $run = SyncRun::query()->create([
            'odoo_connection_id' => $beta->id, 'mode' => 'discovery', 'status' => 'queued',
        ]);

        (new RefreshOdooCapabilities($beta->id, $run->id))->handle();

        $probed = OdooCapability::query()
            ->where('odoo_connection_id', $beta->id)
            ->where('model', 'purchase.order')
            ->first();

        self::assertNotNull($probed, 'the probe should have recorded a verdict for the account it was given');
        self::assertFalse(
            (bool) $probed->readable,
            'the second account refuses purchase orders, so that is what must be recorded for it',
        );

        self::assertSame(
            0,
            OdooCapability::query()->where('odoo_connection_id', $alpha->id)->count(),
            'nothing was queued for the first account, so nothing should have been probed or recorded for it',
        );
    }

    #[Test]
    public function a_completeness_check_counts_the_account_it_was_queued_for(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        // Five customers in one database, two in the other. A verification that reads the
        // wrong server reports a shortfall that does not exist — or hides one that does.
        $this->twoDatabases(
            $alpha,
            new TableOdooProvider(['res.partner' => [
                $this->partner(500, 'A1'), $this->partner(501, 'A2'), $this->partner(502, 'A3'),
                $this->partner(503, 'A4'), $this->partner(504, 'A5'),
            ]]),
            $beta,
            new TableOdooProvider(['res.partner' => [
                $this->partner(500, 'B1'), $this->partner(501, 'B2'),
            ]]),
        );

        $run = SyncRun::query()->create([
            'odoo_connection_id' => $beta->id, 'mode' => 'verify', 'status' => 'queued',
        ]);

        (new VerifySyncCompleteness($beta->id, ['partners'], $run->id))->handle();

        $check = SyncCompletenessCheck::query()
            ->where('odoo_connection_id', $beta->id)
            ->where('step_key', 'partners')
            ->whereNull('company_id')
            ->firstOrFail();

        self::assertSame(
            2,
            (int) $check->source_count,
            'the second account holds two customers; counting five means the first account was read',
        );
    }

    #[Test]
    public function testing_a_connection_tests_that_connection(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();
        $this->seedPermissions();

        // The first account answers; the second refuses. Before the fix the endpoint used the
        // container's reader — the first account's — and stamped its green tick on whichever
        // row the URL named.
        $factory = $this->twoDatabases(
            $alpha,
            new TableOdooProvider([]),
            $beta,
            new TableOdooProvider(tables: [], forbidden: ['res.partner']),
        );

        // Admin routes require 2FA; the security gate itself is not what is under test.
        $admin = $this->userWith([Permissions::ADMIN_MANAGE_ODOO], [], isOwner: true);
        $admin->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/odoo/{$beta->id}/test", ['confirm' => true])
            ->assertOk();

        self::assertSame(
            [$beta->id],
            $factory->asked,
            'the endpoint must ask for the account named in the URL, and no other',
        );
    }

    /**
     * This one passed before the routing fix as well as after: the breaker was already keyed
     * by connection id. It is pinned here so that keying stays, not as evidence of a repair.
     */
    #[Test]
    public function one_accounts_open_circuit_does_not_stop_another_being_read(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();
        config(['odoo.circuit.failure_threshold' => 2]);

        $factory = $this->app->make(ProviderFactory::class);

        $alphaBreaker = $factory->breakerFor($alpha);
        $alphaBreaker->recordFailure();
        $alphaBreaker->recordFailure();

        self::assertSame('open', $factory->breakerFor($alpha)->state(), 'the failing account should stop being called');
        self::assertSame(
            'closed',
            $factory->breakerFor($beta)->state(),
            'V3 §9: one account failing must not interrupt another — each keeps its own breaker',
        );
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    /**
     * Register one Odoo database per account, and fail loudly if anything asks for a third.
     */
    private function twoDatabases(
        OdooConnection $first,
        TableOdooProvider $firstDatabase,
        OdooConnection $second,
        TableOdooProvider $secondDatabase,
    ): PerConnectionProviderFactory {
        $factory = new PerConnectionProviderFactory([
            $first->id => $firstDatabase,
            $second->id => $secondDatabase,
        ]);

        $this->app->instance(ProviderFactory::class, $factory);

        return $factory;
    }

    /** @return array<string, mixed> */
    private function partner(int $id, string $name): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'display_name' => $name,
            'company_id' => false,
            'commercial_partner_id' => [$id, $name],
            'is_company' => true,
            'customer_rank' => 1,
            'supplier_rank' => 0,
            'active' => true,
            'write_date' => '2026-06-01 08:00:00',
        ];
    }
}
