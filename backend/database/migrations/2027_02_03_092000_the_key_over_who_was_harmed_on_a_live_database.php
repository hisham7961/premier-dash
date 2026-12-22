<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bring the `permissions` table up to the catalogue again, for the key over adverse event reports.
 *
 * The same insert-only step every release that declares a permission carries. Production migrates
 * and never seeds, so a key added only in code can be used by the owner and granted to nobody.
 *
 * Nothing is updated, removed or attached to a role, and rolling back does nothing: deleting a
 * permission row would revoke whatever an administrator had granted with it.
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
        // Nothing. A code rollback does not revoke a grant.
    }
};
