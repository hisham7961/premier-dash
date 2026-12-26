<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Domain\Platform\Upgrade\WorkSetAside;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Put the permissions of the workforce center on a database that is already running.
 *
 * A live installation migrates and never seeds, so a key added to the catalogue exists there only
 * once a migration inserts it. The keys are attached to no role, here or in the seeder: until the
 * owner grants them to a person, nobody else opens the center.
 *
 * Rolling back is the last step of leaving the center, whose tables are gone by then. What is left of it in the tables of
 * the release before goes with it: that release would show it by its bare name, and it saves nobody who holds a
 * permission it does not know.
 */
return new class extends Migration
{
    public function up(): void
    {
        $known = DB::table('permissions')->pluck('key')->all();
        $sort = (int) DB::table('permissions')->max('sort_order');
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
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if ($rows !== []) {
            DB::table('permissions')->insert($rows);
        }
    }

    public function down(): void
    {
        WorkSetAside::letGo();
    }
};
