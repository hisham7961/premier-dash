<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Access\PasswordPolicy;
use App\Domain\Access\Permissions;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Creating an account the way the owner asked for in note ٤: he types the password and hands
 * the account over.
 *
 * The five demands, each with a test below:
 *
 * 1. accounts are created from the administration screen;
 * 2. two-factor is not required of anybody;
 * 3. a password as simple as `1234` is accepted;
 * 4. an e-mail address is not required — a username is enough;
 * 5. the owner sets the password himself.
 *
 * ## And the defences that did not move
 *
 * Relaxing what a password may be is not the same as relaxing what happens when somebody
 * guesses at one, and the last group of tests here is about exactly that boundary. A
 * four-character password is now acceptable; five wrong attempts at it still lock the account,
 * still before any hash is compared, and still with an audit row for each. If this file ever
 * passes its first half and fails its second, the owner's convenience has been paid for with
 * something he did not agree to sell.
 */
final class UserCreationTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $secondCompanyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();

        $this->companyId = (int) $first->id;
        $this->secondCompanyId = (int) $second->id;

        // The cache store is `array` under test, so each method starts with an empty sign-in
        // limiter. The two lockout tests below still exceed its five-per-identifier allowance
        // on purpose and say so where they do.
    }

    /** The owner, who is who note ٤ is about: he creates every account himself. */
    private function owner(): User
    {
        return $this->userWith([], [], isOwner: true);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'A Colleague',
            'username' => 'colleague',
            'password' => '1234',
            'role_id' => $this->plainRoleId(),
            'company_ids' => [$this->companyId],
        ], $overrides);
    }

    private function plainRoleId(): int
    {
        return (int) Role::query()->orderBy('sort_order')->value('id');
    }

    // ── 1. Created from the screen, with companies, and audited ──────────────────

    #[Test]
    public function the_owner_creates_an_account_from_the_administration_screen(): void
    {
        $response = $this->actingAs($this->owner())
            ->postJson('/api/v1/admin/users', $this->payload())
            ->assertCreated();

        $created = User::query()->where('username', 'colleague')->firstOrFail();

        self::assertSame('A Colleague', $created->name);
        self::assertTrue($created->is_active);
        self::assertFalse($created->is_owner);

        // The one-time password is gone from the response, because there is no longer a
        // password the server chose: the owner knows what he typed.
        $response->assertJsonMissingPath('meta.temporary_password');
    }

    /**
     * Note ه of the clarifications: the owner assigns companies as he creates the account.
     *
     * Asserted on the pivot rather than on the response, because the response is what this
     * screen draws and the pivot is what `CompanyContext` reads when the colleague signs in.
     */
    #[Test]
    public function the_companies_the_account_may_see_are_set_at_creation(): void
    {
        $this->actingAs($this->owner())
            ->postJson('/api/v1/admin/users', $this->payload([
                'company_ids' => [$this->companyId, $this->secondCompanyId],
            ]))
            ->assertCreated();

        $created = User::query()->where('username', 'colleague')->firstOrFail();

        self::assertEqualsCanonicalizing(
            [$this->companyId, $this->secondCompanyId],
            $created->companies->pluck('id')->map(intval(...))->all(),
        );
    }

    /**
     * An adviser is let into one legal entity by name and until a day. A company would open its
     * legal entity as well, for good, so their account has to be able to hold none.
     */
    #[Test]
    public function an_account_may_be_made_with_no_company_and_not_by_leaving_the_question_out(): void
    {
        $payload = $this->payload(['company_ids' => []]);
        $this->actingAs($this->owner())->postJson('/api/v1/admin/users', $payload)->assertCreated()->assertJsonPath('data.companies', []);
        self::assertSame(0, User::query()->where('username', 'colleague')->sole()->companies()->count());

        unset($payload['company_ids']);
        $this->postJson('/api/v1/admin/users', [...$payload, 'username' => 'another'])->assertUnprocessable()->assertJsonValidationErrors('company_ids');
    }

    /**
     * The الشركات column was empty on the owner's own row, and it was a display gap.
     *
     * The owner holds no `user_company_access` rows at all: his reach is implied by `is_owner`
     * and computed as every active, selected company. This screen read the pivot, so it
     * reported of the one account that sees everything that it sees nothing.
     */
    #[Test]
    public function the_owners_own_row_reports_the_companies_he_can_actually_reach(): void
    {
        $owner = $this->owner();

        self::assertCount(0, $owner->companies, 'the premise: the owner holds no pivot rows');

        $row = collect($this->actingAs($owner)->getJson('/api/v1/admin/users')->assertOk()->json('data'))
            ->firstWhere('id', $owner->id);

        self::assertNotNull($row);
        self::assertTrue($row['implicit_companies'], 'the row must say the list is implied, not granted');
        self::assertEqualsCanonicalizing(
            Company::query()->where('is_active', true)->where('is_selected', true)->pluck('id')->all(),
            collect($row['companies'])->pluck('id')->all(),
        );
    }

    #[Test]
    public function creating_an_account_writes_an_audit_entry_naming_who_did_it(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->postJson('/api/v1/admin/users', $this->payload())->assertCreated();

        $created = User::query()->where('username', 'colleague')->firstOrFail();

        $entry = AuditLog::query()
            ->where('action', 'admin.user_created')
            ->where('subject_id', (string) $created->id)
            ->firstOrFail();

        self::assertSame($owner->id, $entry->user_id);
        self::assertSame($owner->signInLabel(), $entry->actor_label);
        self::assertSame('colleague', $entry->context['identifier'] ?? null);
    }

    #[Test]
    public function editing_an_account_writes_an_audit_entry_naming_who_did_it(): void
    {
        $owner = $this->owner();
        $colleague = $this->userWith([], [$this->companyId]);

        $this->actingAs($owner)
            ->patchJson('/api/v1/admin/users/'.$colleague->id, ['name' => 'Renamed By The Owner'])
            ->assertOk();

        $entry = AuditLog::query()
            ->where('action', 'admin.user_updated')
            ->where('subject_id', (string) $colleague->id)
            ->firstOrFail();

        self::assertSame($owner->id, $entry->user_id);
        self::assertSame($owner->signInLabel(), $entry->actor_label);
    }

    #[Test]
    public function deleting_an_account_writes_an_audit_entry_naming_who_did_it(): void
    {
        $owner = $this->owner();
        $colleague = $this->userWith([], [$this->companyId]);

        $this->actingAs($owner)
            ->deleteJson('/api/v1/admin/users/'.$colleague->id)
            ->assertOk();

        $entry = AuditLog::query()
            ->where('action', 'admin.user_deactivated')
            ->where('subject_id', (string) $colleague->id)
            ->firstOrFail();

        self::assertSame($owner->id, $entry->user_id);
        self::assertSame($owner->signInLabel(), $entry->actor_label);
        self::assertNotNull($colleague->fresh()?->deleted_at);
    }

    /** A switched-off account keeps what it signs in with, so whoever types that is told of the way back. */
    #[Test]
    public function what_a_switched_off_account_signs_in_with_is_refused_with_the_way_to_bring_it_back(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner);
        $this->postJson('/api/v1/admin/users', $this->payload(['email' => 'colleague@premier-dash.test']))->assertCreated();
        $gone = User::query()->where('username', 'colleague')->sole();
        $another = $this->userWith([], [$this->companyId]);
        $sent = ['username' => 'Colleague', 'email' => 'Colleague@premier-dash.test'];

        // While somebody signs in with it, it is taken, and it is no other account's either way.
        foreach ($sent as $field => $value) {
            $this->postJson('/api/v1/admin/users', $this->payload(['username' => null, 'email' => null, $field => $value]))
                ->assertUnprocessable()->assertJsonPath("errors.{$field}.0", trans('validation.unique', ['attribute' => $field], 'en'));
        }
        $this->patchJson("/api/v1/admin/users/{$gone->id}", ['username' => 'colleague', 'email' => 'colleague@premier-dash.test'])->assertOk();

        $this->deleteJson("/api/v1/admin/users/{$gone->id}")->assertOk();

        foreach (['en', 'ar'] as $language) {
            $words = __('company_authority.people.switched_off_account_has_it', locale: $language);
            self::assertNotSame('company_authority.people.switched_off_account_has_it', $words);

            foreach ($sent as $field => $value) {
                $this->postJson('/api/v1/admin/users', $this->payload(['username' => null, 'email' => null, $field => $value]), ['X-Locale' => $language])
                    ->assertUnprocessable()->assertJsonPath("errors.{$field}.0", $words);
                $this->patchJson("/api/v1/admin/users/{$another->id}", [$field => $value], ['X-Locale' => $language])
                    ->assertUnprocessable()->assertJsonPath("errors.{$field}.0", $words);
            }
        }

        // It is no list of names either.
        $this->postJson('/api/v1/admin/users', $this->payload(['username' => ['colleague']]))->assertUnprocessable();

        $this->postJson("/api/v1/admin/users/{$gone->id}/restore")->assertOk()->assertJsonPath('data.sign_in_identifier', 'colleague');
    }

    // ── 4. No e-mail address required ────────────────────────────────────────────

    #[Test]
    public function an_account_created_without_an_email_address_can_sign_in(): void
    {
        $this->actingAs($this->owner())
            ->postJson('/api/v1/admin/users', $this->payload(['password' => '1234']))
            ->assertCreated();

        $created = User::query()->where('username', 'colleague')->firstOrFail();

        self::assertNull($created->email, 'the premise: no address was given and none was invented');

        $this->postJson('/api/v1/auth/login', [
            // The wire field is still called `email` and carries either identifier. See
            // `LoginController` for why it was not renamed.
            'email' => 'colleague',
            'password' => '1234',
            'device_name' => 'The colleague\'s phone',
        ])->assertOk()->assertJsonPath('user.sign_in_identifier', 'colleague');
    }

    #[Test]
    public function an_account_may_still_be_created_with_an_email_address_and_signs_in_with_it(): void
    {
        $this->actingAs($this->owner())
            ->postJson('/api/v1/admin/users', $this->payload([
                'username' => null,
                'email' => 'Colleague@Example.Test',
            ]))
            ->assertCreated();

        $created = User::query()->where('email', 'colleague@example.test')->firstOrFail();

        self::assertNull($created->username);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'colleague@example.test',
            'password' => '1234',
            'device_name' => 'A laptop',
        ])->assertOk();
    }

    #[Test]
    public function an_account_with_neither_identifier_is_refused(): void
    {
        $this->actingAs($this->owner())
            ->postJson('/api/v1/admin/users', $this->payload(['username' => null, 'email' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['username', 'email']);
    }

    /**
     * A username may not look like an e-mail address.
     *
     * Sign-in searches both identifier columns in one query. If the namespaces could overlap,
     * one person's username could shadow another person's address and the planner would decide
     * whose account a password was checked against.
     */
    #[Test]
    public function a_username_may_not_contain_an_at_sign(): void
    {
        $this->actingAs($this->owner())
            ->postJson('/api/v1/admin/users', $this->payload(['username' => 'ali@example.test']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['username']);
    }

    #[Test]
    public function an_update_may_not_leave_an_account_with_nothing_to_sign_in_with(): void
    {
        $colleague = $this->userWith([], [$this->companyId]);

        self::assertNotNull($colleague->email);
        self::assertNull($colleague->username);

        $this->actingAs($this->owner())
            ->patchJson('/api/v1/admin/users/'.$colleague->id, ['email' => null])
            ->assertStatus(422)
            ->assertJsonPath('error', 'identifier_required');

        self::assertNotNull($colleague->fresh()?->email);
    }

    #[Test]
    public function an_address_may_be_cleared_once_a_username_stands_in_its_place(): void
    {
        $colleague = $this->userWith([], [$this->companyId]);

        $this->actingAs($this->owner())
            ->patchJson('/api/v1/admin/users/'.$colleague->id, ['username' => 'Colleague', 'email' => null])
            ->assertOk();

        $fresh = $colleague->fresh();

        self::assertNull($fresh?->email);
        // Lower-cased on the way in, as `email` always has been, so `Colleague` and `colleague`
        // cannot become two accounts that the sign-in lookup chooses between.
        self::assertSame('colleague', $fresh?->username);
    }

    // ── 3. A simple password, at creation and at change ──────────────────────────

    #[Test]
    public function a_four_character_password_is_accepted_at_creation(): void
    {
        $this->actingAs($this->owner())
            ->postJson('/api/v1/admin/users', $this->payload(['password' => '1234']))
            ->assertCreated();

        $created = User::query()->where('username', 'colleague')->firstOrFail();

        self::assertTrue(Hash::check('1234', (string) $created->password));
    }

    #[Test]
    public function a_four_character_password_is_accepted_when_the_person_changes_it(): void
    {
        $colleague = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $colleague->forceFill(['password' => Hash::make('the-handed-over-one')])->save();

        $this->actingAs($colleague->fresh())
            ->putJson('/api/v1/auth/password', [
                'current_password' => 'the-handed-over-one',
                'password' => '4321',
                'password_confirmation' => '4321',
            ])
            ->assertOk();

        self::assertTrue(Hash::check('4321', (string) $colleague->fresh()?->password));
    }

    /**
     * The policy is one object, not a copy in each handler.
     *
     * Tightening it has to bind both flows at once or it has not been tightened. The create
     * flow is asserted here and the change flow below it, against the same stored value, which
     * is the only way to catch a handler that has quietly kept its own rules.
     */
    #[Test]
    public function tightening_the_stored_policy_binds_the_create_flow_and_the_change_flow_alike(): void
    {
        PasswordPolicy::fromArray(['min_length' => 12, 'require_symbols' => true])->save();

        $this->actingAs($this->owner())
            ->postJson('/api/v1/admin/users', $this->payload(['password' => '1234']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        $colleague = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $colleague->forceFill(['password' => Hash::make('the-handed-over-one')])->save();

        $this->actingAs($colleague->fresh())
            ->putJson('/api/v1/auth/password', [
                'current_password' => 'the-handed-over-one',
                'password' => '4321',
                'password_confirmation' => '4321',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    /** What ships, stated once so that a change to the defaults has to be deliberate. */
    #[Test]
    public function the_policy_ships_permissive(): void
    {
        $policy = PasswordPolicy::current();

        self::assertSame(4, $policy->minLength);
        self::assertFalse($policy->requireLetters);
        self::assertFalse($policy->requireMixedCase);
        self::assertFalse($policy->requireNumbers);
        self::assertFalse($policy->requireSymbols);
    }

    /**
     * An empty password is not a weak password, it is no password.
     *
     * The policy's floor is one character for that reason: a browser submitting the form on
     * `Enter` before anything was typed must not create an account anybody can sign into.
     */
    #[Test]
    public function an_empty_password_is_still_refused(): void
    {
        $this->actingAs($this->owner())
            ->postJson('/api/v1/admin/users', $this->payload(['password' => '']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    // ── 5. The owner sets it, and can set it again ───────────────────────────────

    #[Test]
    public function the_account_can_sign_in_straight_away_without_being_forced_to_change_the_password(): void
    {
        $this->actingAs($this->owner())
            ->postJson('/api/v1/admin/users', $this->payload())
            ->assertCreated();

        $created = User::query()->where('username', 'colleague')->firstOrFail();

        // The handover is the point: forcing a change here would take the account away from the
        // owner the moment he gave it away, and with no address there is no reset link back.
        self::assertFalse($created->must_change_password);

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'colleague',
            'password' => '1234',
            'device_name' => 'The colleague\'s phone',
        ])->assertOk()->json('token');

        // And it reaches something, rather than being held at the change-password screen.
        $this->withToken((string) $token)->getJson('/api/v1/auth/me')->assertOk();
    }

    /** The forced change is still available to an owner who wants it. */
    #[Test]
    public function a_forced_change_at_first_sign_in_can_still_be_asked_for(): void
    {
        $this->actingAs($this->owner())
            ->postJson('/api/v1/admin/users', $this->payload(['must_change_password' => true]))
            ->assertCreated();

        $created = User::query()->where('username', 'colleague')->firstOrFail();

        self::assertTrue($created->must_change_password);
    }

    /**
     * Resetting a forgotten password, which is the only way back for an account with no
     * address.
     */
    #[Test]
    public function the_owner_can_set_a_colleagues_password_and_every_session_it_had_is_closed(): void
    {
        $owner = $this->owner();
        $colleague = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $colleague->forceFill(['password' => Hash::make('forgotten')])->save();
        $colleague->createToken('a phone left on a desk');

        $this->actingAs($owner)
            ->putJson('/api/v1/admin/users/'.$colleague->id.'/password', ['password' => '1234'])
            ->assertOk()
            ->assertJsonPath('data.sessions_revoked', 1);

        self::assertTrue(Hash::check('1234', (string) $colleague->fresh()?->password));
        self::assertSame(0, $colleague->tokens()->count());

        $entry = AuditLog::query()
            ->where('action', 'admin.user_password_set')
            ->where('subject_id', (string) $colleague->id)
            ->firstOrFail();

        self::assertSame($owner->id, $entry->user_id);
    }

    #[Test]
    public function an_administrator_who_is_not_the_owner_cannot_set_the_owners_password(): void
    {
        $owner = $this->owner();
        $admin = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS], [$this->companyId]);
        $owner->forceFill(['password' => Hash::make('the-owners-own')])->save();

        $this->actingAs($admin)
            ->putJson('/api/v1/admin/users/'.$owner->id.'/password', ['password' => '1234'])
            ->assertStatus(403)
            ->assertJsonPath('error', 'owner_account_protected');

        self::assertTrue(Hash::check('the-owners-own', (string) $owner->fresh()?->password));
    }

    // ── 2. Two-factor is optional ────────────────────────────────────────────────

    #[Test]
    public function an_account_without_two_factor_can_sign_in_and_is_handed_a_token_not_a_challenge(): void
    {
        $colleague = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $colleague->forceFill(['password' => Hash::make('1234')])->save();

        self::assertFalse($colleague->fresh()?->hasTwoFactorEnabled());

        $this->postJson('/api/v1/auth/login', [
            'email' => $colleague->email,
            'password' => '1234',
            'device_name' => 'A laptop',
        ])
            ->assertOk()
            ->assertJsonPath('user.security.two_factor_enabled', false)
            ->assertJsonMissingPath('two_factor_required')
            ->assertJsonStructure(['token']);
    }

    #[Test]
    public function an_account_without_two_factor_can_administer_users(): void
    {
        $owner = $this->owner();

        self::assertFalse($owner->hasTwoFactorEnabled());

        $this->actingAs($owner)->getJson('/api/v1/admin/users')->assertOk();
        $this->actingAs($owner)->postJson('/api/v1/admin/users', $this->payload())->assertCreated();
    }

    // ── The defences that did not move ───────────────────────────────────────────

    /**
     * Five wrong guesses still lock the account, whatever the password policy says.
     *
     * The number is `premier.login.max_attempts`, read here rather than written as 5, so this
     * test measures the configured threshold rather than restating a guess about it.
     */
    #[Test]
    public function the_lockout_still_fires_after_the_configured_number_of_failures(): void
    {
        /*
         * The request throttle is stood down for this test, and only for this test.
         *
         * `throttle:login` allows five attempts a minute per identifier, which is the same
         * number as `premier.login.max_attempts`, so the sixth request — the one that proves
         * the lock holds against the RIGHT password — is answered 429 by the limiter before it
         * reaches the account at all. Asserting 429 would have pinned the limiter and said
         * nothing whatever about the lockout, and the lockout is the thing that survives a
         * limiter reset, an hour's patience or a second IP address. Both belts exist; this
         * test is about the one underneath.
         */
        $this->withoutMiddleware(ThrottleRequests::class);

        $colleague = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $colleague->forceFill(['password' => Hash::make('1234')])->save();

        $max = (int) config('premier.login.max_attempts', 5);

        for ($attempt = 0; $attempt < $max; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $colleague->email,
                'password' => 'not-the-password',
                'device_name' => 'A laptop',
            ])->assertStatus(422);
        }

        self::assertSame($max, (int) $colleague->fresh()?->failed_login_count);
        self::assertTrue((bool) $colleague->fresh()?->isLocked());

        // And the right password does not get in while the lock holds — the account is refused
        // before any hash is compared, which is what stops a lockout being waited out by
        // guessing on.
        $this->postJson('/api/v1/auth/login', [
            'email' => $colleague->email,
            'password' => '1234',
            'device_name' => 'A laptop',
        ])
            ->assertStatus(423)
            ->assertJsonPath('error', 'account_locked');
    }

    /** The same lockout, reached through a username rather than an address. */
    #[Test]
    public function the_lockout_fires_for_an_account_that_signs_in_with_a_username(): void
    {
        $this->actingAs($this->owner())->postJson('/api/v1/admin/users', $this->payload())->assertCreated();

        $created = User::query()->where('username', 'colleague')->firstOrFail();

        // As above: the throttle and the lockout allow the same number of attempts, so the
        // limiter would answer the last of them first.
        $this->withoutMiddleware(ThrottleRequests::class);

        $max = (int) config('premier.login.max_attempts', 5);

        for ($attempt = 0; $attempt < $max; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'colleague',
                'password' => 'not-the-password',
                'device_name' => 'A laptop',
            ])->assertStatus(422);
        }

        self::assertSame($max, (int) $created->fresh()?->failed_login_count);
        self::assertTrue((bool) $created->fresh()?->isLocked());
    }

    /**
     * An unknown username is answered exactly as a wrong password is.
     *
     * `LoginEmailNormalisationTest` pins this for addresses. A username is a second thing that
     * can be guessed at, and a different answer for one that does not exist would make this
     * endpoint a way of asking which colleagues the owner has created.
     */
    #[Test]
    public function an_unknown_username_is_answered_exactly_as_a_wrong_password_is(): void
    {
        $this->actingAs($this->owner())->postJson('/api/v1/admin/users', $this->payload())->assertCreated();

        $wrongPassword = $this->postJson('/api/v1/auth/login', [
            'email' => 'colleague',
            'password' => 'not-the-password',
            'device_name' => 'A laptop',
        ]);

        $unknown = $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody-by-that-name',
            'password' => 'not-the-password',
            'device_name' => 'A laptop',
        ]);

        self::assertSame($wrongPassword->getStatusCode(), $unknown->getStatusCode());
        self::assertSame($wrongPassword->getContent(), $unknown->getContent());
    }
}
