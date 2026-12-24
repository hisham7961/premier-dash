<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Put the permissions over sensitive journals on a database that is already running.
 *
 * A live installation migrates and never seeds, so a key added to the catalogue exists there only
 * once a migration inserts it. They are attached to no role, here or in the seeder: an owner holds
 * them, and everybody else once somebody gives them to a person or for a company.
 *
 * Rolling back removes nothing, because deleting a permission would revoke grants people were given.
 */
return new class extends Migration
{
    public function up(): void
    {
        $known = DB::table('permissions')->pluck('key')->all();
        $sort = (int) DB::table('permissions')->max('sort_order');
        $rows = [];

        foreach (array_intersect_key(Permissions::catalogue(), array_flip(Permissions::overJournals())) as $key => [$group, $name, $nameAr, $sensitive, $description]) {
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
        // Nothing, for the reason above.
    }
};
