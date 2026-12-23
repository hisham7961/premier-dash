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
 * Nobody hands out an authority they were not given.
 *
 * SEC-02. `admin.manage_users` and `admin.manage_roles` are the two permissions that can
 * create permissions, and without a rule against it the administration screens are a ladder:
 * tick "profit and margins" on your own role, or give it to a colleague and ask them what it
 * says, and the figures the owner withheld are yours. No attack is involved — the screens
 * simply do what they are asked.
 */
final class EscalationTest extends TestCase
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
     * The administration routes additionally require a confirmed second factor, so every
     * actor here needs one before the question this test asks can even be reached.
     */
    private function withSecondFactor(User $user): User
    {
        $user->forceFill([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user->fresh();
    }

    #[Test]
    public function an_administrator_cannot_grant_a_permission_they_do_not_hold(): void
    {
        $admin = $this->withSecondFactor($this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_ROLES], [$this->companyId]));

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/roles', [
                'key' => 'quiet_escalation',
                'name' => 'Quiet escalation',
                'name_ar' => 'تصعيد هادئ',
                'permissions' => [Permissions::ADMIN_MANAGE_ROLES, Permissions::FINANCE_VIEW_PROFIT],
            ])
            ->assertStatus(422)
            ->assertJson(['error' => 'permission_not_held', 'permission' => Permissions::FINANCE_VIEW_PROFIT]);

        self::assertNull(Role::query()->where('key', 'quiet_escalation')->first());
    }

    #[Test]
    public function an_administrator_can_grant_a_permission_they_do_hold(): void
    {
        $admin = $this->withSecondFactor($this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_ROLES, Permissions::SALES_VIEW],
            [$this->companyId],
        ));

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/roles', [
                'key' => 'sales_reader',
                'name' => 'Sales reader',
                'name_ar' => 'قارئ المبيعات',
                'permissions' => [Permissions::SALES_VIEW],
            ])
            ->assertCreated();
    }

    #[Test]
    public function an_administrator_cannot_edit_the_role_they_hold_themselves(): void
    {
        $admin = $this->withSecondFactor($this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_ROLES], [$this->companyId]));

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/roles/{$admin->role_id}", [
                'permissions' => [Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_ROLES],
            ])
            ->assertStatus(422)
            ->assertJson(['error' => 'own_role']);
    }

    #[Test]
    public function an_administrator_cannot_tick_a_permission_override_they_do_not_hold(): void
    {
        $admin = $this->withSecondFactor($this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS], [$this->companyId]));
        $colleague = $this->userWith([Permissions::SALES_VIEW], [$this->companyId]);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/users/{$colleague->id}", [
                'permission_overrides' => [Permissions::FINANCE_VIEW_PROFIT],
            ])
            ->assertStatus(422)
            ->assertJson(['error' => 'permission_not_held']);

        self::assertFalse($colleague->fresh()->hasPermission(Permissions::FINANCE_VIEW_PROFIT));
    }

    #[Test]
    public function an_administrator_cannot_change_their_own_role_or_permissions(): void
    {
        $admin = $this->withSecondFactor($this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS], [$this->companyId]));

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/users/{$admin->id}", [
                'permission_overrides' => [Permissions::ADMIN_MANAGE_USERS, Permissions::FINANCE_VIEW_PROFIT],
            ])
            ->assertStatus(422)
            ->assertJson(['error' => 'own_account']);
    }

    #[Test]
    public function an_administrator_cannot_hand_somebody_a_role_bigger_than_their_own(): void
    {
        $admin = $this->withSecondFactor($this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS], [$this->companyId]));
        $colleague = $this->userWith([Permissions::SALES_VIEW], [$this->companyId]);

        $big = Role::query()->create([
            'key' => 'everything',
            'name' => 'Everything',
            'name_ar' => 'كل شيء',
            'is_system' => false,
            'sort_order' => 950,
        ]);
        $big->permissions()->sync(
            Permission::query()->whereIn('key', [Permissions::FINANCE_VIEW_PROFIT])->pluck('id')->all(),
        );

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/users/{$colleague->id}", ['role_id' => $big->id])
            ->assertStatus(422)
            ->assertJson(['error' => 'role_beyond_your_own']);
    }

    /** @param  list<string>  $permissions */
    private function colleagueInARoleWith(array $permissions): User
    {
        $role = Role::query()->create(['key' => 'books', 'name' => 'Books', 'name_ar' => 'الدفاتر', 'is_system' => false, 'sort_order' => 940]);
        $role->permissions()->sync(Permission::query()->whereIn('key', $permissions)->pluck('id')->all());
        $colleague = $this->userWith([], [$this->companyId]);
        $colleague->forceFill(['role_id' => $role->id])->save();

        return $colleague->fresh();
    }

    /** A person and a role are saved whole. What somebody else gave them is not given again by saving the rest. */
    #[Test]
    public function what_somebody_else_gave_stays_where_it_is_while_the_rest_is_changed(): void
    {
        $admin = $this->withSecondFactor($this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS, Permissions::ADMIN_MANAGE_ROLES, Permissions::SALES_VIEW], [$this->companyId]));
        $colleague = $this->colleagueInARoleWith([Permissions::FINANCE_VIEW, Permissions::SALES_VIEW]);
        EffectivePermissions::write($colleague, [Permissions::FINANCE_VIEW_PROFIT => true]);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/users/{$colleague->id}", [
                'name' => 'A new name',
                'role_id' => $colleague->role_id,
                'permission_overrides' => [['key' => Permissions::FINANCE_VIEW_PROFIT, 'granted' => true], ['key' => Permissions::SALES_VIEW, 'granted' => false]],
            ])
            ->assertOk();

        $now = $colleague->fresh();
        self::assertSame(['A new name', true, false], [$now->name, $now->hasPermission(Permissions::FINANCE_VIEW_PROFIT), $now->hasPermission(Permissions::SALES_VIEW)]);

        $this->actingAs($admin->fresh())
            ->patchJson("/api/v1/admin/roles/{$colleague->role_id}", ['name' => 'Ledgers', 'permissions' => [Permissions::FINANCE_VIEW]])
            ->assertOk();
        self::assertSame(['Ledgers', [Permissions::FINANCE_VIEW]], [$now->role->fresh()->name, $now->role->permissions()->pluck('key')->all()]);

        // What the role gives them today would outlast the role, given to them by name.
        $this->actingAs($admin->fresh())
            ->patchJson("/api/v1/admin/users/{$colleague->id}", ['permission_overrides' => [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT]])
            ->assertStatus(422)
            ->assertJson(['error' => 'permission_not_held', 'permission' => Permissions::FINANCE_VIEW]);
    }

    /** The owner said no to one person whose role says yes. Leaving the no out of the list would be a yes. */
    #[Test]
    public function nobody_gives_back_what_they_do_not_hold_by_leaving_a_refusal_out(): void
    {
        $admin = $this->withSecondFactor($this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS], [$this->companyId]));
        $colleague = $this->colleagueInARoleWith([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT]);
        EffectivePermissions::write($colleague, [Permissions::FINANCE_VIEW_PROFIT => false]);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/users/{$colleague->id}", ['permission_overrides' => []])
            ->assertStatus(422)
            ->assertJson(['error' => 'permission_not_held', 'permission' => Permissions::FINANCE_VIEW_PROFIT]);

        self::assertFalse($colleague->fresh()->hasPermission(Permissions::FINANCE_VIEW_PROFIT));
    }

    #[Test]
    public function the_owner_is_outside_the_rule(): void
    {
        $owner = $this->withSecondFactor($this->userWith([], [$this->companyId], isOwner: true));

        $this->actingAs($owner)
            ->postJson('/api/v1/admin/roles', [
                'key' => 'finance_lead',
                'name' => 'Finance lead',
                'name_ar' => 'مسؤول المالية',
                'permissions' => [Permissions::FINANCE_VIEW_PROFIT],
            ])
            ->assertCreated();
    }
}
