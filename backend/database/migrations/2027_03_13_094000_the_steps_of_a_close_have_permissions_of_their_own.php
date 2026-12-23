<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Preparing a close and reviewing one are two permissions, and approving it was one already.
 *
 * Both were behind the permission that also opens and settles obligations. Whoever held that one is
 * given these two in the same place it stood, so that the people who close the books today go on
 * doing it. Nobody is given the approval: it stays with an owner until an owner gives it.
 *
 * What changed for them is not a permission. Whoever prepared a period no longer reviews or approves
 * that same one, whatever they hold.
 */
return new class extends Migration
{
    private const UNTIL_NOW = 'legal.manage_obligations';

    private const FROM_HERE_ON = [Permissions::LEGAL_PREPARE_CLOSING, Permissions::LEGAL_REVIEW_CLOSING];

    private const FROM_OUTSIDE = ['external_accountant', 'external_lawyer', 'external_auditor', 'external_advisor'];

    public function up(): void
    {
        $this->nameThem();

        $before = DB::table('permissions')->where('key', self::UNTIL_NOW)->value('id');

        // A fresh installation names every permission when it is seeded, and has nobody to carry over.
        if ($before === null) {
            return;
        }

        $outside = DB::table('roles')->whereIn('key', self::FROM_OUTSIDE)->pluck('id');

        foreach (DB::table('permissions')->whereIn('key', self::FROM_HERE_ON)->pluck('id') as $new) {
            DB::table('permission_role')->insertUsing(['role_id', 'permission_id'], DB::table('permission_role as held')
                ->where('held.permission_id', $before)
                ->whereNotIn('held.role_id', $outside)
                ->whereNotExists(static fn ($query) => $query->from('permission_role as has')
                    ->whereColumn('has.role_id', 'held.role_id')->where('has.permission_id', $new))
                ->select('held.role_id')->selectRaw('?::bigint', [$new]));

            // Given to a person, or taken from one, beside what their role says.
            DB::table('permission_user')->insertUsing(['user_id', 'permission_id', 'granted', 'created_at', 'updated_at'], DB::table('permission_user as held')
                ->join('users', 'users.id', '=', 'held.user_id')
                ->where('held.permission_id', $before)
                ->where(static fn ($query) => $query->whereNull('users.role_id')->orWhereNotIn('users.role_id', $outside))
                ->whereNotExists(static fn ($query) => $query->from('permission_user as has')
                    ->whereColumn('has.user_id', 'held.user_id')->where('has.permission_id', $new))
                ->select('held.user_id')->selectRaw('?::bigint, held.granted, now(), now()', [$new]));
        }
    }

    public function down(): void
    {
        // Nothing. A code rollback does not revoke a grant.
    }

    /** Production migrates and never seeds, so what a release can ask for is named by the release itself. */
    private function nameThem(): void
    {
        $sort = (int) DB::table('permissions')->max('sort_order');

        foreach ([...self::FROM_HERE_ON, Permissions::LEGAL_APPROVE_CLOSING] as $key) {
            [$group, $name, $nameAr, $sensitive, $description] = Permissions::catalogue()[$key];
            $said = ['group' => $group, 'name' => $name, 'name_ar' => $nameAr, 'description' => $description, 'is_sensitive' => $sensitive, 'updated_at' => now()];

            // The third says now what it opens beside the approval itself.
            if (DB::table('permissions')->where('key', $key)->update($said) === 0) {
                DB::table('permissions')->insert(['key' => $key, 'sort_order' => $sort += 10, 'created_at' => now()] + $said);
            }
        }
    }
};
