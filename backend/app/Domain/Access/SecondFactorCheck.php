<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * A code of somebody's second factor, taken as an attempt to be them.
 *
 * Every door that asks for one asks here: signing in, confirming in a session, changing the second factor
 * itself, and stopping a recovery. So all of them count alike. A wrong one counts as a wrong password
 * does and locks the account after as many, and a right one is good once, wherever it was typed.
 */
final class SecondFactorCheck
{
    /** The code from the authenticator was wrong. */
    public const TOTP = 'totp';

    public const RECOVERY_CODE = 'recovery_code';

    /** It was right, and has been used. */
    public const USED_BEFORE = 'code_used_before';

    /** Longer than a code is accepted for, on either side of its half minute. */
    private const A_CODE_LIVES_SECONDS = 120;

    private const SENTENCES = [
        self::TOTP => ['code', 'auth.code_wrong'],
        self::RECOVERY_CODE => ['recovery_code', 'auth.recovery_code_wrong'],
        self::USED_BEFORE => ['code', 'auth.code_used_before'],
    ];

    public function __construct(
        private readonly TwoFactor $twoFactor,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Why it was not taken, or null where it was, and is used up by that.
     *
     * @param  string  $purpose  the door it was given at, for the trail
     */
    public function whyNot(User $user, ?string $code, ?string $recoveryCode, string $purpose): ?string
    {
        $wrong = match (true) {
            filled($recoveryCode) => $this->twoFactor->consumeRecoveryCode($user, (string) $recoveryCode) ? null : self::RECOVERY_CODE,
            ! $this->twoFactor->verify((string) $user->two_factor_secret, (string) $code) => self::TOTP,
            ! self::isFirstUseOf($user, (string) $code) => self::USED_BEFORE,
            default => null,
        };

        if ($wrong !== null) {
            // Whoever types one that was right a moment ago is not guessing.
            if ($wrong !== self::USED_BEFORE) {
                $user->registerFailedLogin();
            }

            $this->audit->log('auth.2fa_failed', $user, actor: $user, context: [
                'purpose' => $purpose,
                'reason' => $wrong,
                'attempts' => $user->failed_login_count,
            ]);
        } elseif (filled($recoveryCode)) {
            $this->audit->log('auth.recovery_code_used', $user, actor: $user, context: [
                'purpose' => $purpose,
                'remaining_codes' => $this->twoFactor->remainingRecoveryCodes($user),
            ]);
        }

        return $wrong;
    }

    /** @return array<string, list<string>> under the name of the box it belongs to */
    public static function sentence(string $wrong): array
    {
        [$field, $words] = self::SENTENCES[$wrong];

        return [$field => [(string) __($words)]];
    }

    /**
     * Whether this code is met for the first time.
     *
     * A code is accepted for a minute and a half, which is long enough to be read over a shoulder and
     * typed a second time.
     */
    private static function isFirstUseOf(User $user, string $code): bool
    {
        $digits = (string) preg_replace('/\D+/', '', $code);

        return Cache::add('second-factor-code:'.$user->getKey().':'.hash('sha256', $digits), true, self::A_CODE_LIVES_SECONDS);
    }
}
