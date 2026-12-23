<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\CredentialCheck;
use App\Domain\Access\LoginChallenge;
use App\Domain\Access\SecondFactorCheck;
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
    private const PURPOSE = 'sign_in';

    public function __construct(
        private readonly LoginChallenge $challenge,
        private readonly SecondFactorCheck $codes,
        private readonly CredentialCheck $credentials,
        private readonly TwoFactor $twoFactor,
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

        // Before the code is looked at, or an attempt begun a moment before the account locked would go on.
        $this->credentials->assertNotLocked($user, self::PURPOSE);

        $wrong = $this->codes->whyNot($user, $data['code'] ?? null, $data['recovery_code'] ?? null, self::PURPOSE);

        if ($wrong !== null) {
            $attempts = $this->challenge->registerFailure($data['challenge_token']);

            // Locked by this very attempt, which says for how long.
            $this->credentials->assertNotLocked($user, self::PURPOSE);

            throw ValidationException::withMessages($attempts >= LoginChallenge::MOST_TRIES
                ? [array_key_first(SecondFactorCheck::sentence($wrong)) => [__('auth.too_many_codes')]]
                : SecondFactorCheck::sentence($wrong));
        }

        $this->challenge->consume($data['challenge_token']);

        $response = $this->login->issueToken($user, $state['device_name'], $request);

        if (filled($data['recovery_code'] ?? null) && $response->isSuccessful()) {
            $payload = $response->getData(true);
            $payload['recovery_code_used'] = true;
            $payload['recovery_codes_remaining'] = $this->twoFactor->remainingRecoveryCodes($user);
            $response->setData($payload);
        }

        return $response;
    }
}
