<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;
use Carbon\CarbonImmutable;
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
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        return (bool) $this->google2fa->verifyKey($secret, $code, self::WINDOW);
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
     */
    public function consumeRecoveryCode(User $user, string $candidate): bool
    {
        $candidate = strtoupper(trim($candidate));
        $codes = (array) ($user->two_factor_recovery_codes ?? []);

        foreach ($codes as $index => $hash) {
            if (! is_string($hash) || ! Hash::check($candidate, $hash)) {
                continue;
            }

            unset($codes[$index]);
            $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

            return true;
        }

        return false;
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
