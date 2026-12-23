<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Access\Permissions;
use App\Domain\Access\Roles;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Restoring an account is a grant, and runs the same gauntlet as making one — SEC-02.
 *
 * `store()` refuses to hand out a permission the person making the account does not hold, and
 * `update()` refuses to tick one. `restore()` did neither, and it is the act that hands out the
 * most at once: the account comes back holding every permission and every company it held when
 * it was deactivated. So an administrator who could not grant themselves profit figures could
 * resurrect a dormant account that already held them and sign in as it — the old password still
 * worked, because `must_change_password` is advice to the person signing in, not a reset.
 *
 * And if an owner account had ever been deactivated, a non-owner administrator could bring it
 * back, under a password they may well have set themselves when they created it.
 */
final class UserRestoreAuthorityTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $secondCompanyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $this->companyId = $first->id;
        $this->secondCompanyId = $second->id;
    }

    #[Test]
    public function an_administrator_cannot_restore_an_account_holding_a_permission_they_lack(): void
    {
        $dormant = $this->deactivated($this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT],
            [$this->companyId],
        ));

        // Holding everything the dormant account holds EXCEPT the profit key, so the refusal
        // names the one thing that is actually beyond this administrator.
        $admin = $this->administrator([
            Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS,
            Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW,
        ]);

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/users/'.$dormant->id.'/restore')
            ->assertForbidden()
            ->assertJsonPath('error', 'permission_not_held')
            ->assertJsonPath('permission', Permissions::FINANCE_VIEW_PROFIT);

        self::assertTrue(
            User::onlyTrashed()->whereKey($dormant->id)->exists(),
            'and the account stayed deactivated',
        );
    }

    /** The control: the same act by somebody who does hold what the account holds. */
    #[Test]
    public function an_administrator_can_restore_an_account_within_their_own_authority(): void
    {
        $dormant = $this->deactivated($this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
            [$this->companyId],
        ));

        $admin = $this->administrator([
            Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS,
            Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW,
        ]);

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/users/'.$dormant->id.'/restore')
            ->assertOk()
            ->assertJsonPath('data.is_deactivated', false);
    }

    #[Test]
    public function an_administrator_cannot_restore_an_account_whose_role_holds_more_than_theirs(): void
    {
        $role = Role::query()->create([
            'key' => 'profit_reader', 'name' => 'Profit reader', 'name_ar' => 'قارئ الأرباح',
            'is_system' => false, 'sort_order' => 940,
        ]);

        $role->permissions()->sync(Permission::query()->whereIn('key', [
            Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT,
        ])->pluck('id')->all());

        $dormant = $this->userWith([], [$this->companyId]);
        $dormant->forceFill(['role_id' => $role->id])->save();
        $dormant = $this->deactivated($dormant->fresh());

        $this->actingAs($this->administrator())
            ->postJson('/api/v1/admin/users/'.$dormant->id.'/restore')
            ->assertForbidden()
            ->assertJsonPath('error', 'role_beyond_your_own');

        self::assertTrue(User::onlyTrashed()->whereKey($dormant->id)->exists());
    }

    /**
     * Whoever has such an account in hand reads what it reads and says what its holder would say. What an
     * adviser signs is worth something because nobody who works here can sign it for them.
     */
    #[Test]
    public function an_advisers_account_and_one_that_reaches_more_are_opened_by_an_owner_only(): void
    {
        $adviser = $this->userWith([]);
        $adviser->forceFill(['role_id' => Role::query()->where('key', Roles::EXTERNAL_ACCOUNTANT)->value('id')])->save();
        $further = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId, $this->secondCompanyId]);
        $administrator = $this->administrator([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS, Permissions::DASHBOARD_VIEW]);
        $owner = $this->userWith([], isOwner: true);
        $password = ['password' => 'Said-Out-Loud-4-You!'];

        foreach (['outside_account' => $adviser, 'reaches_more_than_you' => $further] as $because => $one) {
            $refused = fn (string $act, TestResponse $answer): TestResponse => $answer->assertForbidden()
                ->assertJsonPath('error', $because)
                ->assertJsonPath('message', __("company_authority.people.{$act}.{$because}", locale: 'en'))
                ->assertJsonPath('message_ar', __("company_authority.people.{$act}.{$because}", locale: 'ar'));

            $refused('password', $this->actingAs($administrator)->putJson("/api/v1/admin/users/{$one->id}/password", $password));
            self::assertSame($one->password, $one->fresh()?->password, $because);

            $this->deactivated($one);
            $refused('restore', $this->actingAs($administrator)->postJson("/api/v1/admin/users/{$one->id}/restore"));
            self::assertTrue(User::onlyTrashed()->whereKey($one->id)->exists(), $because);

            $this->actingAs($owner)->postJson("/api/v1/admin/users/{$one->id}/restore")->assertOk();
            $this->actingAs($owner)->putJson("/api/v1/admin/users/{$one->id}/password", $password)->assertOk();
        }

        // Within what the administrator reaches it is theirs to do, as before.
        $within = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $this->actingAs($administrator)->putJson("/api/v1/admin/users/{$within->id}/password", $password)->assertOk();
    }

    #[Test]
    public function a_non_owner_cannot_restore_a_soft_deleted_owner_account(): void
    {
        $owner = $this->userWith([], [$this->companyId], isOwner: true);
        $owner->forceFill(['is_active' => false])->save();
        $owner->delete();

        // An administrator holding every permission there is, and still not the owner.
        $admin = $this->administrator(array_keys(Permissions::catalogue()));

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/users/'.$owner->id.'/restore')
            ->assertForbidden()
            ->assertJsonPath('error', 'owner_account_protected');

        self::assertTrue(User::onlyTrashed()->whereKey($owner->id)->exists());
    }

    /**
     * A legitimate restore leaves nothing of the old credential behind: no token, and a
     * password that no longer authenticates. `must_change_password` alone is not a reset — it
     * is a thing the application asks the person to do after they have already signed in with
     * the password the administrator knows.
     */
    #[Test]
    public function a_restored_account_keeps_neither_its_tokens_nor_its_password(): void
    {
        $dormant = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $dormant->forceFill(['password' => Hash::make('the-password-the-admin-set')])->save();
        $dormant->createToken('phone');
        $dormant->createToken('laptop');

        // `destroy()` is the ordinary way in, and it does take the tokens; they are put back
        // here so that this test is about `restore()` rather than about `destroy()`.
        $dormant->delete();
        $dormant->createToken('a token that outlived the deactivation');

        $admin = $this->administrator([
            Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS, Permissions::DASHBOARD_VIEW,
        ]);

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/admin/users/'.$dormant->id.'/restore')
            ->assertOk();

        $restored = User::query()->whereKey($dormant->id)->firstOrFail();

        self::assertFalse(
            Hash::check('the-password-the-admin-set', (string) $restored->password),
            'the password the account was deactivated with still signs in',
        );
        self::assertTrue((bool) $restored->must_change_password);
        self::assertTrue((bool) $restored->is_active);
        self::assertSame(0, $restored->tokens()->count(), 'a token survived the restore');

        $issued = (string) $response->json('meta.temporary_password');

        self::assertNotSame('', $issued, 'a restore that resets the password must say what it reset it to, once');
        self::assertTrue(
            Hash::check($issued, (string) $restored->password),
            'the one-time password in the response is the one the account now has',
        );
    }

    // ------------------------------------------------------------------ fixtures

    private function deactivated(User $user): User
    {
        $user->tokens()->delete();
        $user->forceFill(['is_active' => false])->save();
        $user->delete();

        return $user;
    }

    /** @param list<string>|null $permissions */
    private function administrator(?array $permissions = null): User
    {
        $user = $this->userWith(
            $permissions ?? [Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS],
            [$this->companyId],
        );

        $user->forceFill([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user->fresh();
    }
}
