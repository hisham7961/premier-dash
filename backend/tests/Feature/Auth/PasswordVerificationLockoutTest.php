<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Access\Permissions;
use App\Domain\Access\TwoFactor;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * A password check mid-session is an authentication attempt, and is treated as one.
 *
 * `LoginController` counts a wrong password, locks the account after five in fifteen minutes
 * and writes `auth.login_failed` for each. The three handlers that ask for the password again
 * *inside* a session — changing it, re-authenticating before an administrative act, and
 * turning two-factor off — were written as form validation instead: a wrong
 * `current_password` returned 422, incremented nothing, locked nothing and left no audit row.
 * Twelve consecutive wrong guesses to `PUT /auth/password` returned twelve 422s and left
 * `failed_login_count` at nought.
 *
 * That is post-compromise hardening rather than an entry point — it takes a stolen token or an
 * unattended session to reach any of these — but with one, the owner's password could be
 * ground down at the pace of `throttle:api` and the owner would find nothing afterwards to
 * tell them it had happened.
 *
 * What these tests pin:
 *
 *  1. the count rises on each wrong password, wherever it was typed;
 *  2. the fifth refuses with 423 and `account_locked`, not 422, and sets `locked_until`;
 *  3. a locked account is refused *before* the password is checked, so a lockout cannot be
 *     waited out by guessing;
 *  4. every failure writes an audit row naming the actor and where it happened;
 *  5. the right password still works, and clears the count as a sign-in does;
 *  6. turning two-factor off takes the second factor as well as the password.
 */
final class PasswordVerificationLockoutTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Correct-Horse-Battery-9!';

    private const WRONG = 'not-the-password-at-all';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->seedCompanies();
    }

    /** A signed-in reader whose password we know. */
    private function reader(): User
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW]);
        $user->forceFill(['password' => Hash::make(self::PASSWORD)])->save();

        return $user->refresh();
    }

    /** The audit rows written for one user, newest last. */
    private function auditActions(User $user): array
    {
        return AuditLog::query()
            ->where('user_id', $user->getKey())
            ->orderBy('id')
            ->pluck('action')
            ->all();
    }

    #[Test]
    public function a_wrong_current_password_is_counted_against_the_account(): void
    {
        $user = $this->reader();

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'current_password' => self::WRONG,
            'password' => 'A-Brand-New-Secret-77!',
            'password_confirmation' => 'A-Brand-New-Secret-77!',
        ])->assertStatus(422);

        self::assertSame(1, $user->refresh()->failed_login_count);
    }

    #[Test]
    public function the_fifth_wrong_current_password_locks_the_account(): void
    {
        $user = $this->reader();

        $statuses = [];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $statuses[] = $this->actingAs($user)->putJson('/api/v1/auth/password', [
                'current_password' => self::WRONG,
                'password' => 'A-Brand-New-Secret-77!',
                'password_confirmation' => 'A-Brand-New-Secret-77!',
            ])->getStatusCode();
        }

        self::assertSame([422, 422, 422, 422, 423], $statuses, 'the fifth must be refused, not merely rejected');

        $user->refresh();
        self::assertSame(5, $user->failed_login_count);
        self::assertNotNull($user->locked_until);
        self::assertTrue($user->isLocked());
    }

    #[Test]
    public function a_locked_account_is_refused_before_its_password_is_checked(): void
    {
        $user = $this->reader();
        $user->forceFill([
            'failed_login_count' => 5,
            'locked_until' => now()->addMinutes(15),
        ])->save();

        // The *correct* password: a lockout that the right password walks through is not a
        // lockout, and an attacker who has just found the password would walk through it.
        $this->actingAs($user->refresh())->putJson('/api/v1/auth/password', [
            'current_password' => self::PASSWORD,
            'password' => 'A-Brand-New-Secret-77!',
            'password_confirmation' => 'A-Brand-New-Secret-77!',
        ])
            ->assertStatus(423)
            ->assertJsonPath('error', 'account_locked');

        self::assertTrue(
            Hash::check(self::PASSWORD, $user->refresh()->password),
            'the password must not have been changed while the account was locked',
        );
    }

    #[Test]
    public function every_failure_writes_an_audit_row_naming_the_actor(): void
    {
        $user = $this->reader();

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->actingAs($user)->putJson('/api/v1/auth/password', [
                'current_password' => self::WRONG,
                'password' => 'A-Brand-New-Secret-77!',
                'password_confirmation' => 'A-Brand-New-Secret-77!',
            ]);
        }

        $actions = $this->auditActions($user);

        self::assertSame(
            ['auth.password_check_failed', 'auth.password_check_failed', 'auth.password_check_failed'],
            $actions,
            'three wrong passwords, three rows for the owner to find',
        );

        $row = AuditLog::query()->where('user_id', $user->getKey())->latest('id')->firstOrFail();
        self::assertSame($user->getKey(), $row->user_id);
        self::assertSame('password_change', $row->context['purpose'] ?? null);
        self::assertSame(3, $row->context['attempts'] ?? null);
    }

    #[Test]
    public function the_right_password_still_works_and_clears_the_count(): void
    {
        $user = $this->reader();

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'current_password' => self::WRONG,
            'password' => 'A-Brand-New-Secret-77!',
            'password_confirmation' => 'A-Brand-New-Secret-77!',
        ])->assertStatus(422);

        self::assertSame(1, $user->refresh()->failed_login_count);

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'current_password' => self::PASSWORD,
            'password' => 'A-Brand-New-Secret-77!',
            'password_confirmation' => 'A-Brand-New-Secret-77!',
        ])->assertOk();

        $user->refresh();
        self::assertSame(0, $user->failed_login_count, 'a correct password clears the streak, as a sign-in does');
        self::assertNull($user->locked_until);
        self::assertTrue(Hash::check('A-Brand-New-Secret-77!', $user->password));
    }

    #[Test]
    public function reauthentication_counts_a_wrong_password_too(): void
    {
        $user = $this->reader();

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->actingAs($user)
                ->postJson('/api/v1/auth/reauthenticate', ['password' => self::WRONG])
                ->assertStatus(422);
        }

        self::assertSame(4, $user->refresh()->failed_login_count);

        $this->actingAs($user)
            ->postJson('/api/v1/auth/reauthenticate', ['password' => self::WRONG])
            ->assertStatus(423);

        self::assertTrue($user->refresh()->isLocked());
    }

    #[Test]
    public function turning_two_factor_off_counts_a_wrong_password_too(): void
    {
        $user = $this->reader();
        $secret = app(TwoFactor::class)->generateSecret();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ])->save();

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->actingAs($user->refresh())
                ->deleteJson('/api/v1/auth/two-factor', ['current_password' => self::WRONG])
                ->assertStatus(422);
        }

        self::assertSame(4, $user->refresh()->failed_login_count);

        $this->actingAs($user->refresh())
            ->deleteJson('/api/v1/auth/two-factor', ['current_password' => self::WRONG])
            ->assertStatus(423);

        self::assertNotNull($user->refresh()->two_factor_confirmed_at, 'two-factor must still be on');
    }

    #[Test]
    public function turning_two_factor_off_takes_the_second_factor_as_well_as_the_password(): void
    {
        $user = $this->reader();
        $secret = app(TwoFactor::class)->generateSecret();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ])->save();

        /*
         * The password alone used to be enough. An attacker who had ground the password out of
         * the unthrottled handler above could then strip the account's own second factor off
         * with it, which is the one thing the second factor exists to prevent.
         */
        $this->actingAs($user->refresh())
            ->deleteJson('/api/v1/auth/two-factor', ['current_password' => self::PASSWORD])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        self::assertNotNull($user->refresh()->two_factor_confirmed_at);
        self::assertSame(0, $user->failed_login_count, 'a correct password is not a failed attempt');

        $code = app(Google2FA::class)->getCurrentOtp($secret);

        $this->actingAs($user->refresh())
            ->deleteJson('/api/v1/auth/two-factor', [
                'current_password' => self::PASSWORD,
                'code' => $code,
            ])
            ->assertOk();

        self::assertNull($user->refresh()->two_factor_confirmed_at);
    }
}
