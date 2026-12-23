<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Checking a signed-in person's own password, and their second factor where the act takes it too.
 *
 * `LoginController` has always treated a wrong password as what it is: it counts the attempt,
 * locks the account after `premier.login.max_attempts` of them and writes an audit row for
 * each. The handlers that ask for the password again *inside* a session — changing it,
 * re-authenticating before an administrative act, turning two-factor off — were written as
 * form validation instead, so a wrong `current_password` returned 422 and nothing else
 * happened: no counter, no lockout, no audit row. Twelve consecutive wrong guesses against
 * `PUT /auth/password` left `failed_login_count` at nought and the audit table unchanged.
 *
 * That is post-compromise hardening rather than a way in — reaching any of these needs a
 * stolen token or an unattended session — but with one, the owner's own password could be
 * ground out at the pace of `throttle:api`, the second factor stripped off with it, and
 * nothing left behind for the owner to find. ASVS 2.2.1 and 7.2.2.
 *
 * So the check lives here, in one place, and every in-session verification goes through it.
 * The sign-in path keeps its own copy of the sequence because it has a different shape — it
 * answers identically for an unknown address, and it must not say whether an account exists —
 * but the counter, the lockout and the audit trail are the same mechanism, on the same
 * columns, with the same configured thresholds.
 */
class CredentialCheck
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SecondFactorCheck $codes,
    ) {}

    /**
     * Verify this person's password, as an authentication attempt.
     *
     * Refuses a locked account before any hash is checked, so a lockout cannot be waited out
     * by guessing, and so that an attacker who has just found the password still meets it.
     *
     * @param  string  $purpose  what was being attempted, for the audit row: `password_change`,
     *                           `reauthentication`, `two_factor_enable`, `recovery_codes`,
     *                           `two_factor_disable`
     * @param  string  $field  the request field to attach a 422 to
     *
     * @throws HttpResponseException 423, when the account is locked
     * @throws ValidationException 422, when the password is simply wrong
     */
    public function verify(
        User $user,
        string $candidate,
        string $purpose,
        string $field = 'current_password',
        ?string $message = null,
    ): void {
        $this->assertNotLocked($user, $purpose);

        if (! Hash::check($candidate, $user->password)) {
            $user->registerFailedLogin();

            $this->audit->log('auth.password_check_failed', $user, actor: $user, context: [
                'purpose' => $purpose,
                'attempts' => $user->failed_login_count,
            ]);

            // Locked by this very attempt. Saying "that password is not correct" here would
            // invite the next guess and hide the lockout until it was met blind.
            if ($user->isLocked()) {
                $this->refuse($user, $purpose);
            }

            throw ValidationException::withMessages([$field => [$message ?? __('auth.password_wrong')]]);
        }

        // With a second factor the streak may be one of wrong codes, and only a right one ends it.
        if (! $user->hasTwoFactorEnabled()) {
            $this->endTheStreak($user);
        }
    }

    /**
     * Verify this person's second factor, after their password.
     *
     * A code from the authenticator or one of the recovery codes, as the sign-in takes them: somebody who
     * lost the device has to be able to replace it with the codes they were given for that.
     *
     * @throws HttpResponseException 423, when this attempt locked the account
     * @throws ValidationException 422, when it is missing or wrong
     */
    public function verifySecondFactor(User $user, ?string $code, ?string $recoveryCode, string $purpose): void
    {
        if (blank($code) && blank($recoveryCode)) {
            throw ValidationException::withMessages(['code' => [__('auth.code_missing')]]);
        }

        $wrong = $this->codes->whyNot($user, $code, $recoveryCode, $purpose);

        if ($wrong === null) {
            $this->endTheStreak($user);

            return;
        }

        if ($user->isLocked()) {
            $this->refuse($user, $purpose);
        }

        throw ValidationException::withMessages(SecondFactorCheck::sentence($wrong));
    }

    /**
     * What was right ends the streak, exactly as a successful sign-in does
     * (`registerSuccessfulLogin`). Not that method, though: this is not a sign-in, and
     * stamping `last_login_at` from a password change would misdate the account's last
     * sign-in on the administration screens that read it.
     */
    private function endTheStreak(User $user): void
    {
        if ($user->failed_login_count !== 0 || $user->locked_until !== null) {
            $user->forceFill(['failed_login_count' => 0, 'locked_until' => null])->save();
        }
    }

    /**
     * Refuse outright while the account is locked. Signing in asks it too, once the password was right.
     *
     * @throws HttpResponseException 423
     */
    public function assertNotLocked(User $user, string $purpose): void
    {
        if (! $user->isLocked()) {
            return;
        }

        $this->refuse($user, $purpose);
    }

    /**
     * One 423 for every door, so a client that understands `account_locked` at one understands it at all.
     *
     * @throws HttpResponseException
     */
    private function refuse(User $user, string $purpose): never
    {
        $this->audit->log('auth.locked_out', $user, actor: $user, context: [
            'purpose' => $purpose,
            'locked_until' => $user->locked_until?->toIso8601String(),
        ]);

        $left = ['seconds' => (int) CarbonImmutable::now()->diffInSeconds($user->locked_until, true)];

        throw new HttpResponseException(response()->json([
            'message' => __('auth.throttle', $left),
            'message_ar' => __('auth.throttle', $left, 'ar'),
            'error' => 'account_locked',
            'locked_until' => $user->locked_until?->toIso8601String(),
        ], 423));
    }
}
