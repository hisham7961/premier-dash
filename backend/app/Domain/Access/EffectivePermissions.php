<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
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
 *  - `companies`  — the companies it was given for by name, where it is not held for all of
 *                   them. `effective` stays the answer for every company the person reaches.
 *
 * The owner is reported as holding everything from their account rather than from a role,
 * because that is what `is_owner` means everywhere else in the codebase.
 *
 * Nothing here decides anything. `User::grantedPermissionKeys()` is the authority — the stored
 * grant with every refinement whose parent is absent filtered out — and `effective` is read
 * from it rather than recomputed from the three stored inputs, which is what made the preview
 * disagree with the application. A divergence between the two is a bug in this class, and
 * `EffectivePermissionTest` checks every key against `hasPermission()` with a fixture that
 * actually holds a refinement without its parent; before, it did not build that state, so the
 * loop that was written to catch exactly this ran over rows where it could not fail.
 */
final class EffectivePermissions
{
    public const FROM_OWNER = 'owner';

    public const FROM_ROLE = 'role';

    public const FROM_OVERRIDE = 'override';

    public const FROM_NOWHERE = 'none';

    /** Somebody from outside: only an engagement opens anything, whatever their role or account says. */
    public const FROM_ENGAGEMENT = 'engagement';

    /** Given for named companies and for no others. */
    public const FOR_COMPANIES = 'companies';

    /**
     * Every permission in the catalogue, with where this person's answer comes from.
     *
     * `$reader` is told the names of the companies they hold themselves. Where nobody else is asking, it
     * is the person's own page.
     *
     * @return list<array<string, mixed>>
     */
    public static function for(User $user, ?User $reader = null): array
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

        /*
         * The set every gate reads, which is NOT the set the three inputs add up to.
         *
         * `User::grantedPermissionKeys()` drops a refinement whose parent is not held —
         * `finance.view_tax` without `finance.view`, `sales.view_subscriptions` without
         * `sales.view` — and that filtered set is what `hasPermission()`, every route
         * middleware, every metric and every report definition consult. This class computed
         * `effective` from the stored inputs alone, so for a reader holding a refinement and
         * not its parent the §28 preview showed a tick where the application answers false:
         * an administrator opening the one screen built to answer "can they see the margin?"
         * read yes, the delegation looked done, and it was not. The preview over-reported and
         * never under-reported, so nothing was opened that should have been closed — the harm
         * is a wrong answer on an admin screen, which is the whole purpose of the screen.
         *
         * `from_role` and `override` stay the stored inputs, because those are what an
         * administrator ticks and unticks. `effective` is now what the application will
         * answer, and `inert` says why it differs.
         */
        $granted = array_flip($user->grantedPermissionKeys());
        $outside = $user->isFromOutside();
        $named = $user->companyPermissions();
        $names = $named === [] ? collect() : Company::query()
            ->whereKey(array_values(array_unique(array_merge(...array_values($named)))))
            ->get()->keyBy('id');

        foreach ($catalogue as $key => [$group, $label, $labelAr, $sensitive, $description, $descriptionAr]) {
            $role = isset($fromRole[$key]);
            $override = $overrides[$key] ?? null;

            $stored = $user->is_owner || (! $outside && ($override ?? $role));
            $effective = $user->actsAsOwner() || isset($granted[$key]);

            /*
             * Granted, and doing nothing. A fourth state beside `conflict`, so the screen can
             * say "granted, but needs finance.view" rather than flipping the tick off with no
             * explanation — the administrator's next act is to grant the parent, and a bare
             * `false` does not tell them that.
             */
            $inert = $stored && ! $effective ? Permissions::refines($key) : null;
            $companies = $effective ? [] : ($named[$key] ?? []);
            $shown = CompanyContext::heldBy($reader ?? $user, $companies);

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
                // The key this one refines, when the grant is stored and the parent is not
                // held, so the grant answers false. Null whenever `effective` agrees with the
                // stored inputs, which is every ordinary row.
                'inert' => $inert,
                // What it opens nothing without: one of these has to be held as well. Sent with every
                // row, so that an edit not saved yet can be judged as the application would judge it.
                'refines' => Permissions::parentsOf($key),
                'by_company' => in_array($key, Permissions::givenByCompany(), true),
                'by_an_owner_only' => in_array($key, Permissions::givenByAnOwnerOnly(), true),
                'companies' => array_map(static fn (int $id): array => ['id' => $id, 'name' => $names[$id]?->displayName()], $shown),
                // How many more, which whoever reads this does not hold and is not told the names of.
                'other_companies' => count($companies) - count($shown),
                'source' => match (true) {
                    $user->is_owner => self::FROM_OWNER,
                    $outside => $effective ? self::FROM_ENGAGEMENT : self::FROM_NOWHERE,
                    $companies !== [] => self::FOR_COMPANIES,
                    $override !== null => self::FROM_OVERRIDE,
                    $role => self::FROM_ROLE,
                    default => self::FROM_NOWHERE,
                },
                // The override says the opposite of the role. The owner is never in conflict
                // with anything: their authority does not come from a role to disagree with.
                'conflict' => ! $user->is_owner && ! $outside && $override !== null && $override !== $role,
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
        $counts = ['total' => count($rows), 'held' => 0, 'for_some_companies' => 0, 'sensitive' => 0, 'overridden' => 0, 'conflicts' => 0];

        foreach ($rows as $row) {
            if ($row['effective']) {
                $counts['held']++;

                if ($row['sensitive']) {
                    $counts['sensitive']++;
                }
            }

            if ($row['companies'] !== []) {
                $counts['for_some_companies']++;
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
    public static function reach(User $user, User $reader): array
    {
        // `with('connection')`, not `loadMissing` on the caller's side: this is a fresh query,
        // so the controller eager-loading the relation does nothing for these instances. Without
        // it the grouping below lazy-loads one connection per company, which under the app's
        // strict mode is a 500 — and which no feature test that creates its own companies can
        // catch, because Eloquent exempts a model it created in this process from the check.
        /*
         * The owner's reach is not in the pivot, and asking the pivot reported nothing.
         *
         * Company access for the owner is implied by `is_owner` and computed in
         * `CompanyContext::allowedIdsFor()` — every active, selected company, including ones
         * Odoo turns up tomorrow — so `user_company_access` is legitimately empty for that
         * account. Reading it here meant the one screen built to answer "what can this person
         * reach?" answered "nothing" about the person who can reach everything, which is the
         * empty الشركات column in note ٤'s screenshot, seen from the other side.
         *
         * The same query as `CompanyContext`, deliberately, rather than a second idea of what
         * the owner may see. Writing pivot rows for the owner instead would have put that reach
         * in two places that drift apart at the next sync.
         */
        $companies = $user->is_owner
            ? Company::query()
                ->with('connection')
                ->where('is_active', true)
                ->where('is_selected', true)
                ->orderBy('sequence')
                ->get()
            : Company::query()
                ->with('connection')
                ->whereIn('id', CompanyContext::givenTo($user))
                ->orderBy('sequence')
                ->get();
        $others = $companies->count();
        $companies = $companies->whereIn('id', CompanyContext::heldBy($reader, $companies->modelKeys()));

        return [
            'other_companies' => $others - $companies->count(),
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
            // Says which of the two answers above this is: a list the administrator granted,
            // or the whole estate the owner holds by construction. A client that cannot tell
            // them apart shows the owner an enumerated list he never chose, and will show it
            // as stale the day a new company is discovered.
            'implicit' => (bool) $user->is_owner,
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
     * @return array<string, bool> key => granted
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
     * What saving this list would give somebody that they do not hold already, which is what an
     * escalation check must look at.
     *
     * The list is saved whole. What stands in it and stood there before was given by whoever gave it,
     * and saving something else beside it hands nothing out. A "no" left out of it does: their role may
     * say yes. Taking something away needs no authority over it.
     *
     * @param  Role|null  $role  the role they hold once it is saved
     * @param  array<string, bool>  $overrides
     * @return list<string>
     */
    public static function newlyGiven(?User $person, ?Role $role, array $overrides): array
    {
        $kept = [];

        foreach ($person?->permissionOverrides()->get() ?? [] as $permission) {
            $kept[$permission->key] = (bool) $permission->pivot->granted;
        }

        $holds = static fn (?Role $as, array $said): array => array_keys(array_filter([
            ...array_fill_keys($as?->permissions()->pluck('key')->all() ?? [], true),
            ...$said,
        ]));

        return array_values(array_unique([
            ...array_diff($holds($role, $overrides), $holds($person?->role, $kept)),
            // Held through their role today, and given to them by name it would stay when the role goes.
            ...array_diff(array_keys(array_filter($overrides)), array_keys(array_filter($kept))),
        ]));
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
