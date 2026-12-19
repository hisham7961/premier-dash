<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Access\Permissions;
use App\Models\SyncError;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The sync-error list, and the page size it will actually answer with.
 *
 * `min($request->integer('per_page', 50), 200)` bounded only the top. Laravel's own query builder
 * applies a limit only `if ($value >= 0)` (`Illuminate\Database\Query\Builder::limit()`), so a
 * negative page size removed the LIMIT clause and the endpoint returned every unresolved error for
 * the connection in one response — with `meta.per_page: -1` and a `last_page` counted at one row a
 * page. `sync_errors` is cleared only when a connection is deleted (`ConnectionRetention`), so
 * there is no bound on how large "every" becomes.
 *
 * The authorization gate and the per-connection predicate were never in question and are asserted
 * here all the same, because they are what keeps the blast radius to one admin's own account.
 */
final class SyncErrorsEndpointTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seedPermissions();
        $admin = $this->userWith(
            [Permissions::ADMIN_MANAGE_ODOO, Permissions::ADMIN_RUN_SYNC, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [],
            isOwner: true,
        );
        $admin->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();

        return $admin;
    }

    private function seedErrors(int $connectionId, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            SyncError::query()->create([
                'odoo_connection_id' => $connectionId,
                'model' => 'res.partner',
                'severity' => 'error',
                'error_code' => 'mapping',
                'message' => 'row '.$i,
                'occurred_at' => now()->subMinutes($i),
            ]);
        }
    }

    #[Test]
    public function per_page_is_clamped_from_below_as_well_as_above(): void
    {
        [$connection] = $this->seedCompanies();
        $this->seedErrors($connection->id, 120);
        $admin = $this->admin();

        $negative = $this->actingAs($admin)
            ->getJson('/api/v1/admin/sync/errors?connection_id='.$connection->id.'&per_page=-1')
            ->assertOk();

        self::assertLessThanOrEqual(200, count($negative->json('data')),
            'a negative page size removed the LIMIT clause and returned the whole table');
        self::assertLessThan(120, count($negative->json('data')),
            'and 120 rows is the whole of this fixture');
        self::assertGreaterThan(0, $negative->json('meta.per_page'),
            'a page size of -1 is not a page size a client can render');

        // The upper clamp, which always worked, asserted beside it so one test owns the bound.
        $over = $this->actingAs($admin)
            ->getJson('/api/v1/admin/sync/errors?connection_id='.$connection->id.'&per_page=9999')
            ->assertOk();

        self::assertSame(200, $over->json('meta.per_page'));
        self::assertCount(120, $over->json('data'), 'the cap is above this fixture, so all of it comes back');
    }

    #[Test]
    public function the_default_page_size_is_unchanged(): void
    {
        [$connection] = $this->seedCompanies();
        $this->seedErrors($connection->id, 120);
        $admin = $this->admin();

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/admin/sync/errors?connection_id='.$connection->id)
            ->assertOk();

        self::assertSame(50, $response->json('meta.per_page'));
        self::assertCount(50, $response->json('data'));
        self::assertSame(120, $response->json('meta.total'));
    }

    #[Test]
    public function the_list_holds_one_connections_errors_and_needs_the_sync_health_permission(): void
    {
        [$connection] = $this->seedCompanies();
        $this->seedErrors($connection->id, 3);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/sync/errors?connection_id='.$connection->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], []);

        $this->actingAs($reader)
            ->getJson('/api/v1/admin/sync/errors?connection_id='.$connection->id)
            ->assertForbidden();
    }
}
