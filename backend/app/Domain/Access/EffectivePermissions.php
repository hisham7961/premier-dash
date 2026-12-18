<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\Company;
use App\Models\Permission;
use App\Models\User;

/**
 * What one person may actually do — V3 §28.
 *
 * §28 asks an administrator to "preview effective permissions" and to "identify conflicting or
 * inherited grants", and then says why in a sentence worth keeping in view: *"Test effective
 * permission behavior rather than only testing stored role values."* A screen that lists the
 * role's permissions is not that. The role is one of three inputs, and reading it alone is how
 * an administrator comes to believe someone cannot see the margin when they can.
 *
 * So each permission is reported with its provenance rather than as a tick:
 *
 *  - `from_role`  — the role grants it.
 *  - `override`   — `granted`, `revoked`, or absent. A per-user decision about this one key.
 *  - `effective`  — what the application will actually answer, which is the override where
 *                   there is one and the role otherwise.
 *  - `conflict`   — the override and the role disagree. Not an error: a revoke only exists to
 *                   disagree with the role. It is marked because an administrator looking at
 *                   "View profit: off" needs to know whether that is the role or a decision
 *                   somebody made about this person, and those are undone differently.
 *
 * The owner is reported as holding everything from their account rather than from a role,
 * because that is what `is_owner` means everywhere else in the codebase.
 *
 * Nothing here decides anything. `User::permissionKeys()` is the authority, and this reads the
 * same three inputs to explain its answer; a divergence between the two would be a bug in this
 * class, which is why `EffectivePermissionTest` checks every key against `hasPermission()`.
 */
final class EffectivePermissions
{
    public const FROM_OWNER = 'owner';

    public const FROM_ROLE = 'role';

    public const FROM_OVERRIDE = 'override';

    public const FROM_NOWHERE = 'none';

    /**
     * Every permission in the catalogue, with where this person's answer comes from.
     *
     * @return list<array<string, mixed>>
     */
    public static function for(User $user): array
    {
        $catalogue = Permissions::catalogue();

        $fromRole = $user->role === null
            ? []
            : array_flip($user->role->permissions()->pluck('key')->all());

        $overrides = [];

        foreach ($user->permissionOverrides as $permission) {
            $overrides[$permission->key] = (bool) $permission->pivot->granted;
        }

        $rows = [];

        foreach ($catalogue as $key => [$group, $label, $labelAr, $sensitive, $description, $descriptionAr]) {
            $role = isset($fromRole[$key]);
            $override = $overrides[$key] ?? null;

            $effective = $user->is_owner || ($override ?? $role);

            $rows[] = [
                'key' => $key,
                'group' => $group,
                'label' => $label,
                'label_ar' => $labelAr,
                'description' => $description,
                'description_ar' => $descriptionAr,
                'sensitive' => $sensitive,
                'from_role' => $role,
                'override' => $override === null ? null : ($override ? 'granted' : 'revoked'),
                'effective' => $effective,
                'source' => match (true) {
                    $user->is_owner => self::FROM_OWNER,
                    $override !== null => self::FROM_OVERRIDE,
                    $role => self::FROM_ROLE,
                    default => self::FROM_NOWHERE,
                },
                // The override says the opposite of the role. The owner is never in conflict
                // with anything: their authority does not come from a role to disagree with.
                'conflict' => ! $user->is_owner && $override !== null && $override !== $role,
            ];
        }

        return $rows;
    }

    /**
     * The same answer, summarised: how many are held, how many of those are sensitive, and how
     * many come from a decision about this person rather than from their role.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int>
     */
    public static function summarise(array $rows): array
    {
        $counts = ['total' => count($rows), 'held' => 0, 'sensitive' => 0, 'overridden' => 0, 'conflicts' => 0];

        foreach ($rows as $row) {
            if ($row['effective']) {
                $counts['held']++;

                if ($row['sensitive']) {
                    $counts['sensitive']++;
                }
            }

            if ($row['override'] !== null) {
                $counts['overridden']++;
            }

            if ($row['conflict']) {
                $counts['conflicts']++;
            }
        }

        return $counts;
    }

    /**
     * Where this person's reach stops, whatever their permissions say.
     *
     * §28 asks the matrix to show the permitted companies and connections beside the
     * permissions, and §4–§8 make that the stronger of the two boundaries: a permission to read
     * receivables reads the receivables of the companies the person holds and of no others. An
     * administrator who sees only the permission list sees half the answer.
     *
     * @return array{companies: list<array<string, mixed>>, connections: list<array<string, mixed>>}
     */
    public static function reach(User $user): array
    {
        // `with('connection')`, not `loadMissing` on the caller's side: this is a fresh query,
        // so the controller eager-loading the relation does nothing for these instances. Without
        // it the grouping below lazy-loads one connection per company, which under the app's
        // strict mode is a 500 — and which no feature test that creates its own companies can
        // catch, because Eloquent exempts a model it created in this process from the check.
        $companies = $user->companies()->with('connection')->orderBy('sequence')->get();

        return [
            'companies' => $companies->map(fn (Company $company): array => [
                'id' => $company->id,
                'name' => $company->displayName(),
                'connection_id' => $company->odoo_connection_id,
            ])->values()->all(),
            // A connection is reached through the companies on it, never granted on its own:
            // that is what keeps one Odoo installation's figures out of another's.
            'connections' => $companies
                ->groupBy('odoo_connection_id')
                ->map(fn ($group, $id): array => [
                    'id' => (int) $id,
                    'name' => $group->first()->connection?->name ?? (string) $id,
                    'companies' => $group->count(),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * The override list as the API takes it, from whatever shape a client sent.
     *
     * The original shape was a plain list of keys, every one a grant — which meant a per-user
     * *revoke* could not be expressed at all, although the pivot has carried `granted` since the
     * first migration and `User::permissionKeys()` has always honoured it. §28 asks for "enable
     * or disable" in three separate clauses; half of that was unreachable.
     *
     * Both shapes are accepted, because the old one is what the existing screen sends:
     *
     *     ['finance.view_profit']                              — grant
     *     [['key' => 'finance.view_profit', 'granted' => false]] — revoke
     *
     * @param  array<int, mixed>  $input
     * @return array<string, bool>  key => granted
     */
    public static function overridesFrom(array $input): array
    {
        $out = [];

        foreach ($input as $entry) {
            if (is_string($entry)) {
                $out[$entry] = true;

                continue;
            }

            if (is_array($entry) && is_string($entry['key'] ?? null)) {
                $out[$entry['key']] = (bool) ($entry['granted'] ?? true);
            }
        }

        return $out;
    }

    /**
     * The keys a change would hand out, which is what an escalation check must look at.
     *
     * A revoke is not an escalation: taking a permission away from somebody needs no authority
     * over that permission, and refusing it would stop an administrator from narrowing access
     * they can already see. Only the grants are returned.
     *
     * @param  array<string, bool>  $overrides
     * @return list<string>
     */
    public static function granted(array $overrides): array
    {
        return array_keys(array_filter($overrides));
    }

    /**
     * Write a user's overrides, replacing whatever was there.
     *
     * @param  array<string, bool>  $overrides
     */
    public static function write(User $user, array $overrides): void
    {
        $ids = Permission::query()
            ->whereIn('key', array_keys($overrides))
            ->pluck('id', 'key');

        $sync = [];

        foreach ($overrides as $key => $granted) {
            if (isset($ids[$key])) {
                $sync[$ids[$key]] = ['granted' => $granted];
            }
        }

        $user->permissionOverrides()->sync($sync);
    }
}
