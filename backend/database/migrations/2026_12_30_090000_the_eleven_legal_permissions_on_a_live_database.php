<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bring the `permissions` table up to the catalogue again, for V4's eleven `legal.*` keys.
 *
 * This is `2026_12_18_040000` run a second time, and the duplication is the point rather than an
 * oversight. That migration reads `Permissions::catalogue()` and inserts whatever the table has
 * never heard of, which covered everything declared up to the day it ran — and a migration runs
 * once. A key added to the catalogue afterwards reaches a live database through no migration at
 * all: the production entrypoint is `php artisan migrate --force` with no seeder, so the row is
 * created only in a fresh test database by `RolePermissionSeeder`, and on the owner's own
 * installation the key exists in code and nowhere else.
 *
 * The symptom is quiet and specific. `User::hasPermission()` short-circuits for an owner, so the
 * owner can open the Legal Center and nothing looks wrong. Nobody else can be *granted* it: the
 * permission centre lists the `permissions` table, and a key with no row is not on the screen to
 * tick. An owner would conclude the feature had not shipped.
 *
 * So every release that adds a permission adds one of these. The body is deliberately identical,
 * and deliberately a copy rather than a shared helper: a migration is a historical record of what
 * was done to a database on a date, and one that calls into code which may change later stops
 * being that.
 *
 * ## It only inserts
 *
 * No update, no delete, nothing touched in `permission_role`. Re-describing a permission and
 * re-syncing the system roles are the seeder's job, and doing either here could revoke an
 * authority somebody is relying on at the moment of a deployment. A row that exists is left
 * exactly as it is, which also makes this safe to run again.
 *
 * None of the eleven is attached to a system role, here or in `Roles::catalogue()`. Each opens
 * something that did not exist before V4, so no role loses anything by not holding one — the
 * contrast is the six §27 keys that were carved out of grants people already held and had to be
 * handed back to the roles that held the parent. The owner holds all eleven through `is_owner`
 * and grants them per person.
 *
 * `sort_order` continues from the highest already in the table, so the new rows land at the end
 * of the existing screen's ordering rather than moving it.
 *
 * ## Down does nothing
 *
 * Deliberately. Deleting a permission row cascades to `permission_role` and would revoke grants
 * an administrator had given, which a rollback of a *code* release has no business doing. An
 * unused permission row is inert; a revoked grant is somebody locked out.
 */
return new class extends Migration
{
    public function up(): void
    {
        $known = DB::table('permissions')->pluck('key')->all();
        $sort = (int) DB::table('permissions')->max('sort_order');
        $now = now();
        $rows = [];

        foreach (Permissions::catalogue() as $key => [$group, $name, $nameAr, $sensitive, $description]) {
            if (in_array($key, $known, true)) {
                continue;
            }

            $rows[] = [
                'key' => $key,
                'group' => $group,
                'name' => $name,
                'name_ar' => $nameAr,
                'description' => $description,
                'is_sensitive' => $sensitive,
                'sort_order' => $sort += 10,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            DB::table('permissions')->insert($rows);
        }
    }

    public function down(): void
    {
        // Nothing. See the note above: a code rollback does not revoke a grant.
    }
};
