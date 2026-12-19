<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Sync\MapperRegistry;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The provenance line on the four main screens, over the HTTP path it is actually served on.
 *
 * `KpiService::meta()` builds it from `Freshness::overall($this->connection, …)`, and
 * `$this->connection` is a typed constructor argument of type `OdooConnection`.
 * `OdooConnection::class` is deliberately NOT bound in the container — route-model binding
 * depends on that — so Laravel's reflection resolver builds a FRESH, UNSAVED `OdooConnection`
 * for it. Its `id` is null, `Freshness::forSteps()` filters
 * `where('odoo_connection_id', null)`, no checkpoint row matches, and the state is pinned at
 * `never_synced` on 100% of requests in both clients.
 *
 * Worse than the false banner: the state cannot move, so a mirror thirty days cold with nine
 * consecutive failures produces the identical response to a healthy one. The third case here is
 * what stops the fix being made by weakening `never_synced` instead of giving the service the
 * account it is reporting on.
 *
 * The fix is one contextual binding, in a file this cluster does not own; see the handoff. The
 * better answer — folding `Freshness` over every connection in `CompanyContext` and reporting
 * the oldest — is not the minimal one.
 */
final class DashboardFreshnessTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$this->connection, $this->company] = $this->seedCompanies();
        $this->connection->forceFill(['is_active' => true])->save();

        $this->user = $this->userWithEverything([$this->company->id]);
        $this->actingAs($this->user);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 09:00:00'));
    }

    /** Every registry step checkpointed as having succeeded this many minutes ago. */
    private function checkpointEveryStep(int $minutesAgo, int $consecutiveFailures = 0): void
    {
        foreach (MapperRegistry::steps() as $step) {
            SyncCheckpoint::query()->create([
                'odoo_connection_id' => $this->connection->id,
                'step_key' => $step['key'],
                'model' => $step['model'],
                'company_id' => null,
                'backfill_complete' => true,
                'last_success_at' => CarbonImmutable::now()->subMinutes($minutesAgo),
                'last_attempt_at' => CarbonImmutable::now()->subMinutes($minutesAgo),
                'cursor_write_date' => CarbonImmutable::now()->subMinutes($minutesAgo),
                'consecutive_failures' => $consecutiveFailures,
            ]);
        }
    }

    #[Test]
    public function a_mirror_read_two_minutes_ago_reports_fresh_on_every_main_screen(): void
    {
        $this->checkpointEveryStep(2);

        foreach (['/api/v1/dashboard', '/api/v1/sales', '/api/v1/finance', '/api/v1/inventory'] as $route) {
            $response = $this->getJson($route)->assertOk();

            self::assertSame('fresh', $response->json('data.meta.freshness.state'), $route);
            self::assertNotNull($response->json('data.meta.freshness.data_as_of'), $route);
        }
    }

    #[Test]
    public function a_failing_step_reports_failing_rather_than_never_synced(): void
    {
        $this->checkpointEveryStep(2);

        SyncCheckpoint::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('step_key', 'invoices')
            ->update(['consecutive_failures' => 9, 'last_failure_kind' => 'deterministic']);

        $response = $this->getJson('/api/v1/dashboard')->assertOk();

        self::assertSame('failing', $response->json('data.meta.freshness.state'));
        self::assertContains('invoices', (array) $response->json('data.meta.freshness.failing_models'));
    }

    #[Test]
    public function a_mirror_that_has_genuinely_never_been_read_still_reports_never_synced(): void
    {
        // No checkpoints at all. This is the state the broken binding reported for every
        // request, so without this case the fix could be made by weakening the state away.
        $response = $this->getJson('/api/v1/dashboard')->assertOk();

        self::assertSame('never_synced', $response->json('data.meta.freshness.state'));
        self::assertNull($response->json('data.meta.freshness.data_as_of'));
    }
}
