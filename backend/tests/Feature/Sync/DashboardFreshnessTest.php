<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Access\ScopeSelection;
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
 * How old the figures of the four main pages are, over the HTTP path they are served on.
 *
 * It was once asked of an account made up on the spot, whose id was null, so every answer said "never
 * synchronised" and a mirror thirty days cold looked like a healthy one. Then it was asked of the first
 * account alone, so somebody who looked at a company of the second read "two minutes ago" while that
 * account had stood still for weeks. It is asked of the accounts behind the companies in view, and
 * each of them is named with its own age.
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
    private function checkpointEveryStep(int $minutesAgo, int $consecutiveFailures = 0, ?OdooConnection $account = null): void
    {
        foreach (MapperRegistry::steps() as $step) {
            SyncCheckpoint::query()->create([
                'odoo_connection_id' => ($account ?? $this->connection)->id,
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

    // ── A second account beside the first ───────────────────────────────────────────

    #[Test]
    public function a_page_says_how_old_the_account_behind_the_company_in_view_is(): void
    {
        [$second, $other] = $this->aSecondAccount();
        $this->checkpointEveryStep(2);
        $this->checkpointEveryStep(minutesAgo: 20 * 24 * 60, account: $second);

        foreach (['/api/v1/dashboard', '/api/v1/sales', '/api/v1/finance', '/api/v1/inventory'] as $route) {
            $first = $this->getJson($route.'?companies[]='.$this->company->id)->assertOk()->json('data.meta.freshness');
            self::assertSame(['fresh', [$this->connection->id]], [$first['state'], array_column($first['accounts'], 'id')], $route);

            $late = $this->getJson($route.'?companies[]='.$other->id)->assertOk()->json('data.meta.freshness');
            self::assertSame(['stale', [$second->id]], [$late['state'], array_column($late['accounts'], 'id')], $route);
        }
    }

    /** Together they are as old as the older one, and whose fault it is stands beside it. */
    #[Test]
    public function figures_over_both_accounts_are_as_old_as_the_older_one_and_say_which_that_is(): void
    {
        [$second] = $this->aSecondAccount();
        $this->checkpointEveryStep(2);
        $this->checkpointEveryStep(minutesAgo: 20 * 24 * 60, account: $second);

        $both = $this->getJson('/api/v1/dashboard?companies='.ScopeSelection::ALL)->assertOk()->json('data.meta.freshness');

        self::assertSame('stale', $both['state']);
        self::assertGreaterThanOrEqual(20 * 24 * 60 * 60, $both['age_seconds']);
        self::assertSame(
            [$this->connection->id => 'fresh', $second->id => 'stale'],
            array_column($both['accounts'], 'state', 'id'),
        );
    }

    /** It stands still because somebody wanted it to, and its figures are from the day it stopped. */
    #[Test]
    public function an_account_switched_off_is_not_said_to_fail_and_its_figures_keep_their_age(): void
    {
        [$second, $other] = $this->aSecondAccount();
        $this->checkpointEveryStep(minutesAgo: 20 * 24 * 60, consecutiveFailures: 9, account: $second);
        $second->forceFill(['is_active' => false])->save();

        $said = $this->getJson('/api/v1/dashboard?companies[]='.$other->id)->assertOk()->json('data.meta.freshness');

        self::assertSame(['stale', []], [$said['state'], $said['failing_models']]);
        self::assertFalse($said['accounts'][0]['read']);
        self::assertNotNull($said['data_as_of']);
    }

    /** @return array{OdooConnection, Company} beside the one of this file, with a company the reader sees too */
    private function aSecondAccount(): array
    {
        $account = $this->connection->replicate()->fill(['name' => 'Second account', 'base_url' => 'https://second-account.odoo.example']);
        $account->save();

        $company = $this->company->replicate()->fill(['odoo_connection_id' => $account->id, 'name' => 'Company of the second account']);
        $company->save();
        $this->user->companies()->attach($company->id);
        $this->actingAs($this->user->fresh());

        return [$account, $company];
    }
}
