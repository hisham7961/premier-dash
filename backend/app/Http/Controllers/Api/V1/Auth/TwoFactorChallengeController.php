<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LoginChallenge;
use App\Domain\Access\TwoFactor;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Exchanges a login challenge plus a 2FA code (or a recovery code) for an API token.
 */
class TwoFactorChallengeController extends Controller
{
    public function __construct(
        private readonly LoginChallenge $challenge,
        private readonly TwoFactor $twoFactor,
        private readonly AuditLogger $audit,
        private readonly LoginController $login,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge_token' => ['required', 'string', 'size:64'],
            'code' => ['required_without:recovery_code', 'nullable', 'string', 'max:16'],
            'recovery_code' => ['required_without:code', 'nullable', 'string', 'max:32'],
        ]);

        $state = $this->challenge->peek($data['challenge_token']);

        if ($state === null) {
            throw ValidationException::withMessages([
                'challenge_token' => [__('auth.attempt_expired')],
            ]);
        }

        /** @var User|null $user */
        $user = User::query()->find($state['user_id']);

        // One that was being recovered in the meantime is turned away before its code is looked at, so
        // that no recovery code is spent on a door that stays shut.
        if ($user === null || ! $user->hasTwoFactorEnabled() || $user->recovering_since !== null) {
            $this->challenge->consume($data['challenge_token']);

            throw ValidationException::withMessages([
                'challenge_token' => [__('auth.attempt_over')],
            ]);
        }

        // Which method was ATTEMPTED, so a failure is logged as what it was.
        $method = filled($data['recovery_code'] ?? null) ? 'recovery_code' : 'totp';

        if ($method === 'recovery_code') {
            $verified = $this->twoFactor->consumeRecoveryCode($user, (string) $data['recovery_code']);
        } else {
            $secret = $user->two_factor_secret;
            $verified = is_string($secret) && $this->twoFactor->verify($secret, (string) $data['code']);
        }

        $usedRecoveryCode = $verified && $method === 'recovery_code';

        if (! $verified) {
            $attempts = $this->challenge->registerFailure($data['challenge_token']);

            $this->audit->log('auth.2fa_failed', $user, actor: $user, context: [
                'attempts' => $attempts,
                'method' => $method,
            ]);

            throw ValidationException::withMessages([
                $method === 'recovery_code' ? 'recovery_code' : 'code' => [$attempts >= 5
                    ? __('auth.too_many_codes')
                    : __('auth.code_wrong')],
            ]);
        }

        $this->challenge->consume($data['challenge_token']);

        if ($usedRecoveryCode) {
            $remaining = $this->twoFactor->remainingRecoveryCodes($user);

            $this->audit->log('auth.recovery_code_used', $user, actor: $user, context: [
                'remaining_codes' => $remaining,
            ]);
        }

        $response = $this->login->issueToken($user, $state['device_name'], $request);

        if ($usedRecoveryCode && $response->isSuccessful()) {
            $payload = $response->getData(true);
            $payload['recovery_code_used'] = true;
            $payload['recovery_codes_remaining'] = $this->twoFactor->remainingRecoveryCodes($user);
            $response->setData($payload);
        }

        return $response;
    }
}
