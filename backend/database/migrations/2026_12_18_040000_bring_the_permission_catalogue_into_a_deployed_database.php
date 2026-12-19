<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Insert any permission the code declares and the database has never heard of.
 *
 * A permission is declared in `Permissions::catalogue()` and reaches the `permissions` table only
 * when `RolePermissionSeeder` runs. The production entrypoint runs `php artisan migrate --force` and
 * no seeder, so on a database that is already live a permission added in code arrives nowhere: an
 * owner can still use it, because `User::hasPermission()` short-circuits for an owner, but nobody
 * can be *granted* it, and the administration screen that lists permissions cannot offer it. That is
 * a silent half-deployment, and it has already happened once — `inventory.decide_reorder` shipped
 * with §34 the same way.
 *
 * So the gap is closed here rather than in a release note. A migration is the one thing that does
 * run on every deployment, and this one brings the table up to the catalogue.
 *
 * ## It only inserts
 *
 * No update, no delete, and nothing touched in `permission_role`. Re-describing a permission and
 * re-syncing the system roles are the seeder's job, and doing either here could revoke an authority
 * somebody is relying on at the moment of a deployment — the worst possible moment. A row that
 * exists is left exactly as it is, which also makes this safe to run again.
 *
 * `sort_order` continues from the highest already in the table rather than restarting, so an
 * existing screen's ordering does not move and the new rows land at the end of it.
 *
 * ## Down does nothing
 *
 * Deliberately. Deleting a permission row cascades to `permission_role` and would revoke grants an
 * administrator had given, which a rollback of a *code* release has no business doing. An unused
 * permission row is inert; a revoked grant is somebody locked out.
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
        // Nothing. See the note above: revoking grants is not what a code rollback is for.
    }
};
