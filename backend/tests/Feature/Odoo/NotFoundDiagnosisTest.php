<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\CapabilityDiscovery;
use App\Domain\Odoo\CircuitBreaker;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\Exceptions\OdooRequestException;
use App\Domain\Odoo\Exceptions\OdooUnavailableException;
use App\Domain\Odoo\OdooClient;
use App\Domain\Odoo\Providers\Json2OdooProvider;
use App\Domain\Odoo\Support\HostGuard;
use App\Jobs\RunOdooSyncCycle;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\SyncJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a 404 from Odoo is actually about.
 *
 * `OdooClient` read the status and nothing else: every 404 became `category: not_found`, and
 * `CapabilityDiscovery::discover()` stores that as "this model is not installed on the Odoo
 * database". So a connection misconfigured by one character — a mistyped base URL, a proxy with
 * no route, a rejected `X-Odoo-Database` header, all of which answer 404 with an HTML error
 * page — was presented to the owner as an Odoo with no accounting, no stock, no sales and no
 * subscriptions.
 *
 * `SubscriptionSource::assess()` then maps `! available` to ABSENT, whose own docblock defines
 * that as "the probe ran and this database has none of them. Not an error" — reporting a
 * question that was never asked as a definite answer, which that docblock calls the one
 * genuinely dishonest thing it could do.
 *
 * Odoo's JSON-2 dispatcher serialises its exceptions into the body. That is what tells the
 * three cases apart, and it is read here.
 */
final class NotFoundDiagnosisTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-key-not-real-0000000000000000abcd';

    private OdooConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->connection] = $this->seedCompanies();

        config(['odoo.allowed_hosts' => ['odoo.example.test'], 'odoo.resolve_dns' => false]);

        $this->connection->forceFill(['base_url' => 'https://odoo.example.test', 'provider' => 'json2']);
        $this->connection->setApiKey(self::KEY);
        $this->connection->save();
        $this->approveHost($this->connection);
    }

    private function client(): OdooClient
    {
        return new OdooClient(
            app(HttpFactory::class),
            $this->connection->fresh(),
            new CircuitBreaker(app('cache')->store(), 'not-found-test'),
            HostGuard::fromConfig(),
        );
    }

    #[Test]
    public function an_html_404_is_an_endpoint_problem_and_not_a_missing_module(): void
    {
        Http::fake(['*' => Http::response('<!DOCTYPE html><html><body><h1>Not Found</h1></body></html>', 404, [
            'Content-Type' => 'text/html',
        ])]);

        try {
            $this->client()->call('account.move', 'fields_get', []);
            self::fail('a 404 should have raised');
        } catch (OdooUnavailableException $e) {
            self::assertSame('endpoint_missing', $e->context['category']);
            self::assertStringContainsString('address configured for this connection', $e->getMessage());
            self::assertStringNotContainsString('not be installed', $e->getMessage());
        }
    }

    #[Test]
    public function an_html_404_leaves_no_capability_row_saying_the_model_is_absent(): void
    {
        Http::fake(['*' => Http::response('<html><body>404</body></html>', 404, ['Content-Type' => 'text/html'])]);

        $provider = new Json2OdooProvider($this->client(), $this->connection->fresh());

        try {
            (new CapabilityDiscovery($provider, $this->connection->fresh()))->discover('account.move');
            self::fail('discovery should not have concluded anything from an endpoint 404');
        } catch (OdooUnavailableException) {
            // The point: nothing is stored, so the next pass asks again.
        }

        self::assertSame(
            0,
            OdooCapability::query()
                ->where('odoo_connection_id', $this->connection->id)
                ->where('model', 'account.move')
                ->where('available', false)
                ->count(),
            'a proxy 404 was recorded as "this model is not installed"',
        );
    }

    #[Test]
    public function a_serialised_dispatcher_404_still_reads_as_a_model_that_is_not_installed(): void
    {
        // The case the original behaviour was written for, which the fix must keep: Odoo's own
        // dispatcher, in its own words, has no route for the model.
        Http::fake(['*' => Http::response([
            'name' => 'werkzeug.exceptions.NotFound',
            'message' => 'Not Found',
            'arguments' => [],
            'context' => [],
        ], 404)]);

        try {
            $this->client()->call('sale.subscription', 'fields_get', []);
            self::fail('a 404 should have raised');
        } catch (OdooPermissionException $e) {
            self::assertSame('not_found', $e->context['category']);
        }

        $provider = new Json2OdooProvider($this->client(), $this->connection->fresh());
        $capability = (new CapabilityDiscovery($provider, $this->connection->fresh()))->discover('sale.subscription');

        self::assertFalse($capability->available);
    }

    #[Test]
    public function a_missing_record_404_does_not_disable_the_whole_model(): void
    {
        // MissingError is about a row, not about the model. Storing it as "not installed"
        // would turn one deleted record into a feature the owner is told does not exist.
        Http::fake(['*' => Http::response([
            'name' => 'odoo.exceptions.MissingError',
            'message' => 'Record does not exist or has been deleted.',
            'arguments' => [],
            'context' => [],
        ], 404)]);

        try {
            $this->client()->call('account.move', 'read', ['ids' => [999999], 'fields' => ['name']]);
            self::fail('a 404 should have raised');
        } catch (OdooRequestException $e) {
            self::assertSame('record_missing', $e->errorCode);
            self::assertNotSame('not_found', $e->context['category']);
        }
    }

    #[Test]
    public function a_retry_of_failed_steps_can_reach_a_step_that_reported_skipped(): void
    {
        // The gap the finding names: a capability stored as unavailable produces step status
        // `skipped`, which `failedSteps()` did not recognise. So after an HTML-404 cycle the
        // owner's "retry failed" found nothing to retry and the run closed `succeeded` — the
        // only way back from a one-character misconfiguration being a full re-import.
        SyncJob::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'model' => 'account.move',
            'step_key' => 'invoices',
            'mode' => 'incremental',
            'status' => 'skipped',
            'provider' => 'json2',
            'batch_id' => (string) Str::uuid(),
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
            'error_summary' => 'Model account.move is not installed on this Odoo database.',
        ]);

        self::assertSame(
            ['invoices'],
            RunOdooSyncCycle::failedSteps($this->connection->fresh(), ['companies', 'invoices']),
        );
    }
}
