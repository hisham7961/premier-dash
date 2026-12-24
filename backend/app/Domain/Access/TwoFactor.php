<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Support\Reading\Folded;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Time-based one-time passwords and recovery codes.
 *
 * The secret is stored encrypted (User casts it), and recovery codes are stored hashed, so
 * a database copy alone does not let an attacker generate valid codes or read the codes the
 * owner wrote down.
 */
class TwoFactor
{
    private const RECOVERY_CODE_COUNT = 8;

    /** How many 30-second steps either side of now are accepted, for clock drift. */
    private const WINDOW = 1;

    public function __construct(private readonly Google2FA $google2fa) {}

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /**
     * The otpauth:// URI an authenticator app scans.
     *
     * The label carries the application name and the account's sign-in identifier so the owner
     * can tell which entry is which when they run more than one.
     *
     * `signInLabel()` and not `email`: the address is nullable since the owner began creating
     * accounts by hand, and an account with a username and no address would have been offered
     * to the authenticator under an empty label — indistinguishable from every other entry in
     * the app, and unrecoverable once scanned.
     */
    public function provisioningUri(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl(
            (string) config('app.name', 'Premier Dashboard'),
            $user->signInLabel(),
            $secret,
        );
    }

    public function verify(string $secret, string $code): bool
    {
        $code = self::digitsOf($code);

        if ($secret === '' || ! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        return (bool) $this->google2fa->verifyKey($secret, $code, self::WINDOW);
    }

    /** A code as it was typed or pasted, in the digits of either keyboard. */
    public static function digitsOf(string $typed): string
    {
        return preg_replace('/\s+/', '', Folded::text($typed)) ?? '';
    }

    /**
     * Fresh recovery codes. Returns the plain codes once — they are never readable again.
     *
     * @return array{plain: list<string>, hashed: list<string>}
     */
    public function generateRecoveryCodes(): array
    {
        $plain = [];
        $hashed = [];

        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $code = strtoupper(Str::random(5).'-'.Str::random(5));
            $plain[] = $code;
            $hashed[] = Hash::make($code);
        }

        return ['plain' => $plain, 'hashed' => $hashed];
    }

    /**
     * Consume a recovery code. Returns true and removes the code when it matches, so each
     * code works exactly once.
     *
     * It is looked for in the list the caller read, which takes as long as it takes, and taken out of the
     * one that is stored, with the account held. So of two requests with one code the first has it, and
     * neither puts back a code the other used.
     */
    public function consumeRecoveryCode(User $user, string $candidate): bool
    {
        $candidate = strtoupper(trim(Folded::text($candidate)));

        foreach ((array) ($user->two_factor_recovery_codes ?? []) as $hash) {
            if (is_string($hash) && Hash::check($candidate, $hash)) {
                return $this->takeOut($user, $hash);
            }
        }

        return false;
    }

    private function takeOut(User $user, string $hash): bool
    {
        return DB::transaction(function () use ($user, $hash): bool {
            $held = User::query()->lockForUpdate()->find($user->getKey());
            $stored = (array) ($held?->two_factor_recovery_codes ?? []);
            $left = array_values(array_diff($stored, [$hash]));

            if (count($left) === count($stored)) {
                return false;
            }

            $held->forceFill(['two_factor_recovery_codes' => $left])->save();

            // The caller says how many are left from the account it has in its hands, and may save it again.
            $user->forceFill(['two_factor_recovery_codes' => $left])->syncOriginalAttribute('two_factor_recovery_codes');

            return true;
        });
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count((array) ($user->two_factor_recovery_codes ?? []));
    }

    /**
     * Enable two-factor for a user, pending confirmation.
     *
     * The secret is stored but two_factor_confirmed_at stays null, so the account is not
     * locked out if the owner loses the authenticator before proving a code works.
     *
     * @return array{secret: string, uri: string}
     */
    public function beginEnrolment(User $user): array
    {
        $secret = $this->generateSecret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
        ])->save();

        return ['secret' => $secret, 'uri' => $this->provisioningUri($user, $secret)];
    }

    /**
     * Confirm enrolment with a working code and issue recovery codes.
     *
     * @return list<string>|null the plain recovery codes, or null when the code is wrong
     */
    public function confirmEnrolment(User $user, string $code): ?array
    {
        $secret = $user->two_factor_secret;

        if (! is_string($secret) || $secret === '' || ! $this->verify($secret, $code)) {
            return null;
        }

        $codes = $this->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_confirmed_at' => CarbonImmutable::now(),
            'two_factor_recovery_codes' => $codes['hashed'],
        ])->save();

        return $codes['plain'];
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }
}
