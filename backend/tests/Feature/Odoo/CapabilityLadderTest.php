<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Access\Permissions;
use App\Domain\Odoo\CapabilityLadder;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\OdooAuthenticationException;
use App\Domain\Odoo\Exceptions\OdooRequestException;
use App\Domain\Odoo\Exceptions\OdooTransportException;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Odoo\Support\OdooErrorDiagnostics;
use App\Models\OdooConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LadderProvider;
use Tests\TestCase;

/**
 * A connection may not call itself healthy until its required capabilities have been verified.
 *
 * The owner's second account showed a green tick, the words "Connected. 0 company(ies) visible",
 * a verified timestamp and JSON-2, while all thirty-three field discoveries failed. The client
 * bug behind it is fixed; this is about the other half of it — that "healthy" was written from a
 * single probe whose only test was that nothing threw, so one reachable endpoint was published as
 * a working integration.
 *
 * The owner asked for eight capabilities to be told apart. These tests are that each one is
 * answered by a call rather than inferred, that a rung below a failure reads `not_attempted`
 * rather than passed or failed, and that only a ladder with every REQUIRED rung passing may write
 * `healthy`.
 */
final class CapabilityLadderTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_server_that_answers_everything_verifies_every_required_rung(): void
    {
        $ladder = CapabilityLadder::probe($this->working());

        self::assertTrue($ladder->verified());
        self::assertNull($ladder->failedAt());

        foreach (CapabilityLadder::REQUIRED as $rung) {
            self::assertSame(
                CapabilityLadder::PASSED,
                $ladder->stateOf($rung),
                $rung.' was not shown to work, and the ladder says it was',
            );
        }
    }

    /**
     * Nothing answered: reachability failed and nothing below it was tested.
     *
     * A transport failure is told from a refusal by the exception's own type, never by its
     * message — a message reaches a stored field only through the redactor.
     */
    #[Test]
    public function a_server_that_does_not_answer_fails_at_reachability(): void
    {
        $ladder = CapabilityLadder::probe($this->refusing(
            new OdooTransportException('cURL error 6: Could not resolve host', 'dns_failure', ['model' => 'res.company']),
        ));

        self::assertFalse($ladder->verified());
        self::assertSame(CapabilityLadder::REACHABLE, $ladder->failedAt());
        self::assertSame(CapabilityLadder::FAILED, $ladder->stateOf(CapabilityLadder::REACHABLE));

        // And everything after it is untested, which is a third answer and not a failure.
        foreach ([CapabilityLadder::AUTHENTICATION, CapabilityLadder::FIELD_DISCOVERY, CapabilityLadder::DATA_ACCESS] as $rung) {
            self::assertSame(CapabilityLadder::NOT_ATTEMPTED, $ladder->stateOf($rung));
        }
    }

    /**
     * Something answered and would not authenticate: reachability passed, authentication did not.
     *
     * This is the owner's own case once the client stopped reading a login redirect as an answer.
     * The two rungs have to be separate, because they send the owner to different settings.
     */
    #[Test]
    public function a_key_the_database_will_not_accept_fails_at_authentication(): void
    {
        $ladder = CapabilityLadder::probe($this->refusing(
            new OdooAuthenticationException('Odoo rejected the API key (401).', ['model' => 'res.company']),
        ));

        self::assertFalse($ladder->verified());
        self::assertSame(CapabilityLadder::AUTHENTICATION, $ladder->failedAt());
        // The address was fine: something answered there and refused. The two rungs send the
        // owner to different settings, so they are never collapsed into one.
        self::assertSame(CapabilityLadder::PASSED, $ladder->stateOf(CapabilityLadder::REACHABLE));
        self::assertSame(CapabilityLadder::FAILED, $ladder->stateOf(CapabilityLadder::AUTHENTICATION));
    }

    /** A redirect is Odoo declining to authenticate, and is filed as such. */
    #[Test]
    public function a_redirect_is_filed_under_authentication_and_not_under_reachability(): void
    {
        $ladder = CapabilityLadder::probe($this->refusing(
            new OdooRequestException(
                'Odoo answered res.company.search_count with a redirect (302) instead of a result.',
                'redirect_to_login',
                ['model' => 'res.company', 'retry' => OdooErrorDiagnostics::DETERMINISTIC],
            ),
        ));

        self::assertSame(CapabilityLadder::AUTHENTICATION, $ladder->failedAt());
        self::assertSame(CapabilityLadder::NOT_ATTEMPTED, $ladder->stateOf(CapabilityLadder::FIELD_DISCOVERY));
    }

    /**
     * The owner's account exactly: authenticated, and no field map.
     *
     * Reachability and authentication pass — the key works — and discovery is where it stops. The
     * ladder reports that, and `verified()` is false, so nothing may write `healthy`.
     */
    #[Test]
    public function a_connection_with_no_field_map_is_authenticated_and_not_verified(): void
    {
        $ladder = CapabilityLadder::probe(new LadderProvider(fields: []));

        self::assertSame(CapabilityLadder::PASSED, $ladder->stateOf(CapabilityLadder::REACHABLE));
        self::assertSame(CapabilityLadder::PASSED, $ladder->stateOf(CapabilityLadder::AUTHENTICATION));
        self::assertSame(CapabilityLadder::FAILED, $ladder->stateOf(CapabilityLadder::FIELD_DISCOVERY));
        self::assertSame(CapabilityLadder::FIELD_DISCOVERY, $ladder->failedAt());
        self::assertFalse($ladder->verified(), 'a connection with no field map is not a healthy one');
    }

    /**
     * An integration user who can see no company has not verified company access.
     *
     * "Connected. 0 company(ies) visible" was published as success. It is not: nothing can be read
     * in a company's context when there is no company.
     */
    #[Test]
    public function an_integration_user_who_sees_no_company_has_not_verified_company_access(): void
    {
        $ladder = CapabilityLadder::probe(new LadderProvider(companies: []));

        self::assertSame(CapabilityLadder::FAILED, $ladder->stateOf(CapabilityLadder::COMPANY_ACCESS));
        self::assertSame(CapabilityLadder::COMPANY_ACCESS, $ladder->failedAt());
        self::assertFalse($ladder->verified());
        // Data access was never asked, because there was no company to ask it in.
        self::assertSame(CapabilityLadder::NOT_ATTEMPTED, $ladder->stateOf(CapabilityLadder::DATA_ACCESS));
    }

    /**
     * The version and the series are reported and do not block.
     *
     * A server that will not name itself can still be read from, and this platform refuses to
     * assume a version it did not read. So the rung says "not known" and the connection is still
     * healthy — the opposite rule from the five required ones, stated here so it stays.
     */
    #[Test]
    public function a_server_that_will_not_name_its_version_is_still_verified(): void
    {
        $ladder = CapabilityLadder::probe(new LadderProvider(
            version: ['server_version' => null, 'server_version_info' => null, 'server_serie' => null],
        ));

        self::assertSame(CapabilityLadder::FAILED, $ladder->stateOf(CapabilityLadder::VERSION));
        self::assertSame(CapabilityLadder::FAILED, $ladder->stateOf(CapabilityLadder::API));
        self::assertTrue($ladder->verified(), 'an unnamed version is not a refused read');
        self::assertNull($ladder->failedAt());
    }

    /** Synchronisation is a fact about history, supplied rather than probed. */
    #[Test]
    public function synchronisation_is_the_callers_answer_and_not_the_probes(): void
    {
        $ladder = CapabilityLadder::probe($this->working());

        self::assertSame(CapabilityLadder::NOT_ATTEMPTED, $ladder->stateOf(CapabilityLadder::SYNCHRONISATION));

        self::assertSame(
            CapabilityLadder::FAILED,
            $ladder->withSynchronisation(false)->stateOf(CapabilityLadder::SYNCHRONISATION),
        );

        // And a connection nothing has come across through is still healthy: it is a connection
        // that works and has not been used, which is a different thing from a broken one.
        self::assertTrue($ladder->withSynchronisation(false)->verified());
    }

    /** Every rung is on the wire, in order, with both sentences and whether it is required. */
    #[Test]
    public function the_wire_carries_every_rung_in_order_and_in_both_languages(): void
    {
        $rows = CapabilityLadder::probe($this->working())->toArray();

        self::assertSame(CapabilityLadder::RUNGS, array_column($rows, 'capability'));

        foreach ($rows as $row) {
            self::assertArrayHasKey('en', $row['title']);
            self::assertArrayHasKey('ar', $row['title']);
            self::assertNotSame('', trim($row['title']['ar']), $row['capability'].' has no Arabic title');
            self::assertSame(
                in_array($row['capability'], CapabilityLadder::REQUIRED, true),
                $row['required'],
            );
        }
    }

    /**
     * The endpoint writes `healthy` only for a verified ladder, and keeps the evidence.
     *
     * A health tick whose evidence is gone is the tick this work replaced, so the ladder and the
     * time it was taken are stored on the row.
     */
    #[Test]
    public function the_connection_test_records_the_ladder_and_degrades_an_unverified_account(): void
    {
        $this->seedPermissions();
        [$connection] = $this->seedCompanies();

        $connection->forceFill(['provider' => 'json2', 'health_state' => 'unknown'])->save();

        $this->swap(ProviderFactory::class, new class(new LadderProvider(companies: [])) extends ProviderFactory
        {
            public function __construct(private readonly LadderProvider $provider)
            {
                // Deliberately no parent constructor: this stands in for the factory whole.
            }

            public function for(OdooConnection $connection): OdooProvider
            {
                return $this->provider;
            }
        });

        $admin = $this->userWith([Permissions::ADMIN_MANAGE_ODOO], [], isOwner: true);
        $admin->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();

        $response = $this->actingAs($admin)
            ->postJson("/api/v1/admin/odoo/{$connection->id}/test", ['confirm' => true])
            ->assertOk();

        self::assertFalse($response->json('meta.capabilities_verified'));
        self::assertSame(CapabilityLadder::COMPANY_ACCESS, $response->json('meta.capabilities_failed_at'));

        $connection->refresh();

        self::assertSame(
            'degraded',
            $connection->health_state,
            'an account that can see no company was presented as fully healthy',
        );
        self::assertNotNull($connection->capabilities_checked_at);
        self::assertSame(
            CapabilityLadder::RUNGS,
            array_column($connection->capability_ladder, 'capability'),
            'the evidence for the verdict has to outlive the request that produced it',
        );
    }

    private function working(): LadderProvider
    {
        return new LadderProvider;
    }

    /** A provider whose very first read throws, for the two rungs above everything else. */
    private function refusing(\Throwable $failure): LadderProvider
    {
        return new LadderProvider(countFails: $failure);
    }
}
