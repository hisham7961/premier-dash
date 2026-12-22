<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The four roles somebody from outside the business can hold, on a database that is already in use.
 *
 * The seeder writes them from the catalogue on a fresh one. A live one is only ever migrated, so
 * without this nobody could be invited there. Inserted where they are missing and never touched
 * where they are not.
 */
return new class extends Migration
{
    private const ROLES = [
        'external_accountant' => ['External accountant', 'محاسب خارجي', 'An accountant from outside the business.', 60],
        'external_lawyer' => ['External lawyer', 'محامٍ خارجي', 'A lawyer from outside the business.', 61],
        'external_auditor' => ['External auditor', 'مدقق خارجي', 'An auditor from outside the business.', 62],
        'external_advisor' => ['Other outside adviser', 'مستشار خارجي آخر', 'Any other adviser from outside the business.', 63],
    ];

    private const WHAT_THEY_REACH = ' Reaches one legal entity at a time, for as long as an engagement stands, and nothing else.';

    public function up(): void
    {
        $now = now();
        $known = DB::table('roles')->whereIn('key', array_keys(self::ROLES))->pluck('key')->all();
        $view = DB::table('permissions')->where('key', 'legal.view')->value('id');

        foreach (self::ROLES as $key => [$name, $nameAr, $description, $sort]) {
            if (in_array($key, $known, true)) {
                continue;
            }

            $id = DB::table('roles')->insertGetId([
                'key' => $key,
                'name' => $name,
                'name_ar' => $nameAr,
                'description' => $description.self::WHAT_THEY_REACH,
                'is_system' => true,
                'sort_order' => $sort,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($view !== null) {
                DB::table('permission_role')->insert(['role_id' => $id, 'permission_id' => $view]);
            }
        }
    }

    public function down(): void
    {
        // A role somebody holds stays: taking it away would leave an account with none.
        DB::table('roles')
            ->whereIn('key', array_keys(self::ROLES))
            ->whereNotExists(static fn ($held) => $held->from('users')->whereColumn('users.role_id', 'roles.id'))
            ->delete();
    }
};
