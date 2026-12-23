<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\CapabilityLadder;
use App\Domain\Odoo\HostApprovals;
use App\Domain\Odoo\OdooSetupGuide;
use App\Models\Company;
use App\Models\OdooAuthorizedHost;
use App\Models\OdooConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §13's P2's last piece: the guided sequence, and that it is a reading rather than a record.
 *
 * Thirteen steps were reachable and no sequence was, so an owner who had done six had no way to
 * learn which seventh was next. What these tests hold is that the answer comes from the state the
 * other endpoints already maintain — which means it moves **backwards** when state is withdrawn, and
 * that is the property worth pinning: a stored step would still say "host approved" after somebody
 * revoked the host.
 */
final class OdooSetupGuideTest extends TestCase
{
    use RefreshDatabase;

    /** The host used here is the one `.env.example` names, and the server's own list counts too. */
    protected function setUp(): void
    {
        parent::setUp();

        config(['odoo.allowed_hosts' => []]);
    }

    private function connection(array $overrides = []): OdooConnection
    {
        /** @var OdooConnection $connection */
        $connection = OdooConnection::query()->create($overrides + [
            'name' => 'Primary',
            'base_url' => 'https://your-company.odoo.example',
            'provider' => 'mock',
            'is_active' => false,
            'health_state' => 'unknown',
            'circuit_state' => 'closed',
            'consecutive_failures' => 0,
        ]);

        return $connection;
    }

    private function authoriseHost(string $host = 'your-company.odoo.example'): void
    {
        OdooAuthorizedHost::query()->firstOrCreate(['host' => $host], ['authorized_at' => now()]);
    }

    /**
     * A connection with everything before the companies done, so a test about a later step is
     * about that step.
     *
     * The guide blocks every step behind the first unfinished one, which is the behaviour these
     * tests exist to hold — so asserting a late step's own reason means satisfying the early ones
     * first, rather than reading `a_step_before_this_one_is_not_done` and calling it the answer.
     */
    /**
     * A stored ladder with every required rung passed.
     *
     * Written out rather than probed, because this suite is about the guide's own reading of the
     * record: what puts a real ladder there is `OdooConnectionController::test`, which has its own
     * suite.
     *
     * @return list<array<string, mixed>>
     */
    private static function verifiedLadder(): array
    {
        return array_map(
            static fn (string $capability): array => [
                'capability' => $capability,
                'state' => CapabilityLadder::PASSED,
                'required' => true,
                'detail' => 'Recorded by the fixture.',
                'detail_ar' => 'سجّله التثبيت التجريبي.',
            ],
            CapabilityLadder::REQUIRED,
        );
    }

    private function readyForCompanies(array $overrides = []): OdooConnection
    {
        $connection = $this->connection($overrides + [
            'api_key_encrypted' => 'whatever-encrypt-produced',
            'api_key_expires_at' => now()->addMonth(),
            'verified_at' => now(),
            'version_info' => ['server_version' => '19.0'],
            'server_capabilities' => ['read_only_confirmed' => true],
            // Probed and passed. An account that is "fully set up" has been shown able to read
            // what a synchronisation needs, which is now a step of its own: before it was, an
            // account could reach the end of this guide having never discovered a field.
            'capability_ladder' => self::verifiedLadder(),
            'capabilities_checked_at' => now(),
        ]);

        $this->authoriseHost(HostApprovals::hostOf((string) $connection->base_url));
        $this->approveHost($connection);

        return $connection;
    }

    /** @return array<string, array{state: string, reason: string}> */
    private function byKey(OdooConnection $connection): array
    {
        $out = [];

        foreach (OdooSetupGuide::for($connection)['steps'] as $step) {
            $out[$step['key']] = ['state' => $step['state'], 'reason' => $step['reason']];
        }

        return $out;
    }

    #[Test]
    public function a_new_account_is_at_the_first_step_and_everything_after_it_is_blocked(): void
    {
        $guide = OdooSetupGuide::for($this->connection());

        self::assertFalse($guide['complete']);
        self::assertSame(OdooSetupGuide::HOST_AUTHORIZED, $guide['next']);
        self::assertSame(0, $guide['done']);

        // One thing to do next, not eleven. Marking every unfinished step "waiting" is what made
        // the separate endpoints hard to use in the first place.
        $waiting = array_filter($guide['steps'], static fn (array $s): bool => $s['state'] === OdooSetupGuide::WAITING);

        self::assertCount(1, $waiting);
    }

    /** Beside the account whose host somebody authorised by name: the page can tell the two apart. */
    #[Test]
    public function a_host_the_server_itself_allows_is_allowed_and_the_step_says_who_said_so(): void
    {
        config(['odoo.allowed_hosts' => ['your-company.odoo.example']]);
        $second = $this->connection(['name' => 'Second', 'base_url' => 'https://second.odoo.example']);
        $this->authoriseHost('second.odoo.example');

        self::assertSame(['state' => OdooSetupGuide::DONE, 'reason' => 'the_server_itself_allows_this_host'], $this->byKey($this->connection())[OdooSetupGuide::HOST_AUTHORIZED]);
        self::assertSame(['state' => OdooSetupGuide::DONE, 'reason' => 'somebody_authorised_this_host_here'], $this->byKey($second)[OdooSetupGuide::HOST_AUTHORIZED]);
    }

    #[Test]
    public function each_step_names_the_route_that_advances_it(): void
    {
        // So a client offers the action instead of guessing it, and named routes rather than URLs so
        // a client cannot drift from what the router serves.
        foreach (OdooSetupGuide::for($this->connection())['steps'] as $step) {
            if ($step['key'] === OdooSetupGuide::SYNCHRONISED) {
                // The one step nobody performs: the scheduler does it. Saying so by having no
                // action is better than naming a route that would not help.
                self::assertNull($step['action']);

                continue;
            }

            self::assertNotNull($step['action'], $step['key']);
            self::assertTrue(
                app('router')->has($step['action']),
                $step['key'].' names a route that does not exist: '.$step['action'],
            );
        }
    }

    #[Test]
    public function the_two_host_questions_are_two_steps(): void
    {
        // P2's security half is that both must say yes. A guide that folded them into one would
        // tell an owner the host was settled when half of it was.
        $connection = $this->connection();

        $this->authoriseHost();
        $steps = $this->byKey($connection);

        self::assertSame(OdooSetupGuide::DONE, $steps[OdooSetupGuide::HOST_AUTHORIZED]['state']);
        self::assertSame(OdooSetupGuide::WAITING, $steps[OdooSetupGuide::HOST_APPROVED]['state']);
        self::assertSame(
            'nobody_has_approved_this_host_for_this_account',
            $steps[OdooSetupGuide::HOST_APPROVED]['reason'],
        );

        $this->approveHost($connection);

        self::assertSame(OdooSetupGuide::DONE, $this->byKey($connection)[OdooSetupGuide::HOST_APPROVED]['state']);
    }

    #[Test]
    public function revoking_the_host_moves_the_guide_backwards(): void
    {
        // The property a stored step could not have. Revoke the host and the account is at step one
        // again, which is the honest reading: nothing it could do afterwards would work.
        $connection = $this->connection();
        $this->authoriseHost();
        $this->approveHost($connection);

        self::assertSame(OdooSetupGuide::CREDENTIAL, OdooSetupGuide::for($connection)['next']);

        OdooAuthorizedHost::query()->delete();

        self::assertSame(OdooSetupGuide::HOST_AUTHORIZED, OdooSetupGuide::for($connection)['next']);
    }

    #[Test]
    public function an_expired_key_is_not_an_installed_one(): void
    {
        $connection = $this->connection([
            'api_key_encrypted' => 'whatever-encrypt-produced',
            'api_key_expires_at' => now()->subDay(),
        ]);

        $this->authoriseHost();
        $this->approveHost($connection);

        $steps = $this->byKey($connection);

        self::assertSame(OdooSetupGuide::WAITING, $steps[OdooSetupGuide::CREDENTIAL]['state']);
        self::assertSame('the_installed_key_has_expired', $steps[OdooSetupGuide::CREDENTIAL]['reason']);
    }

    #[Test]
    public function the_database_name_is_done_either_way_and_says_which(): void
    {
        // Most Odoo installations serve one database and need no header, so demanding a value would
        // send an owner looking for something that does not exist. Done either way, with the reason
        // distinguishing "we have one" from "none is needed".
        $without = $this->connection();

        self::assertSame(
            'this_installation_needs_no_database_name',
            $this->byKey($without)[OdooSetupGuide::DATABASE_NAME]['reason'],
        );

        $with = $this->connection(['name' => 'Second', 'database_name' => 'your-company-db']);

        self::assertSame(
            'a_database_name_is_set',
            $this->byKey($with)[OdooSetupGuide::DATABASE_NAME]['reason'],
        );

        foreach ([$without, $with] as $connection) {
            self::assertSame(OdooSetupGuide::DONE, $this->byKey($connection)[OdooSetupGuide::DATABASE_NAME]['state']);
            self::assertTrue($this->byKey($connection)[OdooSetupGuide::DATABASE_NAME]['state'] === OdooSetupGuide::DONE);
        }
    }

    #[Test]
    public function an_account_on_the_demo_dataset_is_not_activated(): void
    {
        // `provider` and not `is_active`: an account on demo data is configured and reading nothing
        // real, and telling an owner it is active would be the plainest kind of wrong answer.
        $connection = $this->readyForCompanies(['is_active' => true, 'provider' => 'mock']);

        Company::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 1,
            'name' => 'Cedarline Medical Supplies',
            'currency_code' => 'KWD',
            'is_selected' => true,
        ]);

        $steps = $this->byKey($connection);

        self::assertNotSame(OdooSetupGuide::DONE, $steps[OdooSetupGuide::ACTIVATED]['state']);
        self::assertSame(
            'this_account_is_still_reading_the_demo_dataset',
            $steps[OdooSetupGuide::ACTIVATED]['reason'],
        );
    }

    #[Test]
    public function a_fully_set_up_account_reports_complete(): void
    {
        // The end of the sequence, so the guide is not only a list of refusals.
        $connection = $this->readyForCompanies([
            'provider' => 'json2',
            'is_active' => true,
            'health_state' => 'healthy',
            'last_health_check_at' => now(),
        ]);

        Company::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 1,
            'name' => 'Cedarline Medical Supplies',
            'currency_code' => 'KWD',
            'is_selected' => true,
        ]);

        $guide = OdooSetupGuide::for($connection);

        self::assertTrue($guide['complete'], (string) json_encode($guide['steps']));
        self::assertNull($guide['next']);
        self::assertSame($guide['total'], $guide['done']);
    }

    #[Test]
    public function discovered_and_selected_are_two_steps(): void
    {
        // Reading the list and keeping some of it are different acts, and an owner who has read the
        // list and chosen nothing has an account that stores nothing.
        $connection = $this->readyForCompanies();

        Company::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 1,
            'name' => 'Cedarline Medical Supplies',
            'currency_code' => 'KWD',
            'is_selected' => false,
        ]);

        $steps = $this->byKey($connection);

        self::assertSame(OdooSetupGuide::DONE, $steps[OdooSetupGuide::COMPANIES_DISCOVERED]['state']);
        self::assertSame(OdooSetupGuide::WAITING, $steps[OdooSetupGuide::COMPANIES_SELECTED]['state']);
    }

    #[Test]
    public function another_accounts_companies_do_not_count_towards_this_one(): void
    {
        // Strict connection isolation, which P2 must not weaken: the counts are per connection, so
        // one account's discovery cannot complete another's step.
        $mine = $this->readyForCompanies();
        $theirs = $this->connection(['name' => 'Second', 'base_url' => 'https://other.odoo.example']);

        Company::query()->create([
            'odoo_connection_id' => $theirs->id,
            'odoo_id' => 1,
            'name' => 'Somebody else',
            'currency_code' => 'KWD',
            'is_selected' => true,
        ]);

        $steps = $this->byKey($mine);

        self::assertSame(OdooSetupGuide::WAITING, $steps[OdooSetupGuide::COMPANIES_DISCOVERED]['state']);
        self::assertSame(
            'no_company_has_been_read_from_this_account',
            $steps[OdooSetupGuide::COMPANIES_DISCOVERED]['reason'],
        );
    }

    #[Test]
    public function an_account_that_was_never_probed_does_not_queue_thirty_datasets(): void
    {
        /*
         * The owner's second account, as a test. Everything else was in place — the host
         * authorised and approved, a key installed, a live call recorded with the server's version
         * — and no capability had ever been shown. Thirty datasets were queued, each failed
         * seventy-eight times on the same redirect, and the owner was handed two thousand errors
         * that between them said one thing.
         *
         * "Stop repeated automatic retries for unresolved configuration or authentication
         * failures" means this: the retries stop because the cycle never starts.
         */
        $connection = $this->readyForCompanies([
            'provider' => 'json2',
            'is_active' => true,
            'capability_ladder' => null,
            'capabilities_checked_at' => null,
        ]);

        Company::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 1,
            'name' => 'Cedarline Medical Supplies',
            'currency_code' => 'KWD',
            'is_selected' => true,
        ]);

        $blocking = OdooSetupGuide::blockingSynchronisation($connection->fresh() ?? $connection);

        self::assertNotNull($blocking, 'an unprobed account must not be handed thirty datasets');
        self::assertSame(OdooSetupGuide::CAPABILITIES_VERIFIED, $blocking['key']);
        self::assertSame('the_connection_has_not_been_probed', $blocking['reason']);

        // And the action sends them to the one thing that would answer it.
        self::assertSame('api.v1.admin.odoo.test', $blocking['action']);
    }

    #[Test]
    public function an_account_whose_field_discovery_failed_is_blocked_by_name(): void
    {
        // The rung that failed is the reason, so an owner is sent to the step that failed rather
        // than to the end of a list. This is the owner's account exactly: authenticated, and no
        // field map.
        $connection = $this->readyForCompanies([
            'provider' => 'json2',
            'is_active' => true,
            'capability_ladder' => [
                ['capability' => CapabilityLadder::REACHABLE, 'state' => CapabilityLadder::PASSED, 'required' => true],
                ['capability' => CapabilityLadder::AUTHENTICATION, 'state' => CapabilityLadder::PASSED, 'required' => true],
                ['capability' => CapabilityLadder::FIELD_DISCOVERY, 'state' => CapabilityLadder::FAILED, 'required' => true],
                ['capability' => CapabilityLadder::COMPANY_ACCESS, 'state' => CapabilityLadder::NOT_ATTEMPTED, 'required' => true],
                ['capability' => CapabilityLadder::DATA_ACCESS, 'state' => CapabilityLadder::NOT_ATTEMPTED, 'required' => true],
            ],
            'capabilities_checked_at' => now(),
        ]);

        Company::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 1,
            'name' => 'Cedarline Medical Supplies',
            'currency_code' => 'KWD',
            'is_selected' => true,
        ]);

        $blocking = OdooSetupGuide::blockingSynchronisation($connection->fresh() ?? $connection);

        self::assertNotNull($blocking);
        self::assertSame(OdooSetupGuide::CAPABILITIES_VERIFIED, $blocking['key']);
        self::assertSame(CapabilityLadder::FIELD_DISCOVERY, $blocking['reason']);
    }

    #[Test]
    public function a_ladder_missing_a_required_rung_is_not_a_complete_one(): void
    {
        // A ladder carrying only the rungs that passed would otherwise read as a whole one, which
        // is the same shape of mistake as a redirect read as an empty field map.
        $connection = $this->readyForCompanies([
            'provider' => 'json2',
            'is_active' => true,
            'capability_ladder' => [
                ['capability' => CapabilityLadder::REACHABLE, 'state' => CapabilityLadder::PASSED, 'required' => true],
                ['capability' => CapabilityLadder::AUTHENTICATION, 'state' => CapabilityLadder::PASSED, 'required' => true],
            ],
            'capabilities_checked_at' => now(),
        ]);

        self::assertFalse(CapabilityLadder::storedIsVerified($connection->fresh() ?? $connection));
        self::assertSame(
            CapabilityLadder::FIELD_DISCOVERY,
            CapabilityLadder::storedFailedAt($connection->fresh() ?? $connection),
        );
    }

    #[Test]
    public function every_step_and_reason_has_a_sentence_in_both_languages(): void
    {
        // §13's P2 asks for "clear Arabic and English errors and status messages". A step or reason
        // whose sentence is missing reaches the owner as a machine key, which is worse than silence.
        //
        // Read off the class rather than driven through fixtures: every connection starts blocked at
        // the host step, so a fixture-driven version could only ever reach the handful of reasons
        // the early steps produce — it found five of them and would have passed with the other ten
        // unwritten.
        /** @var array<string, mixed> $en */
        $en = require base_path('lang/en/odoo.php');
        /** @var array<string, mixed> $ar */
        $ar = require base_path('lang/ar/odoo.php');

        foreach (OdooSetupGuide::STEPS as $key) {
            self::assertArrayHasKey($key, $en['setup']['step'], 'en step '.$key);
            self::assertArrayHasKey($key, $ar['setup']['step'], 'ar step '.$key);
        }

        self::assertSame(
            OdooSetupGuide::STEPS,
            array_keys($en['setup']['step']),
            'the steps and their English sentences have drifted apart, in content or in order',
        );
        self::assertSame(array_keys($en['setup']['step']), array_keys($ar['setup']['step']));

        $reasons = $this->reasonsTheGuideCanEmit();

        self::assertGreaterThanOrEqual(15, count($reasons), 'the reason extractor stopped matching');

        foreach ($reasons as $reason) {
            self::assertArrayHasKey($reason, $en['setup']['reason'], 'en reason '.$reason);
            self::assertArrayHasKey($reason, $ar['setup']['reason'], 'ar reason '.$reason);
        }

        // And the other direction: a sentence with no reason behind it is a translator's wasted
        // hour, or the leftover of a rename that was never finished.
        $written = array_keys($en['setup']['reason']);
        sort($written);

        self::assertSame($reasons, $written, 'a sentence is written for a reason the guide cannot emit');
        self::assertSame(array_keys($en['setup']['reason']), array_keys($ar['setup']['reason']));
    }

    /**
     * Every reason string the guide can put on a step.
     *
     * Read off the source, as `RuleTraceReasonCoverageTest` reads the evaluator's: the reasons are
     * literals inside one private method, and exposing them as a constant to be checked would widen
     * the class's surface to satisfy a test.
     *
     * @return list<string>
     */
    private function reasonsTheGuideCanEmit(): array
    {
        $source = (string) file_get_contents(
            (string) (new \ReflectionClass(OdooSetupGuide::class))->getFileName()
        );

        // The `facts()` table, plus the one reason `for()` writes when a step is blocked behind
        // another. Both are single-quoted snake_case strings; the step keys are constants, so they
        // cannot be confused with these.
        preg_match_all("/'([a-z][a-z_]{20,})'/", $source, $found);

        /*
         * Minus the step keys themselves. The comment above used to say they could not be
         * confused with a reason because they are constants — true until one of them was long
         * enough to match: `capabilities_verified` is twenty-one characters, and the extractor
         * started demanding a *reason* sentence for a *step*.
         */
        /*
         * Plus the rungs `capabilities_verified` reports as its reason. Those names live on
         * `CapabilityLadder` and are handed straight to the owner as the step's reason, so they
         * need sentences exactly as the guide's own reasons do — and a regex over this one file
         * cannot see them.
         */
        $reasons = array_values(array_diff(
            array_unique([...$found[1], ...CapabilityLadder::REQUIRED]),
            OdooSetupGuide::STEPS,
        ));
        sort($reasons);

        return $reasons;
    }

    #[Test]
    public function there_is_no_stored_step_anywhere(): void
    {
        // §2 forbids a parallel system, and a stored step is the clearest kind: the moment somebody
        // revokes a host or clears a key, it becomes a claim about the past that reads as a claim
        // about the present. Pinned by reflection, because a `setup_step` column with a safe
        // default is exactly the change that would look harmless.
        $columns = Schema::getColumnListing('odoo_connections');

        foreach (['setup_step', 'setup_state', 'wizard_step', 'onboarding_step'] as $forbidden) {
            self::assertNotContains($forbidden, $columns);
        }

        self::assertFalse(Schema::hasTable('odoo_setup_steps'));
    }
}
