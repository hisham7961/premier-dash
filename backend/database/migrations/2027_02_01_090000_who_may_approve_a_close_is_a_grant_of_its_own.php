<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Put the closing-approval permission on a database that is already running.
 *
 * A live installation migrates and never seeds, so a key added to the catalogue exists there only
 * after a migration inserts it. The owner would see nothing wrong, since the owner is asked for no
 * permission, and would find no box to tick for anybody else.
 *
 * It inserts what is missing and touches nothing that is there. The key is attached to no role, here
 * or in the seeder: until the owner grants it to a person, nobody else can approve a close.
 *
 * Rolling back removes nothing, because deleting a permission would revoke grants people were given.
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
        // Nothing, for the reason above.
    }
};
