<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CredentialCheck;
use App\Domain\Access\Reauthentication;
use App\Domain\Access\StrongReauthentication;
use App\Domain\Access\TwoFactor;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureStrongAuthentication;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Confirming, mid-session, that the person holding this token is still the account's owner.
 *
 * Asked for by `EnsureRecentAuthentication` before an administrative act. The password is
 * required; a second factor is required too where the account has one, because otherwise an
 * attacker with only the password would clear a gate the account's own second factor was
 * meant to guard.
 *
 * Nothing here issues or extends a token. A refusal leaves the session exactly as it was, so
 * a mistyped password costs a retry, not a sign-out.
 *
 * `strong` asks for the confirmation that letting somebody else into an account takes: the password
 * and a code from the authenticator, never a recovery code, good for one act.
 */
class ReauthenticationController extends Controller
{
    public function __construct(
        private readonly TwoFactor $twoFactor,
        private readonly AuditLogger $audit,
        private readonly CredentialCheck $credentials,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'password' => ['required', 'string'],
            'code' => ['nullable', 'string', 'max:16'],
            'recovery_code' => ['nullable', 'string', 'max:32'],
            'strong' => ['sometimes', 'boolean'],
        ]);

        $token = Reauthentication::tokenOf($user);
        $strong = $request->boolean('strong');

        // Said before the password is asked about: no answer to it would be enough.
        if ($strong && ! $user->hasTwoFactorEnabled()) {
            return EnsureStrongAuthentication::withoutASecondFactor();
        }

        /*
         * Through `CredentialCheck`, so the attempt is counted and the account locks after
         * five, as it would at the sign-in screen. The `auth.reauth_failed` row stays as well:
         * it is the one that says which gate was being cleared, and the permission centre's
         * own history reads it.
         */
        try {
            $this->credentials->verify($user, $data['password'], 'reauthentication', field: 'password');
        } catch (ValidationException $invalid) {
            $this->audit->log('auth.reauth_failed', $user, actor: $user, context: ['reason' => 'password']);

            throw $invalid;
        }

        if ($strong) {
            $this->verifyForOneAct($user, $data);
        } elseif ($user->hasTwoFactorEnabled()) {
            $this->verifySecondFactor($user, $data);
        }

        if ($token === null) {
            // Nothing to stamp: a session or transient caller holds no long-lived bearer
            // credential, so there is no window for it to sit inside. Answering plainly beats
            // reporting a confirmation that was never recorded anywhere.
            return response()->json([
                'confirmed' => true,
                'window_minutes' => Reauthentication::windowMinutes(),
                'confirmed_until' => null,
                'detail' => 'This session carries no bearer token, so no confirmation was stored.',
            ]);
        }

        $at = Reauthentication::stamp($token);

        $this->audit->log('auth.reauth_confirmed', $user, actor: $user, context: [
            'token_id' => $token->getKey(),
            'window_minutes' => Reauthentication::windowMinutes(),
        ]);

        return response()->json([
            'confirmed' => true,
            'window_minutes' => Reauthentication::windowMinutes(),
            'confirmed_until' => $at->addMinutes(Reauthentication::windowMinutes())->toIso8601String(),
            ...($strong ? ['strong' => true, 'strong_until' => StrongReauthentication::stamp($token)->toIso8601String()] : []),
        ]);
    }

    /**
     * A code from the authenticator, met for the first time.
     *
     * A recovery code is what is left when the telephone is gone. An administrator down to those is
     * the one who needs help, and lets nobody else in until they have set up a new second factor.
     *
     * @param  array<string, mixed>  $data
     */
    private function verifyForOneAct(User $user, array $data): void
    {
        if (blank($data['code'] ?? null)) {
            throw ValidationException::withMessages(filled($data['recovery_code'] ?? null)
                ? ['recovery_code' => [__('account_recovery.no_recovery_code_here')]]
                : ['code' => [__('auth.code_missing')]]);
        }

        $this->verifySecondFactor($user, ['code' => $data['code']]);

        if (! StrongReauthentication::isFirstUseOf($user, (string) $data['code'])) {
            $this->audit->log('auth.reauth_failed', $user, actor: $user, context: ['reason' => 'code_used_before']);

            throw ValidationException::withMessages(['code' => [__('account_recovery.code_used_before')]]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function verifySecondFactor(User $user, array $data): void
    {
        $recovery = $data['recovery_code'] ?? null;
        $code = $data['code'] ?? null;

        if (blank($recovery) && blank($code)) {
            throw ValidationException::withMessages([
                'code' => [__('auth.code_missing')],
            ]);
        }

        if (filled($recovery)) {
            if (! $this->twoFactor->consumeRecoveryCode($user, (string) $recovery)) {
                $this->audit->log('auth.reauth_failed', $user, actor: $user, context: ['reason' => 'recovery_code']);

                throw ValidationException::withMessages([
                    'recovery_code' => [__('auth.recovery_code_wrong')],
                ]);
            }

            $this->audit->log('auth.recovery_code_used', $user, actor: $user, context: [
                'remaining_codes' => $this->twoFactor->remainingRecoveryCodes($user),
                'purpose' => 'reauthentication',
            ]);

            return;
        }

        $secret = $user->two_factor_secret;

        if (! is_string($secret) || ! $this->twoFactor->verify($secret, (string) $code)) {
            $this->audit->log('auth.reauth_failed', $user, actor: $user, context: ['reason' => 'totp']);

            throw ValidationException::withMessages([
                'code' => [__('auth.code_wrong')],
            ]);
        }
    }
}
