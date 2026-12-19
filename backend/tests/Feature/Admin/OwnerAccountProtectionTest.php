<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Access\Permissions;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What an administrator who is not the owner may change on the owner's own record. Nothing.
 *
 * The guard used to name three fields — `role_id`, `is_active`, `company_ids` — and allow
 * everything else, so each field added to `update()`'s validated set afterwards defaulted to
 * writable on the owner record. Reproduced over HTTP against an administrator holding only
 * `admin.view` and `admin.manage_users`: 200 on `name`; 200 on `email`, after which the
 * owner's stored sign-in address was the administrator's value and the owner could no longer
 * sign in with the address they know; and 200 on `force_password_change`, which took every one
 * of the owner's tokens with it. Recovery from either needs a shell on the host.
 *
 * The provider below is the point of this file. It reads the field list out of `update()`'s
 * own `validate()` call rather than being written out here, so a field added to that call
 * tomorrow appears as a case the same day — and fails until somebody has decided, in
 * `UserAdminController::OWNER_FIELDS_A_NON_OWNER_MAY_CHANGE`, whether a non-owner may write it.
 * A hand-written list of fields would have passed throughout the period this defect existed,
 * because the fields that were exposed are precisely the ones nobody thought to write down.
 */
final class OwnerAccountProtectionTest extends TestCase
{
    use RefreshDatabase;

    private const CONTROLLER = __DIR__.'/../../../app/Http/Controllers/Api/V1/Admin/UserAdminController.php';

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $this->companyId = $first->id;
    }

    /**
     * Every top-level field `UserAdminController::update()` validates.
     *
     * Read from the source rather than listed, which is the whole mechanism: the fields this
     * defect exposed were the ones added to `update()` after the guard was written.
     *
     * @return iterable<string, array{0: string}>
     */
    public static function validatedFields(): iterable
    {
        $source = (string) file_get_contents(self::CONTROLLER);

        $start = strpos($source, 'public function update(');
        self::assertIsInt($start, 'UserAdminController::update() has been renamed.');

        $open = strpos($source, '$request->validate([', (int) $start);
        self::assertIsInt($open, 'UserAdminController::update() no longer validates inline.');

        $close = strpos($source, '        ]);', (int) $open);
        self::assertIsInt($close, 'the validate() call could not be delimited.');

        $block = substr($source, (int) $open, (int) $close - (int) $open);

        $matches = [];
        preg_match_all("/^\s{12}'([a-z_.*]+)'\s*=>/m", $block, $matches);

        $fields = array_values(array_filter(
            $matches[1],
            // `company_ids.*` and `permission_overrides.*.key` are rules about the members of
            // a field, not fields of their own.
            static fn (string $field): bool => ! str_contains($field, '.'),
        ));

        self::assertGreaterThan(5, count($fields), 'the field list was not parsed');

        foreach ($fields as $field) {
            yield $field => [$field];
        }
    }

    #[Test]
    #[DataProvider('validatedFields')]
    public function a_non_owner_administrator_cannot_change_any_field_of_the_owner_record(string $field): void
    {
        $owner = $this->owner();
        $before = $owner->getAttributes();
        $token = $owner->createToken('phone')->plainTextToken;

        $admin = $this->administrator();

        $this->actingAs($admin)->patchJson('/api/v1/admin/users/'.$owner->id, [$field => $this->valueFor($field)])
            ->assertStatus(422)
            ->assertJsonPath('error', 'owner_account_protected');

        $after = $owner->fresh()?->getAttributes() ?? [];

        foreach ($before as $column => $value) {
            self::assertSame(
                $value,
                $after[$column] ?? null,
                "A non-owner administrator changed the owner's {$column} by sending '{$field}'.",
            );
        }

        self::assertSame(
            1,
            $owner->tokens()->count(),
            "Sending '{$field}' took the owner's tokens, which is a sign-out weapon whatever else it is.",
        );

        self::assertNotNull($token);
    }

    /** The owner, editing their own record, is not shut out of their own profile. */
    #[Test]
    public function the_owner_may_still_change_their_own_name_and_address(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->patchJson('/api/v1/admin/users/'.$owner->id, [
            'name' => 'The Owner, Renamed',
            'email' => 'owner-new@premier-dash.test',
        ])->assertOk();

        self::assertSame('The Owner, Renamed', $owner->fresh()?->name);
        self::assertSame('owner-new@premier-dash.test', $owner->fresh()?->email);
    }

    /**
     * And the three that lock the platform out of itself stay refused even for the owner. An
     * owner who deactivates or re-scopes their own record is the same outage as an
     * administrator doing it to them.
     */
    #[Test]
    public function not_even_the_owner_may_demote_deactivate_or_rescope_the_owner_record(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner);

        foreach ([
            ['is_active' => false],
            ['company_ids' => []],
            ['role_id' => $this->plainRole()->id],
        ] as $payload) {
            $this->patchJson('/api/v1/admin/users/'.$owner->id, $payload)
                ->assertStatus(422)
                ->assertJsonPath('error', 'owner_account_protected');
        }

        self::assertTrue((bool) $owner->fresh()?->is_active);
    }

    /**
     * The decoupling. A deliberate forced password change is not a sign-out:
     * `RequirePasswordChange` already shuts every route but the change itself, and deleting
     * the tokens on top of that only removed the session the person would have changed it
     * from. On the owner's record it was a one-field lock-out.
     */
    #[Test]
    public function forcing_a_password_change_no_longer_purges_the_accounts_tokens(): void
    {
        $subject = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $subject->createToken('phone');

        $admin = $this->administrator();

        $this->actingAs($admin)->patchJson('/api/v1/admin/users/'.$subject->id, ['force_password_change' => true])
            ->assertOk();

        self::assertTrue((bool) $subject->fresh()?->must_change_password);
        self::assertSame(1, $subject->tokens()->count(), 'the flag blocks the routes; it does not sign anybody out');
    }

    /** But a change that genuinely narrows access still does. */
    #[Test]
    public function narrowing_access_still_takes_the_accounts_tokens(): void
    {
        $subject = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $subject->createToken('phone');

        $admin = $this->administrator();

        $this->actingAs($admin)->patchJson('/api/v1/admin/users/'.$subject->id, ['company_ids' => []])
            ->assertOk();

        self::assertSame(0, $subject->tokens()->count());
    }

    // ------------------------------------------------------------------ fixtures

    private function owner(): User
    {
        return $this->withSecondFactor($this->userWith([], [$this->companyId], isOwner: true));
    }

    private function administrator(): User
    {
        return $this->withSecondFactor($this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS],
            [$this->companyId],
        ));
    }

    private function plainRole(): Role
    {
        return Role::query()->firstOrCreate(
            ['key' => 'plain_reader'],
            ['name' => 'Plain reader', 'name_ar' => 'قارئ', 'is_system' => false, 'sort_order' => 950],
        );
    }

    /** The administration routes need a confirmed second factor before anything else. */
    private function withSecondFactor(User $user): User
    {
        $user->forceFill([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
            'password' => Hash::make('a-password-nobody-uses'),
        ])->save();

        return $user->fresh();
    }

    /**
     * A value that passes `update()`'s own validation for this field, so the request reaches
     * the guard rather than stopping at the validator.
     *
     * A field with no value here fails loudly: a new field is a decision somebody has to make,
     * and the decision includes saying what a hostile value for it looks like.
     */
    private function valueFor(string $field): mixed
    {
        return match ($field) {
            'name' => 'Owned By Somebody Else',
            'email' => 'attacker@premier-dash.test',
            // The second sign-in identifier, added when an e-mail address became optional.
            // Hostile in exactly the way `email` is: an administrator who could write it would
            // decide what the owner types at the sign-in screen, and the owner would be left
            // typing an identifier that no longer names their account. So it stays outside
            // `OWNER_FIELDS_A_NON_OWNER_MAY_CHANGE`, which is still empty.
            'username' => 'not-the-owner',
            'role_id' => $this->plainRole()->id,
            'is_active' => false,
            'company_ids' => [],
            'locale' => 'en',
            'timezone' => 'UTC',
            'reporting_currency' => 'USD',
            'permission_overrides' => [['key' => Permissions::ADMIN_VIEW, 'granted' => true]],
            'force_password_change' => true,
            default => self::fail(
                "UserAdminController::update() validates '{$field}' and this test does not know what a "
                .'hostile value for it looks like. Add one here, and decide whether a non-owner may write '
                .'it on the owner record in UserAdminController::OWNER_FIELDS_A_NON_OWNER_MAY_CHANGE.',
            ),
        };
    }
}
