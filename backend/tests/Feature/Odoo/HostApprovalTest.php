<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\ConnectionRetention;
use App\Domain\Odoo\Exceptions\UnsafeOdooHostException;
use App\Domain\Odoo\HostApprovals;
use App\Domain\Odoo\OdooSetupGuide;
use App\Domain\Odoo\ProviderFactory;
use App\Models\OdooConnection;
use App\Models\OdooHostApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Explicit approval of the host each Odoo account may reach — V3 §12.
 *
 * §12 lists "explicit approval of custom hosts" among the protections a custom Odoo domain must
 * come with. Every other clause on that list was already enforced by `HostGuard`: HTTPS only,
 * the port, the allowlist, DNS re-resolved at request time so a host repointed into the private
 * range is still refused, and the cloud-metadata and private-range blocks. The approval was the
 * clause with nothing behind it.
 *
 * What was missing is a record that a person approved **this host for this account**. The
 * allowlist is one environment variable shared by every connection, so adding a second account
 * on its own domain makes that domain reachable by every connection on the platform — including
 * one whose API key belongs to a different company — and nothing recorded who widened it, when,
 * or for which account.
 *
 * The property these tests exist to pin is that the approval **can only narrow**. It runs after
 * `HostGuard` and adds nothing to any allowlist.
 */
final class HostApprovalTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-key-not-real-0000000000000000abcd';

    private const HOST = 'odoo.example.test';

    // ── The gate itself ───────────────────────────────────────────────────────────────

    #[Test]
    public function an_unapproved_host_is_refused_even_when_the_allowlist_permits_it(): void
    {
        $connection = $this->liveConnection(approve: false);
        Http::fake([self::HOST.'/*' => Http::response([], 200)]);

        // The allowlist says yes, the address is public, the scheme and port are right. The
        // only thing missing is that nobody said this account may read this server.
        $this->expectException(UnsafeOdooHostException::class);
        $this->expectExceptionMessage('has not been approved');

        app(ProviderFactory::class)->for($connection)->searchRead('res.partner', [], ['id'], limit: 1);
    }

    #[Test]
    public function nothing_leaves_the_process_when_the_host_is_not_approved(): void
    {
        $connection = $this->liveConnection(approve: false);
        Http::fake();

        try {
            app(ProviderFactory::class)->for($connection)->searchRead('res.partner', [], ['id'], limit: 1);
        } catch (UnsafeOdooHostException) {
            // Expected.
        }

        // The point of checking before the request rather than after: an unapproved destination
        // never receives the API key, not even once.
        Http::assertNothingSent();
    }

    #[Test]
    public function an_approved_host_is_read_normally(): void
    {
        $connection = $this->liveConnection();
        Http::fake([self::HOST.'/*' => Http::response([], 200)]);

        app(ProviderFactory::class)->for($connection)->searchRead('res.partner', [], ['id'], limit: 1);

        Http::assertSentCount(1);
    }

    #[Test]
    public function approving_a_host_adds_it_to_no_allowlist(): void
    {
        $connection = $this->liveConnection(approve: false);
        $connection->forceFill(['base_url' => 'https://not-allowed.example.test'])->save();

        // Approved for this account, and still unreachable: the deployment allowlist is a
        // separate key to a separate lock, and this one cannot open it.
        HostApprovals::approve($connection, 'not-allowed.example.test', null);

        self::assertTrue(HostApprovals::isApproved($connection->fresh()));
        self::assertNotContains('not-allowed.example.test', (array) config('odoo.allowed_hosts'));

        Http::fake();
        $this->expectException(UnsafeOdooHostException::class);

        app(ProviderFactory::class)->for($connection->fresh())->searchRead('res.partner', [], ['id'], limit: 1);
    }

    #[Test]
    public function one_accounts_approval_is_not_anothers(): void
    {
        $alpha = $this->liveConnection();
        $beta = $this->secondLiveConnection(approve: false);

        self::assertTrue(HostApprovals::isApproved($alpha));
        self::assertFalse(
            HostApprovals::isApproved($beta),
            'two accounts on the same host are two separate approvals, which is the whole point',
        );
    }

    #[Test]
    public function repointing_a_connection_leaves_the_new_host_unapproved(): void
    {
        $connection = $this->liveConnection();
        self::assertTrue(HostApprovals::isApproved($connection));

        config(['odoo.allowed_hosts' => [self::HOST, 'elsewhere.example.test']]);
        $connection->forceFill(['base_url' => 'https://elsewhere.example.test'])->save();

        // The approval was for a host, not for the connection. Moving the connection somewhere
        // else does not bring the approval along, which is the case §12 is actually about.
        self::assertFalse(HostApprovals::isApproved($connection->fresh()));
    }

    #[Test]
    public function revoking_stops_the_next_request_not_the_next_save(): void
    {
        $connection = $this->liveConnection();
        Http::fake([self::HOST.'/*' => Http::response([], 200)]);

        $provider = app(ProviderFactory::class)->for($connection);
        $provider->searchRead('res.partner', [], ['id'], limit: 1);
        Http::assertSentCount(1);

        HostApprovals::revoke($connection, self::HOST, null);

        // The same provider object, already built, with the connection already loaded: the
        // check is per request, so a revocation reaches a synchronisation that is already
        // running rather than waiting for something to be saved.
        $this->expectException(UnsafeOdooHostException::class);
        $provider->searchRead('res.partner', [], ['id'], limit: 1);
    }

    // ── The record ────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_connection_that_predates_the_record_keeps_working_and_says_nobody_approved_it(): void
    {
        // What the migration wrote for every connection that already existed. Enforcing this on
        // a live mirror was not allowed to stop it, and recording a null approver on a row that
        // said "approved" would have been a lie in a security record.
        $connection = $this->liveConnection(approve: false);
        OdooHostApproval::query()->create([
            'odoo_connection_id' => $connection->id,
            'host' => self::HOST,
            'state' => OdooHostApproval::GRANDFATHERED,
        ]);

        self::assertTrue(HostApprovals::isApproved($connection));

        $described = HostApprovals::describe($connection);
        self::assertSame('grandfathered', $described['state']);
        self::assertFalse($described['approved_by_a_person']);
        self::assertStringContainsString('Nobody has approved it', $described['message']);
        self::assertNotEmpty($described['message_ar']);
    }

    #[Test]
    public function re_approving_a_revoked_host_revives_the_record_rather_than_writing_a_second(): void
    {
        $connection = $this->liveConnection();
        HostApprovals::revoke($connection, self::HOST, null);

        HostApprovals::approve($connection, self::HOST, $this->admin(), 'Back on.');

        self::assertSame(1, OdooHostApproval::query()->where('odoo_connection_id', $connection->id)->count());

        $approval = HostApprovals::covering($connection->fresh());
        self::assertNotNull($approval);
        self::assertNull($approval->revoked_at);
        self::assertSame('Back on.', $approval->note);
    }

    // ── The endpoints ─────────────────────────────────────────────────────────────────

    #[Test]
    public function the_owner_approves_the_host_their_connection_actually_names(): void
    {
        $connection = $this->liveConnection(approve: false);

        $this->actingAs($this->admin())
            ->postJson("/api/v1/admin/odoo/{$connection->id}/host-approval", [
                'host' => self::HOST,
                'note' => 'Our own Odoo Online database.',
            ])
            ->assertOk()
            ->assertJsonPath('data.host.approved', true)
            ->assertJsonPath('data.host.state', 'approved')
            ->assertJsonPath('data.host.approved_by_a_person', true)
            ->assertJsonPath('data.host.note', 'Our own Odoo Online database.');

        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.odoo_host_approved']);
    }

    #[Test]
    public function a_host_the_connection_does_not_name_cannot_be_approved(): void
    {
        $connection = $this->liveConnection(approve: false);

        // An endpoint that approved whatever host it was handed would be a way to authorise a
        // destination in advance and point a connection at it afterwards, which is the shape of
        // the attack the approval exists to stop.
        $this->actingAs($this->admin())
            ->postJson("/api/v1/admin/odoo/{$connection->id}/host-approval", ['host' => 'somewhere.else.test'])
            ->assertStatus(422)
            ->assertJsonPath('error', 'host_does_not_match')
            ->assertJsonPath('current_host', self::HOST);

        self::assertFalse(HostApprovals::isApproved($connection->fresh()));
        self::assertDatabaseCount('odoo_host_approvals', 0);
    }

    #[Test]
    public function a_host_the_deployment_refuses_cannot_be_approved_either(): void
    {
        $connection = $this->liveConnection(approve: false);
        $connection->forceFill(['base_url' => 'https://169.254.169.254'])->save();

        // Re-checked at approval time, not only when the base URL was saved: the allowlist is
        // deployment configuration and may have changed since, and a record approving a host
        // this server would refuse to reach would mean nothing.
        $this->actingAs($this->admin())
            ->postJson("/api/v1/admin/odoo/{$connection->id}/host-approval", ['host' => '169.254.169.254'])
            ->assertStatus(422)
            ->assertJsonPath('error', 'host_not_allowed');

        self::assertDatabaseCount('odoo_host_approvals', 0);
    }

    #[Test]
    public function revoking_through_the_endpoint_leaves_the_connection_enabled(): void
    {
        $connection = $this->liveConnection();
        $connection->forceFill(['is_active' => true])->save();

        $this->actingAs($this->admin())
            ->deleteJson("/api/v1/admin/odoo/{$connection->id}/host-approval", ['host' => self::HOST])
            ->assertOk()
            ->assertJsonPath('data.host.approved', false)
            ->assertJsonPath('data.is_active', true);

        // Revoking says "not this destination", not "not this account": nothing is disabled and
        // nothing is deleted, and the mirrored rows keep their provenance.
        self::assertTrue($connection->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.odoo_host_revoked']);
        $this->assertDatabaseCount('odoo_host_approvals', 1);
    }

    #[Test]
    public function revoking_a_host_that_was_never_approved_is_refused(): void
    {
        $connection = $this->liveConnection(approve: false);

        $this->actingAs($this->admin())
            ->deleteJson("/api/v1/admin/odoo/{$connection->id}/host-approval", ['host' => self::HOST])
            ->assertStatus(422)
            ->assertJsonPath('error', 'no_live_approval');
    }

    #[Test]
    public function an_added_account_is_told_to_approve_its_host_first(): void
    {
        $this->seedCompanies();
        config(['odoo.allowed_hosts' => ['second.odoo.example'], 'odoo.resolve_dns' => false]);

        $response = $this->actingAs($this->admin())
            ->postJson('/api/v1/admin/odoo', [
                'name' => 'Second account',
                'base_url' => 'https://second.odoo.example',
            ])
            ->assertCreated();

        self::assertFalse($response->json('data.host.approved'), 'adding an account approves nothing');
        self::assertSame('second.odoo.example', $response->json('data.host.host'));
        // Through the guided sequence rather than an English substring of a hard-coded list. The
        // list it used to read was five sentences that could not be said in Arabic; this names the
        // step, so the assertion is about what the owner is told to do rather than about wording.
        //
        // The server's own list allows this host, so the first of the two answers is there already,
        // and the step says that it is the server's and nobody's by name.
        self::assertSame(OdooSetupGuide::HOST_APPROVED, $response->json('meta.setup.next'));

        $steps = collect($response->json('meta.setup.steps'))->keyBy('key');

        self::assertSame(OdooSetupGuide::DONE, $steps[OdooSetupGuide::HOST_AUTHORIZED]['state']);
        self::assertSame('the_server_itself_allows_this_host', $steps[OdooSetupGuide::HOST_AUTHORIZED]['reason']);
        // Approving it for this account is the second answer and stays a person's, which is P2's
        // security half: an address allowed for one account opens it for no other.
        self::assertSame(OdooSetupGuide::WAITING, $steps[OdooSetupGuide::HOST_APPROVED]['state']);
        self::assertSame('api.v1.admin.odoo.host.approve', $steps[OdooSetupGuide::HOST_APPROVED]['action'], 'and names the route that does it');
    }

    #[Test]
    public function the_approval_record_is_not_counted_as_business_data(): void
    {
        $this->liveConnection();

        // An account that has been added and approved and has synchronised nothing: the only
        // row keyed to it is the approval.
        $connection = $this->secondLiveConnection();

        // It is keyed by the connection and deleted with it, but it is not the owner's business:
        // counting it in the mirror would make a connection that was merely approved report that
        // it holds data and refuse to be removed, and the inventory exists so that the decision
        // is made with accurate numbers.
        $inventory = ConnectionRetention::inventory($connection);

        self::assertArrayNotHasKey('odoo_host_approvals', $inventory['mirror']);
        self::assertSame(0, $inventory['mirror_total']);
        self::assertSame(1, $inventory['connection_records']['odoo_host_approvals']);
        self::assertFalse(ConnectionRetention::holdsData($connection));

        // And it is still removed with the account, rather than left behind saying that a
        // connection which no longer exists may reach a host.
        ConnectionRetention::purge($connection);
        $this->assertDatabaseMissing('odoo_host_approvals', ['odoo_connection_id' => $connection->id]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    private function liveConnection(bool $approve = true): OdooConnection
    {
        $this->seedPermissions();
        [$connection] = $this->seedCompanies();

        config(['odoo.allowed_hosts' => [self::HOST], 'odoo.resolve_dns' => false]);

        $connection->forceFill(['base_url' => 'https://'.self::HOST, 'provider' => 'json2']);
        $connection->setApiKey(self::KEY);
        $connection->save();

        if ($approve) {
            $this->approveHost($connection);
        }

        return $connection->fresh();
    }

    private function secondLiveConnection(bool $approve = true): OdooConnection
    {
        $connection = OdooConnection::query()->create([
            'name' => 'Second account',
            'base_url' => 'https://'.self::HOST,
            'provider' => 'json2',
            'is_active' => true,
            'timeout_seconds' => 30,
            'max_concurrency' => 2,
            'max_retries' => 1,
            'page_size' => 100,
            'circuit_state' => 'closed',
            'consecutive_failures' => 0,
            'health_state' => 'unknown',
        ]);

        if ($approve) {
            $this->approveHost($connection);
        }

        return $connection->fresh();
    }

    private function admin(): User
    {
        $this->seedPermissions();

        $admin = $this->userWithEverything();
        $admin->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();

        return $admin;
    }
}
