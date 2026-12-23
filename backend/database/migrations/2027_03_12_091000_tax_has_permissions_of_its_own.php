<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ten permissions for tax, and the people who worked on it before there were any.
 *
 * Tax was behind four permissions that also open other things, and `legal.view` alone opened where a
 * company is registered. From here on every tax page, act and file needs one of its own. Whoever
 * could do something with one of the old ones is given the new one that opens exactly that, in the
 * same place it stood: on the role, or on the person where the person differs from the role. Whoever
 * held `legal.view` and nothing that has to do with tax is given nothing.
 *
 * Approving a change to a tax setting is new, so nobody had it and nobody is given it. Until the
 * owner gives it, those changes wait for the owner.
 *
 * An adviser from outside has no line here: what an engagement opens is worked out from the
 * engagement each time.
 */
return new class extends Migration
{
    /** What opened tax until now, and what opens the same from here on. */
    private const BECOMES = [
        'finance.view_tax' => ['tax.view_registrations', 'tax.view_exposure'],
        'legal.view_financial_exposure' => ['tax.view_registrations', 'tax.view_exposure'],
        'legal.manage_obligations' => ['tax.view_registrations', 'tax.prepare_calculations', 'tax.prepare_returns'],
        'legal.approve_actions' => ['tax.view_registrations', 'tax.review_calculations', 'tax.approve_returns'],
        'legal.manage_entities' => ['tax.view_registrations', 'tax.manage_registrations'],
    ];

    /**
     * And what two of them opened together. The tax settings were changed by whoever could open their
     * page and change settings; an amount of tax was taken away by whoever could read it and export.
     */
    private const TOGETHER = [
        ['admin.manage_settings', ['finance.view_tax'], ['tax.manage_settings', 'tax.manage_registrations']],
        ['reports.export', ['finance.view_tax', 'legal.view_financial_exposure'], ['tax.export']],
    ];

    /** Of the old ones, those that open nothing without another. One of these alone was nothing to keep. */
    private const WITHIN = ['finance.view_tax' => 'finance.view', 'legal.view_financial_exposure' => 'legal.view'];

    private const FROM_OUTSIDE = ['external_accountant', 'external_lawyer', 'external_auditor', 'external_advisor'];

    public function up(): void
    {
        $this->nameThem();

        /** @var array<string, int> $ids */
        $ids = DB::table('permissions')->pluck('id', 'key')->map(static fn (mixed $id): int => (int) $id)->all();
        $keys = array_flip($ids);
        $roles = DB::table('roles')->whereNotIn('key', self::FROM_OUTSIDE)->pluck('id')->map(intval(...))->all();
        $ofRole = [];

        foreach (DB::table('permission_role')->whereIn('role_id', $roles)->get(['role_id', 'permission_id']) as $row) {
            $ofRole[(int) $row->role_id][] = $keys[(int) $row->permission_id] ?? '';
        }

        $given = [];

        foreach ($roles as $role) {
            $given[$role] = self::now($ofRole[$role] ?? []);

            foreach ($given[$role] as $key) {
                DB::table('permission_role')->insertOrIgnore(['role_id' => $role, 'permission_id' => $ids[$key]]);
            }
        }

        // Somebody whose account says otherwise than their role is given what they themselves could
        // do, and nothing the role would add to it.
        DB::table('permission_user as o')
            ->join('users as u', 'u.id', '=', 'o.user_id')
            ->where('u.is_owner', false)
            ->where(static fn ($query) => $query->whereNull('u.role_id')->orWhereIn('u.role_id', $roles))
            ->get(['o.user_id', 'o.permission_id', 'o.granted', 'u.role_id'])
            ->groupBy('user_id')
            ->each(function ($overrides, int|string $person) use ($keys, $ids, $ofRole, $given): void {
                $role = (int) ($overrides->first()->role_id ?? 0);
                $held = array_flip($ofRole[$role] ?? []);

                foreach ($overrides as $override) {
                    $key = $keys[(int) $override->permission_id] ?? '';

                    if ($override->granted) {
                        $held[$key] = true;
                    } else {
                        unset($held[$key]);
                    }
                }

                $theirs = self::now(array_keys($held));
                $fromRole = $given[$role] ?? [];
                $this->differently((int) $person, array_diff($theirs, $fromRole), true, $ids);
                $this->differently((int) $person, array_diff($fromRole, $theirs), false, $ids);
            });
    }

    public function down(): void
    {
        // Nothing. A code rollback does not revoke a grant.
    }

    /**
     * The new permissions that open what these opened.
     *
     * @param  list<array-key>  $held
     * @return list<string>
     */
    private static function now(array $held): array
    {
        $open = array_filter($held, static fn (int|string $key): bool => ! isset(self::WITHIN[$key]) || in_array(self::WITHIN[$key], $held, true));
        $new = array_merge(...array_values(array_intersect_key(self::BECOMES, array_flip($open))));

        foreach (self::TOGETHER as [$one, $withAnyOf, $opens]) {
            if (in_array($one, $open, true) && array_intersect($withAnyOf, $open) !== []) {
                $new = [...$new, ...$opens];
            }
        }

        return array_values(array_unique($new));
    }

    /**
     * @param  array<array-key, string>  $permissions
     * @param  array<string, int>  $ids
     */
    private function differently(int $person, array $permissions, bool $granted, array $ids): void
    {
        foreach ($permissions as $key) {
            DB::table('permission_user')->insertOrIgnore([
                'user_id' => $person, 'permission_id' => $ids[$key], 'granted' => $granted,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** Production migrates and never seeds, so what a release can ask for is named by the release itself. */
    private function nameThem(): void
    {
        $known = DB::table('permissions')->pluck('key')->all();
        $sort = (int) DB::table('permissions')->max('sort_order');

        foreach (Permissions::catalogue() as $key => [$group, $name, $nameAr, $sensitive, $description]) {
            if (! in_array($key, $known, true)) {
                DB::table('permissions')->insert([
                    'key' => $key, 'group' => $group, 'name' => $name, 'name_ar' => $nameAr, 'description' => $description,
                    'is_sensitive' => $sensitive, 'sort_order' => $sort += 10, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        // This one opened the whole of it, and says now what else its pages need.
        DB::table('permissions')->where('key', 'finance.view_tax')->update([
            'description' => Permissions::catalogue()['finance.view_tax'][4], 'updated_at' => now(),
        ]);
    }
};
