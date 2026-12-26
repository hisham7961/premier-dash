<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\Support\KnocksOnDoors;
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
    use KnocksOnDoors;
    use RefreshDatabase;

    /** Where permissions are listed, described and handed out, and none is asked for. */
    private const LISTS_THEM = ['Permissions.php', 'Roles.php', 'Engagement.php'];

    /**
     * The one nothing asks for, and why.
     *
     * @var array<string, string>
     */
    private const OPENS_NOTHING = [
        Permissions::NOTIFICATIONS_MANAGE_RULES => 'Everybody decides on their own alerts and nobody on those of somebody else, so there is nothing for it to open.',
    ];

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

    /**
     * V3 §28: *"Provide understandable permission descriptions."* On a screen whose default
     * language is Arabic, a description written only in English is not one — and the permission
     * centre renders exactly what the catalogue holds, so a permission added with the Arabic
     * side left blank would show the reader an English sentence in an Arabic page.
     */
    #[Test]
    public function every_permission_is_declared_in_both_languages(): void
    {
        foreach (Permissions::catalogue() as $key => $entry) {
            self::assertCount(6, $entry, $key.' does not have the six parts a catalogue entry has');

            [$group, $label, $labelAr, $sensitive, $description, $descriptionAr] = $entry;

            self::assertNotSame('', trim($group), $key.' has no group');
            self::assertNotSame('', trim($label), $key.' has no English label');
            self::assertNotSame('', trim($labelAr), $key.' has no Arabic label');
            self::assertIsBool($sensitive, $key.' does not say whether it is sensitive');
            self::assertNotSame('', trim($description), $key.' has no English description');
            self::assertNotSame('', trim($descriptionAr), $key.' has no Arabic description');

            self::assertMatchesRegularExpression(
                '/\p{Arabic}/u',
                $labelAr,
                $key.'\'s Arabic label is not written in Arabic',
            );
            self::assertMatchesRegularExpression(
                '/\p{Arabic}/u',
                $descriptionAr,
                $key.'\'s Arabic description is not written in Arabic',
            );
        }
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

    /**
     * A permission nothing asks for is a promise: somebody withholds it and believes a thing is closed.
     */
    /**
     * Of a center whose pieces are built one after the other: declared with its ground, and asked for by the piece
     * named. A piece takes out its own. The list is empty when the last one is there.
     */
    private const ITS_PIECE_COMES = [
        Permissions::ENTERPRISE_VIEW => 'base',
        Permissions::ENTERPRISE_VIEW_MARKETING => 'marketing',
        Permissions::ENTERPRISE_VIEW_COMMERCE => 'commerce',
        Permissions::ENTERPRISE_VIEW_CUSTOMERS => 'commerce',
        Permissions::ENTERPRISE_VIEW_TREASURY => 'treasury',
        Permissions::ENTERPRISE_VIEW_BANK_DETAILS => 'treasury',
        Permissions::ENTERPRISE_VIEW_SUPPLY => 'supply',
        Permissions::ENTERPRISE_VIEW_TECHNOLOGY => 'tech',
        Permissions::ENTERPRISE_VIEW_OPERATIONS => 'ops',
        Permissions::ENTERPRISE_VIEW_TRUST => 'trust',
        Permissions::ENTERPRISE_SIMULATE => 'whatif',
        Permissions::ENTERPRISE_CONNECT => 'wire',
        Permissions::ENTERPRISE_ASSIGN_SOURCES => 'wire',
        Permissions::ENTERPRISE_BUILD_CONNECTORS => 'builder',
        Permissions::ENTERPRISE_APPROVE_CONNECTORS => 'builder',
        Permissions::ENTERPRISE_REPROCESS => 'runs',
        Permissions::ENTERPRISE_MATCH => 'links',
        Permissions::ENTERPRISE_RECONCILE => 'ties',
        Permissions::ENTERPRISE_SET_AUTHORITY => 'trust',
        Permissions::ENTERPRISE_IMPROVE => 'assure',
        Permissions::ENTERPRISE_VERIFY_VALUE => 'assure',
        Permissions::ENTERPRISE_PLAN_BUDGETS => 'plan',
        Permissions::ENTERPRISE_KEEP_TERMS => 'terms',
        Permissions::ENTERPRISE_KEEP_PROCEDURES => 'keep',
        Permissions::ENTERPRISE_KEEP_CONTINUITY => 'keep',
        Permissions::ENTERPRISE_ADMINISTER => 'base',
    ];

    #[Test]
    public function every_permission_is_asked_for_by_an_address_or_in_the_code_behind_one(): void
    {
        $asked = [];

        foreach (Route::getRoutes() as $route) {
            $asked = [...$asked, ...array_merge(...self::costsOf($route))];
        }

        $code = '';

        foreach (File::allFiles(app_path()) as $file) {
            $code .= in_array($file->getFilename(), self::LISTS_THEM, true) ? '' : $file->getContents();
        }

        foreach ((new ReflectionClass(Permissions::class))->getConstants() as $name => $key) {
            if (is_string($key) && preg_match('/\bPermissions::'.$name.'\b/', $code) === 1) {
                $asked[] = $key;
            }
        }

        self::assertSame(
            array_keys(self::OPENS_NOTHING),
            array_values(array_diff(array_keys(Permissions::catalogue()), $asked, array_keys(self::ITS_PIECE_COMES))),
            'a permission is declared and opens nothing. Ask for it where it belongs, or take it out of the catalogue',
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
