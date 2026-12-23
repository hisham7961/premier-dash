<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Access\Permissions;
use App\Domain\Access\TwoFactor;
use App\Domain\Odoo\Exceptions\UnsafeOdooHostException;
use App\Domain\Odoo\Support\AuthorizedHosts;
use App\Domain\Odoo\Support\HostGuard;
use App\Models\OdooAuthorizedHost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Authorising an Odoo host from inside the product, instead of from a file on the server.
 *
 * The owner reported this one directly: adding a second Odoo account failed with *"Odoo host
 * '…' is not in the configured allowlist. Add it to ODOO_ALLOWED_HOSTS before connecting"*, and
 * they could find no interface for doing so. There was none. `ODOO_ALLOWED_HOSTS` is an
 * environment variable on a deployment they have no shell on, and the only host question with a
 * screen behind it was the narrower one — `odoo_host_approvals`, which says *which account* may
 * use a host this installation already permits.
 *
 * So this is the wider question given a record, and the property every test here exists to pin is
 * that it **widens exactly one clause**. `HostGuard::assertSafe()` checks the scheme, the port,
 * embedded credentials, the name, and the address a name resolves to. Authorising a host answers
 * the name and touches nothing else: an authorised host on http, on a port nobody allowed, or
 * resolving into a private range is refused exactly as before.
 *
 * It is also unioned with the environment rather than replacing it, because a deployment that
 * lists its hosts there must keep working untouched. The report is explicit: *"existing
 * environment-based authorized hosts must remain compatible"*, and *"do not solve this problem by
 * disabling the allowlist or removing SSRF protection."*
 */
final class AuthorizedHostTest extends TestCase
{
    use RefreshDatabase;

    private const FROM_ENV = 'configured.odoo.test';

    private const AUTHORIZED = 'second-account.odoo.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->seedCompanies();

        // The deployment's own list, and no DNS: every test here is about the name clause, and
        // `HostGuardIpRangeTest` is where the address check is exercised.
        config(['odoo.allowed_hosts' => [self::FROM_ENV], 'odoo.resolve_dns' => false]);
    }

    // ── The gate ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_host_nobody_authorised_is_refused_and_the_message_names_a_screen(): void
    {
        try {
            HostGuard::fromConfig()->assertSafe('https://'.self::AUTHORIZED.'/');
            self::fail('an unauthorised host should not pass the guard');
        } catch (UnsafeOdooHostException $e) {
            self::assertStringContainsString('not authorised for this installation', $e->getMessage());

            // The old wording sent the owner to a file on a machine they cannot log into.
            self::assertStringNotContainsString('ODOO_ALLOWED_HOSTS', $e->getMessage());

            // And it says it in Arabic, because it is an instruction and not a log line.
            self::assertNotNull($e->messageAr);
            self::assertStringContainsString('حسابات أودو', (string) $e->messageAr);
        }
    }

    #[Test]
    public function authorising_a_host_makes_it_reachable_without_touching_the_server(): void
    {
        $this->actingAs($this->admin());

        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])
            ->assertCreated()
            ->assertJsonPath('data.host', self::AUTHORIZED)
            ->assertJsonPath('data.live', true);

        // The assertion is that this does not throw. `assertSafe` returns void, so the fact of
        // reaching the next line is the result.
        HostGuard::fromConfig()->assertSafe('https://'.self::AUTHORIZED.'/');
        self::assertTrue(true, 'the authorised host passed the guard');

        // Nothing on the server changed. The environment's list is exactly what it was.
        self::assertSame([self::FROM_ENV], config('odoo.allowed_hosts'));
    }

    #[Test]
    public function the_environment_list_keeps_working_exactly_as_it_did(): void
    {
        $this->actingAs($this->admin());
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertCreated();

        // Unioned, not replaced: a deployment that lists its hosts in the environment is not
        // broken by the first row anybody writes in the table.
        HostGuard::fromConfig()->assertSafe('https://'.self::FROM_ENV.'/');
        self::assertTrue(true, 'the configured host still passed the guard');
    }

    /**
     * Revoking takes effect at the next request, not the next deploy — which is what the report
     * means by immediate revocation, given that the alternative was editing an environment
     * variable and restarting the server.
     */
    #[Test]
    public function revoking_a_host_closes_it_at_the_next_request(): void
    {
        $this->actingAs($this->admin());
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertCreated();

        HostGuard::fromConfig()->assertSafe('https://'.self::AUTHORIZED.'/');

        $this->deleteJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])
            ->assertOk()
            ->assertJsonPath('data.live', false);

        $this->expectException(UnsafeOdooHostException::class);
        HostGuard::fromConfig()->assertSafe('https://'.self::AUTHORIZED.'/');
    }

    /** A synchronisation worker makes one guard and holds it for a whole dataset, and lives for weeks. */
    #[Test]
    public function a_guard_that_is_already_in_use_learns_of_a_host_given_and_taken_back(): void
    {
        $this->actingAs($this->admin());
        $inTheWorker = HostGuard::fromConfig();
        $passes = static function () use ($inTheWorker): bool {
            try {
                $inTheWorker->assertSafe('https://'.self::AUTHORIZED.'/');

                return true;
            } catch (UnsafeOdooHostException) {
                return false;
            }
        };

        self::assertFalse($passes());
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertCreated();
        self::assertTrue($passes(), 'authorised, and the next request still refused');
        $this->deleteJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertOk();
        self::assertFalse($passes(), 'withdrawn, and the next request still sent');
    }

    /** Where the permission of an account that was already here comes from is on record, and that is all. */
    #[Test]
    public function a_host_carried_over_from_the_server_is_a_record_and_no_permission_of_its_own(): void
    {
        OdooAuthorizedHost::query()->create(['host' => self::FROM_ENV, 'origin' => OdooAuthorizedHost::BY_THE_SERVER, 'authorized_at' => now()]);
        $this->actingAs($this->admin());

        HostGuard::fromConfig()->assertSafe('https://'.self::FROM_ENV.'/');
        $this->getJson('/api/v1/admin/odoo/hosts')->assertOk()
            ->assertJsonPath('data.0.origin', 'server')
            ->assertJsonPath('data.0.authorized_by', null)
            ->assertJsonPath('data.0.reachable', true);
        $this->deleteJson('/api/v1/admin/odoo/hosts', ['host' => self::FROM_ENV])->assertStatus(422)->assertJsonPath('error', 'host_is_set_on_the_server');

        // Taken out on the server, it is closed, whatever the record says.
        config(['odoo.allowed_hosts' => []]);
        self::assertNull(AuthorizedHosts::saidBy(self::FROM_ENV));
        $this->getJson('/api/v1/admin/odoo/hosts')->assertOk()->assertJsonPath('data.0.reachable', false);
        $this->deleteJson('/api/v1/admin/odoo/hosts', ['host' => self::FROM_ENV])->assertStatus(422)->assertJsonPath('error', 'host_not_authorized');

        // Until somebody answers for it by name.
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::FROM_ENV])->assertOk();
        self::assertSame(OdooAuthorizedHost::BY_A_PERSON, AuthorizedHosts::saidBy(self::FROM_ENV));
    }

    /** A success that changed nothing would be believed. */
    #[Test]
    public function taking_back_a_host_that_the_server_allows_as_well_says_that_it_stays_open(): void
    {
        config(['odoo.allowed_hosts' => ['*.odoo.test']]);
        $this->actingAs($this->admin());
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertCreated();

        $answer = $this->deleteJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertOk()->assertJsonPath('data.reachable', true);
        self::assertNotSame('', trim((string) $answer->json('meta.note')));
        self::assertNotSame('', trim((string) $answer->json('meta.note_ar')));
        self::assertSame(OdooAuthorizedHost::BY_THE_SERVER, AuthorizedHosts::saidBy(self::AUTHORIZED));
    }

    #[Test]
    public function a_revoked_host_keeps_its_row_and_both_names(): void
    {
        $authoriser = $this->admin();
        $this->actingAs($authoriser);
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED, 'note' => 'Second account'])->assertCreated();
        $this->deleteJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertOk();

        $row = OdooAuthorizedHost::query()->where('host', self::AUTHORIZED)->firstOrFail();

        // Who opened a destination and who closed it is what an audit asks a year later, and a
        // deleted row answers neither.
        self::assertSame($authoriser->id, $row->authorized_by);
        self::assertSame($authoriser->id, $row->revoked_by);
        self::assertNotNull($row->revoked_at);
        self::assertSame('Second account', $row->note);
    }

    #[Test]
    public function re_authorising_a_revoked_host_revives_its_row_rather_than_writing_a_second(): void
    {
        $this->actingAs($this->admin());
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertCreated();
        $this->deleteJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertOk();
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertOk();

        self::assertSame(1, OdooAuthorizedHost::query()->where('host', self::AUTHORIZED)->count());
        self::assertNull(OdooAuthorizedHost::query()->where('host', self::AUTHORIZED)->value('revoked_at'));
    }

    // ── What authorising does not do ──────────────────────────────────────────────────

    /**
     * The property this whole change turns on. Authorising answers the **name** clause and
     * nothing else, so every other protection stands untouched on an authorised host.
     */
    #[Test]
    public function an_authorised_host_is_still_refused_over_http(): void
    {
        $this->actingAs($this->admin());
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertCreated();

        $this->expectException(UnsafeOdooHostException::class);
        $this->expectExceptionMessage('must use https');

        HostGuard::fromConfig()->assertSafe('http://'.self::AUTHORIZED.'/');
    }

    #[Test]
    public function an_authorised_host_is_still_refused_on_a_port_nobody_allowed(): void
    {
        $this->actingAs($this->admin());
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertCreated();

        $this->expectException(UnsafeOdooHostException::class);
        $this->expectExceptionMessage('is not allowed');

        HostGuard::fromConfig()->assertSafe('https://'.self::AUTHORIZED.':8443/');
    }

    #[Test]
    public function an_authorised_host_is_still_refused_with_credentials_in_the_url(): void
    {
        $this->actingAs($this->admin());
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertCreated();

        $this->expectException(UnsafeOdooHostException::class);
        $this->expectExceptionMessage('must not embed credentials');

        HostGuard::fromConfig()->assertSafe('https://user:secret@'.self::AUTHORIZED.'/');
    }

    // ── The port beside the host ──────────────────────────────────────────────────────

    /** An Odoo on a server of its own often answers elsewhere than on 443, and only a server setting could allow it. */
    #[Test]
    public function a_port_is_open_on_its_own_host_only(): void
    {
        $this->actingAs($this->admin());
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED, 'port' => 8443])->assertCreated()->assertJsonPath('data.ports', [8443]);
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => 'a-third.odoo.test'])->assertCreated();

        self::assertTrue($this->goesOut(self::AUTHORIZED.':8443'));
        self::assertTrue($this->goesOut(self::AUTHORIZED), 'and the usual one as before');
        self::assertFalse($this->goesOut(self::AUTHORIZED.':9443'));
        self::assertFalse($this->goesOut('a-third.odoo.test:8443'));
        self::assertFalse($this->goesOut(self::FROM_ENV.':8443'), 'nor on a host the server itself allows');
    }

    #[Test]
    public function the_port_of_a_pasted_address_is_taken_and_who_authorised_the_host_stays(): void
    {
        $first = $this->admin();
        $this->actingAs($first)->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED, 'note' => 'The second account'])->assertCreated();
        $this->actingAs($this->admin())->postJson('/api/v1/admin/odoo/hosts', ['host' => 'https://'.self::AUTHORIZED.':8443/web'])->assertOk()->assertJsonPath('data.port', 8443);

        $host = OdooAuthorizedHost::query()->sole();
        self::assertSame([$first->id, 'The second account'], [$host->authorized_by, $host->note]);
        self::assertNotSame($first->id, $host->ports()->sole()->authorized_by);
    }

    /** What the address check refuses it refuses on every port, for a request and when somebody allows the port. */
    #[Test]
    public function no_port_leads_into_a_private_network(): void
    {
        foreach (['10.0.0.5', '127.0.0.1', '169.254.169.254', '::ffff:192.168.1.4'] as $inside) {
            $guard = new HostGuard([self::AUTHORIZED], [443], true, static fn (): array => [$inside], static fn (): array => [8443]);

            try {
                $guard->assertSafe('https://'.self::AUTHORIZED.':8443/');
                self::fail($inside.' was reached through an allowed port');
            } catch (UnsafeOdooHostException $e) {
                self::assertStringContainsString('non-public', $e->getMessage());
            }
        }

        $this->actingAs($this->admin());
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => '10.0.0.5:8443'])->assertStatus(422)->assertJsonPath('error', 'host_is_an_address');
        self::assertSame(0, OdooAuthorizedHost::query()->count());
    }

    #[Test]
    public function a_closed_port_stays_closed_and_the_host_open_until_the_host_is_closed_too(): void
    {
        $this->actingAs($this->admin());
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED, 'port' => 8443])->assertCreated();
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED, 'port' => 9443])->assertOk();

        $this->deleteJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED, 'port' => 8443])->assertOk();
        self::assertSame([false, true, true], [$this->goesOut(self::AUTHORIZED.':8443'), $this->goesOut(self::AUTHORIZED.':9443'), $this->goesOut(self::AUTHORIZED)]);

        // The other one goes with the host, and does not come back with it.
        $this->deleteJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertOk();
        self::assertFalse($this->goesOut(self::AUTHORIZED.':9443'));
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertOk();
        self::assertSame([true, false], [$this->goesOut(self::AUTHORIZED), $this->goesOut(self::AUTHORIZED.':9443')]);

        $trail = DB::table('audit_logs')->pluck('action')->countBy();
        self::assertSame([2, 1, 1, 1], [
            $trail['admin.odoo_host_authorized'], $trail['admin.odoo_host_port_allowed'],
            $trail['admin.odoo_host_port_revoked'], $trail['admin.odoo_host_authorization_revoked'],
        ]);
    }

    #[Test]
    public function a_port_that_cannot_be_an_odoo_is_refused_with_its_reason_and_nothing_is_kept(): void
    {
        $this->actingAs($this->admin());

        foreach ([
            'port_another_service' => ['host' => self::AUTHORIZED, 'port' => 25],
            'port_no_such_port' => ['host' => 'https://'.self::AUTHORIZED.':99999/'],
            'port_not_encrypted' => ['host' => 'http://'.self::AUTHORIZED.':8069/web'],
            'port_said_twice' => ['host' => self::AUTHORIZED.':8443', 'port' => 9443],
        ] as $error => $typed) {
            $this->postJson('/api/v1/admin/odoo/hosts', $typed)->assertStatus(422)->assertJsonPath('error', $error);
        }

        self::assertSame(0, OdooAuthorizedHost::query()->count());
    }

    private function goesOut(string $hostAndPort): bool
    {
        try {
            HostGuard::fromConfig()->assertSafe('https://'.$hostAndPort.'/');

            return true;
        } catch (UnsafeOdooHostException) {
            return false;
        }
    }

    // ── What may be authorised ────────────────────────────────────────────────────────

    #[Test]
    public function a_pattern_is_refused_so_that_a_person_decides_each_host(): void
    {
        $this->actingAs($this->admin());

        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => '*.odoo.test'])
            ->assertStatus(422)
            ->assertJsonPath('error', 'host_not_a_single_name');

        self::assertSame(0, OdooAuthorizedHost::query()->count());
    }

    #[Test]
    public function an_ip_address_is_refused_because_a_name_can_be_checked_again(): void
    {
        $this->actingAs($this->admin());

        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => '203.0.113.9'])
            ->assertStatus(422)
            ->assertJsonPath('error', 'host_is_an_address');
    }

    #[Test]
    public function a_bare_internal_name_is_refused(): void
    {
        $this->actingAs($this->admin());

        foreach (['localhost', 'odoo', 'intranet'] as $name) {
            $this->postJson('/api/v1/admin/odoo/hosts', ['host' => $name])
                ->assertStatus(422)
                ->assertJsonPath('error', 'host_not_a_public_name');
        }
    }

    /**
     * The guard runs **before** the row is written, so a host this server could not reach is
     * refused with the reason rather than stored as a record that authorises nothing.
     *
     * Proven through the port clause, which is deterministic and needs no DNS: with 443 off the
     * allowed list, `https://host/` cannot pass, and the only way this request can fail that way
     * is if the guard was consulted.
     */
    #[Test]
    public function a_host_this_server_could_not_reach_is_refused_at_the_moment_it_is_authorised(): void
    {
        config(['odoo.allowed_ports' => [8443]]);

        $this->actingAs($this->admin());

        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])
            ->assertStatus(422)
            ->assertJsonPath('error', 'host_not_reachable_safely');

        self::assertSame(0, OdooAuthorizedHost::query()->count());
    }

    #[Test]
    public function a_whole_url_a_port_and_odd_casing_all_name_one_host(): void
    {
        $this->actingAs($this->admin());

        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => 'HTTPS://'.strtoupper(self::AUTHORIZED).':443/odoo/'])
            ->assertCreated()
            ->assertJsonPath('data.host', self::AUTHORIZED);

        // One host, one row, one state — so revoking it cannot leave a second spelling live.
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED.'.'])->assertOk();

        self::assertSame(1, OdooAuthorizedHost::query()->count());
    }

    #[Test]
    public function a_host_the_server_environment_names_cannot_be_revoked_from_here(): void
    {
        $this->actingAs($this->admin());

        $this->deleteJson('/api/v1/admin/odoo/hosts', ['host' => self::FROM_ENV])
            ->assertStatus(422)
            ->assertJsonPath('error', 'host_is_set_on_the_server');

        // And it keeps working, because reporting a success that changed nothing would be worse
        // than refusing.
        HostGuard::fromConfig()->assertSafe('https://'.self::FROM_ENV.'/');
    }

    // ── Who may do it ─────────────────────────────────────────────────────────────────

    #[Test]
    public function the_list_names_both_sources_and_keeps_them_apart(): void
    {
        $this->actingAs($this->admin());
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED, 'note' => 'Second account'])->assertCreated();

        $body = $this->getJson('/api/v1/admin/odoo/hosts')->assertOk()->json();

        self::assertSame(self::AUTHORIZED, $body['data'][0]['host']);
        self::assertTrue($body['data'][0]['live']);
        self::assertNotNull($body['data'][0]['authorized_by']);

        // A reader who cannot tell which list a host is on cannot tell whether the button beside
        // it will do anything.
        self::assertSame([self::FROM_ENV], $body['meta']['from_environment']);
        self::assertNotSame('', trim((string) $body['meta']['from_environment_note_ar']));
    }

    #[Test]
    public function managing_odoo_is_required_to_read_or_change_the_list(): void
    {
        $this->actingAs($this->userWith([Permissions::ADMIN_VIEW], [], isOwner: false));

        $this->getJson('/api/v1/admin/odoo/hosts')->assertForbidden();
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertForbidden();
        $this->deleteJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertForbidden();
    }

    /**
     * Authorising a destination is behind re-authentication with every other verb that decides
     * one. Asserted with a real token, because `Reauthentication::isFresh(null)` is true and a
     * test written with `actingAs()` alone would pass whether the route were in the group or not.
     */
    #[Test]
    public function changing_the_list_needs_a_recently_typed_password(): void
    {
        $user = $this->admin();
        $stale = $this->tokenFor($user, confirmed: false);

        $this->withToken($stale)
            ->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])
            ->assertForbidden()
            ->assertJsonPath('error', 'reauth_required');

        // Reading the list is not a change and is not behind it.
        $this->withToken($stale)->getJson('/api/v1/admin/odoo/hosts')->assertOk();

        // Sanctum's guard caches the first user it resolves, so without this the fresh token is
        // never looked at and the request answers as the stale one did. Trap 1 in RESUME_HERE.
        $this->app['auth']->forgetGuards();

        $fresh = $this->tokenFor($user, confirmed: true);
        $this->withToken($fresh)
            ->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])
            ->assertCreated();
    }

    #[Test]
    public function both_changes_are_on_the_audit_trail(): void
    {
        $this->actingAs($this->admin());
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertCreated();
        $this->deleteJson('/api/v1/admin/odoo/hosts', ['host' => self::AUTHORIZED])->assertOk();

        $actions = DB::table('audit_logs')->pluck('action')->all();

        self::assertContains('admin.odoo_host_authorized', $actions);
        self::assertContains('admin.odoo_host_authorization_revoked', $actions);
    }

    private function admin(): User
    {
        $user = $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_ODOO],
            [],
            isOwner: true,
        );

        $user->forceFill([
            'two_factor_secret' => app(TwoFactor::class)->generateSecret(),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user->fresh();
    }

    private function tokenFor(User $user, bool $confirmed): string
    {
        $plain = $user->createToken('Test device', $user->permissionKeys() ?: ['*'])->plainTextToken;

        $row = PersonalAccessToken::findToken($plain);
        self::assertInstanceOf(PersonalAccessToken::class, $row);
        $row->forceFill(['reauth_confirmed_at' => $confirmed ? now() : null])->save();

        return $plain;
    }
}
