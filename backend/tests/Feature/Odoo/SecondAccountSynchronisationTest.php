<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Access\Permissions;
use App\Domain\Odoo\Exceptions\OdooTransportException;
use App\Domain\Odoo\HostApprovals;
use App\Domain\Odoo\OdooSetupGuide;
use App\Domain\Odoo\Support\AuthorizedHosts;
use App\Domain\Sync\SyncFailure;
use App\Jobs\RunOdooSyncCycle;
use App\Jobs\SyncOdooStep;
use App\Models\Company;
use App\Models\OdooAuthorizedHost;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncError;
use App\Models\SyncJob;
use App\Models\SyncRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A second Odoo account, added and failing every dataset — what the owner reported, reproduced.
 *
 * The report: an account added successfully, thirty datasets failed, no records imported, and
 * *"no actionable error explanation visible to the owner"*. Every dataset failing at once is not
 * thirty faults. Thirty datasets go through one host, one key, one company scope and one field map,
 * so when all of them fail the cause is one of the things they share — and the platform's answer
 * was to try all thirty anyway and report a count.
 *
 * These tests hold the three things that answers it:
 *
 *  - **The preflight.** A live account that has not been set up queues nothing and says which of
 *    the eleven setup steps is standing in the way, on the scheduled path and on the owner's own
 *    button. One line, not thirty failures.
 *  - **The failure, in words.** Every token the platform records resolves to what happened, whether
 *    it will happen again, and what to do about it, in both languages — so `unsafe_host` reaches
 *    the owner as *the server address is not authorised on this installation* with the screen that
 *    authorises it.
 *  - **Isolation.** A second account that cannot be reached must not touch the first. Every
 *    assertion about the first account here is an assertion that nothing of the second's reached it.
 *
 * Both accounts are synthetic and share company, customer and product identifiers deliberately: a
 * mirror keyed on Odoo's own ids and not on the connection would mix them, and overlapping ids are
 * the only way to see it.
 */
final class SecondAccountSynchronisationTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $first;

    private OdooConnection $second;

    protected function setUp(): void
    {
        parent::setUp();

        [$connection] = $this->seedCompanies();
        $this->first = $this->readyToSynchronise($connection);

        // The second account, as an owner adds it: a name, an address, live provider, switched on
        // — and nothing else done yet. This is the state the report describes.
        $this->second = OdooConnection::query()->create([
            'name' => 'Second account',
            'base_url' => 'https://second-tenant.odoo.example',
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
    }

    // ── The preflight ──────────────────────────────────────────────────────────────────

    /**
     * The scheduled path: nothing is queued, and the run says which step stopped it.
     *
     * `steps_total` is nought rather than thirty, because nothing was attempted. A run that
     * reported thirty total and thirty failed would be describing work that never happened.
     */
    #[Test]
    public function a_cycle_for_an_account_that_is_not_set_up_queues_no_dataset_at_all(): void
    {
        $run = $this->aRunFor($this->second);

        Bus::fake();
        (new RunOdooSyncCycle($this->second->id, null, 'initial', false, false, $run->id))->handle();

        Bus::assertNotDispatched(SyncOdooStep::class);

        $run->refresh();
        self::assertSame('failed', $run->status);
        self::assertSame(0, $run->steps_total);
        self::assertSame('host_authorized', $run->blocked_by_step);
        self::assertSame('the_host_is_not_on_this_installations_list', $run->blocked_reason);
    }

    /** The owner's own button: a refusal naming the step and the screen that advances it. */
    #[Test]
    public function the_run_route_refuses_and_names_the_step_rather_than_queueing_thirty_failures(): void
    {
        Bus::fake();

        $this->actingAs($this->anOwner())
            ->postJson('/api/v1/admin/sync/run', [
                'connection_id' => $this->second->id,
                'mode' => 'initial',
                'confirm' => true,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error', 'setup_incomplete')
            ->assertJsonPath('blocked_by_step', 'host_authorized')
            ->assertJsonPath('action', 'api.v1.admin.odoo.hosts.authorize')
            // The whole guide beside it, so the screen can draw the eleven steps rather than one.
            ->assertJsonPath('setup.next', 'host_authorized')
            ->assertJsonPath('setup.complete', false);

        Bus::assertNothingDispatched();
    }

    /**
     * The step it names moves as the owner does the work, which is what makes it a guide.
     *
     * Authorising the address leaves the account one step further on, not finished — the second
     * yes, for this account in particular, is still missing.
     */
    #[Test]
    public function the_blocking_step_advances_one_at_a_time(): void
    {
        self::assertSame('host_authorized', OdooSetupGuide::blockingSynchronisation($this->second)['key']);

        OdooAuthorizedHost::query()->create(['host' => 'second-tenant.odoo.example', 'authorized_at' => now()]);
        AuthorizedHosts::forget();

        self::assertSame('host_approved', OdooSetupGuide::blockingSynchronisation($this->second->refresh())['key']);

        $this->approveHost($this->second);

        self::assertSame('credential', OdooSetupGuide::blockingSynchronisation($this->second->refresh())['key']);
    }

    /** An account that is set up is not held back by any of this. */
    #[Test]
    public function an_account_that_is_set_up_still_queues_its_datasets(): void
    {
        $run = $this->aRunFor($this->first);

        Bus::fake();
        (new RunOdooSyncCycle($this->first->id, ['partners'], 'incremental', false, false, $run->id))->handle();

        Bus::assertDispatched(SyncOdooStep::class);
        self::assertNull($run->refresh()->blocked_by_step);
    }

    /**
     * The demo dataset has no prerequisites to meet and is not stopped.
     *
     * It reads fixtures shipped with this application: no address is contacted and no key is sent,
     * so every step the guide checks is a question about something that does not happen. Blocking
     * it would break the one configuration meant to work the moment it is installed.
     */
    #[Test]
    public function the_demo_dataset_is_not_held_back_by_a_check_about_reaching_a_server(): void
    {
        $demo = OdooConnection::query()->create([
            'name' => 'Demo', 'base_url' => 'https://demo.odoo.example', 'provider' => 'mock',
            'is_active' => true, 'timeout_seconds' => 30, 'max_concurrency' => 1, 'max_retries' => 1,
            'page_size' => 100, 'circuit_state' => 'closed', 'consecutive_failures' => 0,
            'health_state' => 'unknown',
        ]);

        self::assertNull(OdooSetupGuide::blockingSynchronisation($demo));
    }

    // ── One account's trouble is not another's ─────────────────────────────────────────

    /**
     * The first account keeps synchronising while the second cannot be set up.
     *
     * This is V3 §9's rule — disabling or breaking one connection must not interrupt another — and
     * the preflight is the place it could most easily have been broken: a check written against
     * "the connection" rather than against one would have stopped both.
     */
    #[Test]
    public function the_working_account_is_untouched_by_the_broken_one(): void
    {
        $blocked = $this->aRunFor($this->second);
        $working = $this->aRunFor($this->first);

        Bus::fake();

        (new RunOdooSyncCycle($this->second->id, null, 'initial', false, false, $blocked->id))->handle();
        (new RunOdooSyncCycle($this->first->id, ['partners'], 'incremental', false, false, $working->id))->handle();

        self::assertSame('failed', $blocked->refresh()->status);
        self::assertNotNull($blocked->blocked_by_step);

        self::assertNull($working->refresh()->blocked_by_step);
        Bus::assertDispatched(
            SyncOdooStep::class,
            fn (SyncOdooStep $job): bool => $job->connectionId === $this->first->id,
        );
        Bus::assertNotDispatched(
            SyncOdooStep::class,
            fn (SyncOdooStep $job): bool => $job->connectionId === $this->second->id,
        );
    }

    /**
     * Neither account's host approval is the other's.
     *
     * One deployment-wide allowlist says an address may be reached at all; an approval per account
     * says this account may reach it. Without the second, an address added for one account would be
     * reachable by every account on the installation — which is the hole the per-account approval
     * was written to close, and is worth asserting from the other direction too.
     */
    #[Test]
    public function approving_a_host_for_one_account_approves_it_for_that_account_only(): void
    {
        OdooAuthorizedHost::query()->create(['host' => 'second-tenant.odoo.example', 'authorized_at' => now()]);
        AuthorizedHosts::forget();

        $this->approveHost($this->second);

        self::assertTrue(HostApprovals::isApproved(
            $this->second,
            'https://second-tenant.odoo.example',
        ));
        self::assertFalse(HostApprovals::isApproved(
            $this->first,
            'https://second-tenant.odoo.example',
        ));
    }

    /** Two accounts holding the same Odoo ids keep separate rows, not one shared one. */
    #[Test]
    public function the_same_odoo_company_id_on_two_accounts_is_two_companies(): void
    {
        $mine = Company::query()->where('odoo_connection_id', $this->first->id)->where('odoo_id', 1)->firstOrFail();

        $theirs = Company::query()->create([
            'odoo_connection_id' => $this->second->id,
            'odoo_id' => 1,
            'name' => 'A company of the second account',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 1,
        ]);

        self::assertNotSame($mine->id, $theirs->id);
        self::assertSame(1, (int) $mine->odoo_id);
        self::assertSame(1, (int) $theirs->odoo_id);
        self::assertSame('First Company', $mine->refresh()->name, 'the first account\'s row is unchanged');
    }

    // ── Diagnostics ───────────────────────────────────────────────────────────────────

    /**
     * One call answers "what is wrong with this account", and contacts nothing to do it.
     *
     * The thing an account in this state cannot do is answer a request, so a diagnosis that made a
     * live call would fail for the reasons it exists to report. `Http::preventStrayRequests()` is
     * the assertion, not a precaution: it fails the test if anything reaches outward.
     */
    #[Test]
    public function the_diagnostics_answer_what_is_wrong_without_contacting_anything(): void
    {
        Http::preventStrayRequests();

        $response = $this->actingAs($this->anOwner())
            ->getJson('/api/v1/admin/odoo/'.$this->second->id.'/diagnostics');

        $response->assertOk()
            ->assertJsonPath('data.can_synchronise', false)
            ->assertJsonPath('data.blocking.step', 'host_authorized')
            ->assertJsonPath('data.blocking.action', 'api.v1.admin.odoo.hosts.authorize')
            ->assertJsonPath('meta.has_ever_connected', false)
            ->assertJsonPath('meta.has_ever_synchronised', false)
            ->assertJsonPath('data.last_attempt', null);

        // The step and the reason in words, not only as keys.
        self::assertNotSame('', trim((string) $response->json('data.blocking.step_title')));
        self::assertNotSame('', trim((string) $response->json('data.blocking.reason_text')));
    }

    /** The failures its datasets are sitting on, grouped: thirty on one cause is one line. */
    #[Test]
    public function the_diagnostics_group_the_datasets_by_what_they_are_failing_on(): void
    {
        foreach (['partners', 'currencies', 'accounts'] as $step) {
            SyncCheckpoint::query()->create([
                'odoo_connection_id' => $this->second->id,
                'model' => 'res.'.$step,
                'step_key' => $step,
                'company_id' => null,
                'consecutive_failures' => 3,
                'last_failure_kind' => 'deterministic',
                'last_error_code' => 'unsafe_host',
                'last_attempt_at' => now(),
                'backfill_complete' => false,
            ]);
        }

        $response = $this->actingAs($this->anOwner())
            ->getJson('/api/v1/admin/odoo/'.$this->second->id.'/diagnostics')
            ->assertOk();

        $failures = $response->json('data.failures');

        self::assertCount(1, $failures, 'one cause, however many datasets are on it');
        self::assertSame('unsafe_host', $failures[0]['category']);
        self::assertSame(3, $failures[0]['datasets']);
        self::assertTrue($failures[0]['permanent'], 'nobody approving a host does not improve with time');
        self::assertSame('host_authorized', $failures[0]['setup_step']);
        self::assertNotSame('', trim($failures[0]['fix']['ar']));
    }

    /**
     * An unclassified failure carries the three facts its own advice points at.
     *
     * The owner photographed exactly this state: thirty-three data sets, seventy-eight consecutive
     * failures each, and a card reading *the cause of this failure has not been classified — look
     * at the sanitised message and the stage beside this*. Neither was on the screen. A true
     * sentence that cannot be acted on is the defect this whole module was opened for, in miniature
     * and written by me.
     */
    #[Test]
    public function the_diagnostics_carry_the_evidence_the_advice_points_at(): void
    {
        $job = SyncJob::query()->create([
            'odoo_connection_id' => $this->second->id,
            'model' => 'res.partner',
            'step_key' => 'partners',
            'mode' => 'discovery',
            'status' => 'failed',
            'started_at' => now(),
        ]);

        SyncError::query()->create([
            'sync_job_id' => $job->id,
            'odoo_connection_id' => $this->second->id,
            'model' => 'res.partner',
            'severity' => 'error',
            'error_code' => 'internal_error',
            'message' => 'Call to a member function name() on null',
            'context' => ['exception' => 'TypeError', 'stage' => 'discovery', 'retry' => 'deterministic'],
            'occurred_at' => now(),
        ]);

        $this->actingAs($this->anOwner())
            ->getJson('/api/v1/admin/odoo/'.$this->second->id.'/diagnostics')
            ->assertOk()
            ->assertJsonPath('data.last_error.exception', 'TypeError')
            ->assertJsonPath('data.last_error.stage', 'discovery')
            ->assertJsonPath('data.last_error.error_code', 'internal_error')
            ->assertJsonPath('data.last_error.message', 'Call to a member function name() on null');
    }

    /**
     * A fault in this platform is not weather, and the scheduler should stop asking.
     *
     * `unknown` was transient, so a step failing on this platform's own bug was retried every
     * interval for ever — which is how one account reached seventy-eight consecutive failures per
     * data set with nothing learned between them.
     */
    #[Test]
    public function this_platforms_own_fault_is_permanent_and_a_failed_mirror_write_is_not(): void
    {
        self::assertTrue(SyncFailure::isPermanent('internal_error'));
        self::assertFalse(SyncFailure::isPermanent('mirror_write_failed'));

        foreach (['internal_error', 'mirror_write_failed'] as $category) {
            $described = SyncFailure::describe($category);
            self::assertNotSame('', trim($described['title']['ar']));
            self::assertNotSame($described['title']['en'], $described['title']['ar']);
        }
    }

    /** It says nothing a key, a header or a response body could hide in. */
    #[Test]
    public function the_diagnostics_carry_no_credential_and_no_response_body(): void
    {
        $this->second->setApiKey('a-secret-key-value');
        $this->second->save();

        $body = $this->actingAs($this->anOwner())
            ->getJson('/api/v1/admin/odoo/'.$this->second->id.'/diagnostics')
            ->assertOk()
            ->getContent();

        self::assertIsString($body);
        self::assertStringNotContainsString('a-secret-key-value', $body);
        self::assertStringNotContainsString('Bearer', $body);
        self::assertStringNotContainsString('api_key_encrypted', $body);
        self::assertStringNotContainsString('Authorization', $body);
    }

    // ── The failure, in words ─────────────────────────────────────────────────────────

    #[Test]
    public function every_failure_the_platform_records_says_what_it_is_and_what_to_do(): void
    {
        foreach (array_keys(SyncFailure::CATEGORIES) as $category) {
            $described = SyncFailure::describe($category);

            self::assertSame($category, $described['category']);
            self::assertNotSame('', trim($described['title']['en']), $category.' has no English title');
            self::assertNotSame('', trim($described['title']['ar']), $category.' has no Arabic title');
            self::assertGreaterThan(30, mb_strlen($described['fix']['en']), $category.'\'s advice is too short to act on');
            self::assertGreaterThan(30, mb_strlen($described['fix']['ar']), $category.'\'s Arabic advice is too short to act on');
            self::assertNotSame(
                $described['title']['en'],
                $described['title']['ar'],
                $category.' says the same thing in both languages, so one of them is not translated',
            );
        }
    }

    /** A configuration error is not retried as though it were weather. */
    #[Test]
    public function the_errors_that_need_a_person_are_the_ones_marked_permanent(): void
    {
        foreach (['unsafe_host', 'host_not_approved', 'auth', 'database_unknown', 'permission',
            'dns_failure', 'tls_failure', 'not_configured'] as $permanent) {
            self::assertTrue(SyncFailure::isPermanent($permanent), $permanent.' will not fix itself');
        }

        foreach (['timeout', 'rate_limit', 'server_busy', 'server_unavailable', 'circuit_open',
            'connection_refused', 'network_failure'] as $transient) {
            self::assertFalse(SyncFailure::isPermanent($transient), $transient.' may well work next time');
        }

        // A token nobody has classified is retried, which is the safe direction: stopping a
        // schedule for an unwritten reason is worse than spending one request to learn again.
        self::assertFalse(SyncFailure::isPermanent('something_nobody_has_named'));
    }

    /**
     * The four transport failures that arrived as one, told apart.
     *
     * Guzzle raises a single exception for everything below the HTTP conversation, and this
     * platform reported all of it as a timeout: an address that does not resolve, a connection
     * refused, a certificate that does not verify and a request that genuinely ran out of time.
     * A new account on a new address is exactly where the first of those happens, and "the server
     * did not answer in time" sends its owner to wait for a server that was never contacted.
     */
    #[Test]
    public function a_name_that_does_not_resolve_is_not_reported_as_a_slow_server(): void
    {
        self::assertSame('dns_failure', OdooTransportException::classify(
            'cURL error 6: Could not resolve host: tenant.odoo.example',
        ));
        self::assertSame('connection_refused', OdooTransportException::classify('cURL error 7: Failed to connect'));
        self::assertSame('timeout', OdooTransportException::classify('cURL error 28: Operation timed out after 30001 ms'));
        self::assertSame('tls_failure', OdooTransportException::classify('cURL error 60: SSL certificate problem'));
        self::assertSame('tls_failure', OdooTransportException::classify('cURL error 51: certificate verification failed'));

        // No cURL, so the words answer instead — a handler that is not cURL phrases the same four.
        self::assertSame('dns_failure', OdooTransportException::classify('php_network_getaddresses: Name or service not known'));
        self::assertSame('connection_refused', OdooTransportException::classify('Connection refused'));

        // And what it cannot place is weather, not a setting: retried rather than given up on.
        self::assertSame('network_failure', OdooTransportException::classify('something nobody has seen'));
    }

    #[Test]
    public function a_permanent_transport_failure_is_not_retried_and_a_transient_one_is(): void
    {
        self::assertFalse((new OdooTransportException('x', 'dns_failure'))->retryable);
        self::assertFalse((new OdooTransportException('x', 'tls_failure'))->retryable);
        self::assertTrue((new OdooTransportException('x', 'timeout'))->retryable);
        self::assertTrue((new OdooTransportException('x', 'connection_refused'))->retryable);
        self::assertTrue((new OdooTransportException('x', 'network_failure'))->retryable);
    }

    // ── Fixtures ───────────────────────────────────────────────────────────────────────

    private function aRunFor(OdooConnection $connection): SyncRun
    {
        return SyncRun::query()->create([
            'odoo_connection_id' => $connection->id,
            'mode' => 'initial',
            'scope' => 'all',
            'status' => 'queued',
            'provider' => $connection->provider,
            'started_at' => now(),
        ]);
    }

    private function anOwner(): User
    {
        $this->seedPermissions();
        $owner = $this->userWith(
            [Permissions::ADMIN_MANAGE_ODOO, Permissions::ADMIN_RUN_SYNC, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [],
            isOwner: true,
        );
        $owner->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();

        return $owner;
    }
}
