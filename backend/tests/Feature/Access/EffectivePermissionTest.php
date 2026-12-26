<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\EffectivePermissions;
use App\Domain\Access\Permissions;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §28's permission matrix, and the sentence that decides what it has to be:
 *
 * > *"Test effective permission behavior rather than only testing stored role values."*
 *
 * A screen that lists the role's permissions is not a preview of what somebody can do. The role
 * is one of three inputs — the role, the per-user override, and `is_owner` — and reading the
 * first alone is how an administrator comes to believe a colleague cannot see the margin.
 *
 * The first test here is the one that matters: every key this reports is checked against the
 * answer the application itself would give. The rest are the behaviours that answer depends on.
 */
final class EffectivePermissionTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $this->companyId = $first->id;
    }

    /**
     * Somebody whose permissions come from their ROLE.
     *
     * `userWith` grants through the per-user pivot, which is the other half of the sum. A
     * matrix that cannot tell the two apart is the defect this class exists to catch, so the
     * tests about inheritance need a role that genuinely carries the grant.
     */
    private function roleUser(array $permissions, array $companyIds = []): User
    {
        static $n = 0;
        $n++;

        $role = Role::query()->create([
            'key' => 'matrix_role_'.$n,
            'name' => 'Matrix role '.$n,
            'name_ar' => 'دور المصفوفة '.$n,
            'is_system' => false,
            'sort_order' => 950 + $n,
        ]);

        $role->permissions()->sync(Permission::query()->whereIn('key', $permissions)->pluck('id')->all());

        $user = $this->userWith([], $companyIds);
        $user->forceFill(['role_id' => $role->id])->save();

        return User::query()->with(['role.permissions', 'permissionOverrides', 'companies'])->find($user->id);
    }

    private function withSecondFactor(User $user): User
    {
        $user->forceFill([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user->fresh();
    }

    private function override(User $user, string $key, bool $granted): void
    {
        $id = Permission::query()->where('key', $key)->value('id');

        $user->permissionOverrides()->syncWithoutDetaching([$id => ['granted' => $granted]]);
        $user->load('permissionOverrides');
    }

    /**
     * The invariant. If this fails, the matrix is telling an administrator something the
     * application will not do, which is worse than showing them nothing.
     *
     * The fixture below now holds four REFINEMENTS without their parents. That is the
     * strengthening, and it is the whole of the vacuity: `finance.view_profit` and
     * `sales.view` are ordinary keys whose stored value and effective value can never differ,
     * so this loop ran over rows where it could not fail while the one state it exists to
     * catch — `grantedPermissionKeys()` dropping a refinement whose parent is absent — was
     * never built. With these four in place the loop fails on four rows against the old
     * `EffectivePermissions`, which is what it was written to do.
     */
    #[Test]
    public function every_row_agrees_with_the_answer_the_application_would_give(): void
    {
        $user = $this->roleUser([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [$this->companyId]);

        $this->override($user, Permissions::SALES_VIEW, false);
        $this->override($user, Permissions::FINANCE_VIEW_PROFIT, true);

        // Each of these refines a key this reader does not hold: `sales.view` is revoked
        // above, and `finance.view` and `ai.use` were never granted.
        $this->override($user, Permissions::SALES_VIEW_SUBSCRIPTIONS, true);
        $this->override($user, Permissions::FINANCE_VIEW_TAX, true);
        $this->override($user, Permissions::FINANCE_VIEW_SIMULATIONS, true);
        $this->override($user, Permissions::AI_USE_ATTACHMENTS, true);

        $fresh = User::query()->with(['role.permissions', 'permissionOverrides'])->find($user->id);

        foreach (EffectivePermissions::for($fresh) as $row) {
            self::assertSame(
                $fresh->hasPermission($row['key']),
                $row['effective'],
                $row['key'].' is reported as '.var_export($row['effective'], true)
                    .' but the application answers '.var_export($fresh->hasPermission($row['key']), true),
            );
        }
    }

    /**
     * A refinement granted without its parent: reported as granted, reported as ineffective,
     * and told which key would make it work.
     *
     * A bare `effective: false` would be correct and useless — the administrator ticked the
     * box and the screen shows it off, with nothing saying why or what to do next.
     */
    #[Test]
    public function a_refinement_held_without_its_parent_is_reported_as_granted_and_inert(): void
    {
        $user = $this->roleUser([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $this->override($user, Permissions::FINANCE_VIEW_TAX, true);

        $fresh = $user->fresh(['role.permissions', 'permissionOverrides']);

        $row = collect(EffectivePermissions::for($fresh))
            ->firstWhere('key', Permissions::FINANCE_VIEW_TAX);

        self::assertSame('granted', $row['override'], 'the administrator did tick it');
        self::assertFalse($row['effective'], 'and the application answers false');
        self::assertFalse($fresh->hasPermission(Permissions::FINANCE_VIEW_TAX));
        self::assertSame(
            Permissions::FINANCE_VIEW,
            $row['inert'],
            'the screen must be able to say which key is missing',
        );

        // Grant the parent and the same key becomes live, with nothing else changed.
        $this->override($fresh, Permissions::FINANCE_VIEW, true);
        $live = $fresh->fresh(['role.permissions', 'permissionOverrides']);

        $after = collect(EffectivePermissions::for($live))->firstWhere('key', Permissions::FINANCE_VIEW_TAX);

        self::assertTrue($after['effective']);
        self::assertNull($after['inert']);
    }

    /** Every ordinary row carries `inert` as null rather than omitting the key. */
    #[Test]
    public function an_ordinary_row_is_not_marked_inert(): void
    {
        $user = $this->roleUser([Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW], [$this->companyId]);

        foreach (EffectivePermissions::for($user->fresh(['role.permissions', 'permissionOverrides'])) as $row) {
            self::assertArrayHasKey('inert', $row);
            self::assertNull($row['inert'], $row['key'].' is marked inert and nothing was granted without its parent');
        }
    }

    #[Test]
    public function a_revoke_turns_off_what_the_role_grants_and_is_marked_as_a_conflict(): void
    {
        $user = $this->roleUser([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [$this->companyId]);
        $this->override($user, Permissions::SALES_VIEW, false);

        $row = collect(EffectivePermissions::for($user->fresh(['role.permissions', 'permissionOverrides'])))
            ->firstWhere('key', Permissions::SALES_VIEW);

        self::assertTrue($row['from_role'], 'the role still grants it');
        self::assertSame('revoked', $row['override']);
        self::assertFalse($row['effective']);
        self::assertTrue($row['conflict'], 'the role and the override disagree, which is the point of a revoke');
        self::assertSame(EffectivePermissions::FROM_OVERRIDE, $row['source']);
    }

    #[Test]
    public function a_grant_turns_on_what_the_role_does_not_carry(): void
    {
        $user = $this->roleUser([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $this->override($user, Permissions::FINANCE_VIEW_PROFIT, true);

        $row = collect(EffectivePermissions::for($user->fresh(['role.permissions', 'permissionOverrides'])))
            ->firstWhere('key', Permissions::FINANCE_VIEW_PROFIT);

        self::assertFalse($row['from_role']);
        self::assertSame('granted', $row['override']);
        self::assertTrue($row['effective']);
        self::assertTrue($row['conflict']);
        self::assertTrue($row['sensitive'], 'profit is one of the sensitive figures §27 names');
    }

    #[Test]
    public function the_owners_authority_comes_from_the_account_and_not_from_a_role(): void
    {
        $owner = $this->userWith([], [$this->companyId], isOwner: true);

        $rows = EffectivePermissions::for($owner->fresh(['role.permissions', 'permissionOverrides']));

        self::assertNotSame([], $rows);

        foreach ($rows as $row) {
            self::assertTrue($row['effective'], $row['key'].' should be held by the owner');
            self::assertSame(EffectivePermissions::FROM_OWNER, $row['source']);
            self::assertFalse($row['conflict'], 'the owner has no role to disagree with');
        }
    }

    /**
     * The gap this closed. The pivot has carried `granted` since the first migration and
     * `permissionKeys()` has always honoured it, but the only shape the API accepted was a list
     * of keys — every one of them a grant. §28 asks for "enable or disable" in three separate
     * clauses and half of it had no spelling.
     */
    #[Test]
    public function an_administrator_can_take_one_permission_away_from_a_person_who_has_the_role(): void
    {
        $admin = $this->withSecondFactor($this->userWithEverything([$this->companyId]));
        $colleague = $this->roleUser([Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW_PROFIT], [$this->companyId]);

        self::assertTrue($colleague->hasPermission(Permissions::FINANCE_VIEW_PROFIT),
            'the role carries it to begin with');

        $this->actingAs($admin)
            ->patchJson('/api/v1/admin/users/'.$colleague->id, [
                'permission_overrides' => [
                    ['key' => Permissions::FINANCE_VIEW_PROFIT, 'granted' => false],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.permission_overrides.0.key', Permissions::FINANCE_VIEW_PROFIT)
            ->assertJsonPath('data.permission_overrides.0.granted', false);

        $after = User::query()->with(['role.permissions', 'permissionOverrides'])->find($colleague->id);

        self::assertFalse($after->hasPermission(Permissions::FINANCE_VIEW_PROFIT),
            'the revoke should take the permission away however the role reads');
    }

    /**
     * Taking a permission away needs no authority over it. Refusing a revoke would stop an
     * administrator narrowing access they can already see, which is the opposite of the rule.
     */
    #[Test]
    public function revoking_a_permission_the_administrator_does_not_hold_is_allowed(): void
    {
        $admin = $this->withSecondFactor($this->userWith([
            Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS,
        ], [$this->companyId]));

        $colleague = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        self::assertFalse($admin->hasPermission(Permissions::FINANCE_VIEW_PROFIT));

        $this->actingAs($admin)
            ->patchJson('/api/v1/admin/users/'.$colleague->id, [
                'permission_overrides' => [
                    ['key' => Permissions::FINANCE_VIEW_PROFIT, 'granted' => false],
                ],
            ])
            ->assertOk();
    }

    #[Test]
    public function granting_a_permission_the_administrator_does_not_hold_is_still_refused(): void
    {
        $admin = $this->withSecondFactor($this->userWith([
            Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS,
        ], [$this->companyId]));

        $colleague = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $this->actingAs($admin)
            ->patchJson('/api/v1/admin/users/'.$colleague->id, [
                'permission_overrides' => [
                    ['key' => Permissions::FINANCE_VIEW_PROFIT, 'granted' => true],
                ],
            ])
            ->assertStatus(422);
    }

    /** The old shape is what the existing screen sends, and it still means "grant". */
    #[Test]
    public function a_plain_list_of_keys_still_grants_them(): void
    {
        $admin = $this->withSecondFactor($this->userWithEverything([$this->companyId]));
        $colleague = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $this->actingAs($admin)
            ->patchJson('/api/v1/admin/users/'.$colleague->id, [
                'permission_overrides' => [Permissions::FINANCE_VIEW_PROFIT],
            ])
            ->assertOk()
            ->assertJsonPath('data.permission_overrides.0.granted', true);

        self::assertTrue(
            User::query()->with(['role.permissions', 'permissionOverrides'])->find($colleague->id)
                ->hasPermission(Permissions::FINANCE_VIEW_PROFIT),
        );
    }

    #[Test]
    public function what_a_person_is_given_by_name_is_listed_by_name_in_whichever_order_it_was_written(): void
    {
        $admin = $this->withSecondFactor($this->userWithEverything([$this->companyId]));
        $colleague = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $byName = [Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW_PROFIT, Permissions::SALES_VIEW];

        foreach ([array_reverse($byName), [$byName[1]], $byName, [$byName[2], $byName[0], $byName[1]]] as $written) {
            $listed = $this->actingAs($admin)->patchJson('/api/v1/admin/users/'.$colleague->id, ['permission_overrides' => $written])->assertOk()->json('data.permission_overrides.*.key');
            self::assertSame(array_values(array_intersect($byName, $written)), $listed);
        }
    }

    #[Test]
    public function the_preview_names_the_companies_that_bound_every_permission_in_it(): void
    {
        $admin = $this->withSecondFactor($this->userWithEverything([$this->companyId]));
        $colleague = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/admin/users/'.$colleague->id.'/permissions')
            ->assertOk();

        self::assertSame(count(Permissions::catalogue()), count($response->json('data.permissions')));
        self::assertSame([$this->companyId], array_column($response->json('data.reach.companies'), 'id'));
        self::assertNotSame([], $response->json('data.reach.connections'));
        self::assertSame(count(Permissions::catalogue()), $response->json('meta.counts.total'));
        self::assertNotSame([], $response->json('meta.groups'));
    }

    /**
     * What was given by hand comes out of the database in whatever order it lies there, and an answer that is compared with
     * the one before, or kept under what its reader may see, must not differ by that.
     */
    #[Test]
    public function what_somebody_holds_is_told_in_one_order_however_it_was_given(): void
    {
        [$first, $second] = [$this->roleUser([Permissions::DASHBOARD_VIEW]), $this->roleUser([Permissions::DASHBOARD_VIEW])];
        $given = [Permissions::SALES_VIEW, Permissions::PRODUCTS_VIEW, Permissions::REPORTS_VIEW, Permissions::FINANCE_VIEW];

        foreach ($given as $at => $key) {
            $this->override($first, $key, true);
            $this->override($second, $given[count($given) - 1 - $at], true);
        }

        $held = $first->fresh()->grantedPermissionKeys();
        self::assertCount(5, $held);
        self::assertSame($held, $second->fresh()->grantedPermissionKeys());
        self::assertSame($held, collect($held)->sort()->values()->all());
        self::assertSame($first->fresh()->authorityOnRecord(), $second->fresh()->authorityOnRecord());
    }

    #[Test]
    public function reading_the_preview_needs_the_permission_to_manage_users(): void
    {
        $nosy = $this->withSecondFactor($this->userWith([Permissions::ADMIN_VIEW], [$this->companyId]));
        $colleague = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $this->actingAs($nosy)
            ->getJson('/api/v1/admin/users/'.$colleague->id.'/permissions')
            ->assertForbidden();
    }

    #[Test]
    public function the_summary_counts_what_is_held_sensitive_overridden_and_in_conflict(): void
    {
        $user = $this->roleUser([Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW_PROFIT], [$this->companyId]);
        $this->override($user, Permissions::FINANCE_VIEW_PROFIT, false);
        $this->override($user, Permissions::SALES_VIEW, true);

        $counts = EffectivePermissions::summarise(
            EffectivePermissions::for($user->fresh(['role.permissions', 'permissionOverrides'])),
        );

        self::assertSame(count(Permissions::catalogue()), $counts['total']);
        self::assertSame(2, $counts['held'], 'the dashboard from the role and sales from the override');
        self::assertSame(0, $counts['sensitive'], 'the one sensitive permission was revoked');
        self::assertSame(2, $counts['overridden']);
        self::assertSame(2, $counts['conflicts']);
    }
}
