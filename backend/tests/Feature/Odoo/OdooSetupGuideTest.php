<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\HostApprovals;
use App\Domain\Odoo\OdooSetupGuide;
use App\Domain\Odoo\Support\AuthorizedHosts;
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
        AuthorizedHosts::forget();
    }

    /**
     * A connection with everything before the companies done, so a test about a later step is
     * about that step.
     *
     * The guide blocks every step behind the first unfinished one, which is the behaviour these
     * tests exist to hold — so asserting a late step's own reason means satisfying the early ones
     * first, rather than reading `a_step_before_this_one_is_not_done` and calling it the answer.
     */
    private function readyForCompanies(array $overrides = []): OdooConnection
    {
        $connection = $this->connection($overrides + [
            'api_key_encrypted' => 'whatever-encrypt-produced',
            'api_key_expires_at' => now()->addMonth(),
            'verified_at' => now(),
            'version_info' => ['server_version' => '19.0'],
            'server_capabilities' => ['read_only_confirmed' => true],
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
        AuthorizedHosts::forget();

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

        $reasons = array_values(array_unique($found[1]));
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
