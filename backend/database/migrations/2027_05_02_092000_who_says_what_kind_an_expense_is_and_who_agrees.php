<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Saying what kind an expense is, and agreeing to it, are two permissions. Nobody is given either:
 * they stay with an owner until an owner gives them.
 *
 * Production migrates and never seeds, so what a release can ask for is named by the release itself.
 */
return new class extends Migration
{
    private const NEW = [Permissions::FINANCE_CLASSIFY_ACCOUNTS, Permissions::FINANCE_APPROVE_CLASSIFICATION];

    public function up(): void
    {
        $sort = (int) DB::table('permissions')->max('sort_order');

        foreach (self::NEW as $key) {
            [$group, $name, $nameAr, $sensitive, $description] = Permissions::catalogue()[$key];

            DB::table('permissions')->insertOrIgnore([
                'key' => $key, 'group' => $group, 'name' => $name, 'name_ar' => $nameAr, 'description' => $description, 'is_sensitive' => $sensitive,
                'sort_order' => $sort += 10, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('key', self::NEW)->delete();
    }
};
