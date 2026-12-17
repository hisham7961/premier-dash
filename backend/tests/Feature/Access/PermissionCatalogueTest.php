<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A permission declared in code has to reach a database that is already live.
 *
 * `Permissions::catalogue()` is the single declaration, and `RolePermissionSeeder` mirrors it. But
 * the production entrypoint runs migrations and no seeder, so until
 * `2026_12_18_040000_bring_the_permission_catalogue_into_a_deployed_database` there was no path at
 * all from a new constant to a deployed `permissions` table: the owner could use the permission,
 * because `hasPermission()` short-circuits for an owner, and nobody could be granted it.
 *
 * These tests run against migrations alone — no seeder is called — which is exactly the state a
 * deployment is in.
 */
final class PermissionCatalogueTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function every_declared_permission_exists_in_a_migrated_database(): void
    {
        $inTheDatabase = DB::table('permissions')->pluck('key')->all();

        foreach (array_keys(Permissions::catalogue()) as $key) {
            self::assertContains(
                $key,
                $inTheDatabase,
                "`{$key}` is declared in code and is in no deployed database: nobody can be granted it",
            );
        }
    }

    #[Test]
    public function the_table_holds_no_permission_the_code_has_stopped_declaring(): void
    {
        // The other direction, which nothing fixes automatically: a key removed from the catalogue
        // leaves its row and its grants behind, and a grant to a permission no middleware names is
        // a grant that silently does nothing. Removing one is a deliberate act with a migration of
        // its own, and this test is where the need for that migration shows up.
        self::assertSame(
            [],
            array_values(array_diff(
                DB::table('permissions')->pluck('key')->all(),
                array_keys(Permissions::catalogue()),
            )),
        );
    }

    #[Test]
    public function the_sync_does_not_overwrite_what_is_already_there(): void
    {
        // An administrator's database is mid-deployment when this runs. Re-describing a permission
        // is the seeder's job; doing it here could revoke an authority at the worst moment, so the
        // migration inserts and never updates. Proved by changing a row and running it again.
        DB::table('permissions')
            ->where('key', Permissions::FINANCE_PLAN_CASH)
            ->update(['name' => 'Renamed by an administrator']);

        $this->runMigration();

        self::assertSame(
            'Renamed by an administrator',
            DB::table('permissions')->where('key', Permissions::FINANCE_PLAN_CASH)->value('name'),
        );

        self::assertSame(
            1,
            DB::table('permissions')->where('key', Permissions::FINANCE_PLAN_CASH)->count(),
            'running it again must not insert a second row',
        );
    }

    private function runMigration(): void
    {
        $migration = require database_path(
            'migrations/2026_12_18_040000_bring_the_permission_catalogue_into_a_deployed_database.php',
        );

        $migration->up();
    }
}
