<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LoginChallenge;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Password sign-in.
 *
 * On success this returns either an API token or, when the account has two-factor
 * authentication confirmed, a short-lived challenge handle that must be exchanged for a
 * token by TwoFactorChallengeController.
 *
 * The failure response is identical for an unknown email and a wrong password, so the
 * endpoint cannot be used to enumerate which addresses have accounts.
 */
class LoginController extends Controller
{
    public function __construct(
        private readonly LoginChallenge $challenge,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
            'device_name' => ['required', 'string', 'max:120'],
        ]);

        /** @var User|null $user */
        $user = User::query()->where('email', $data['email'])->first();

        if ($user === null || ! Hash::check($data['password'], $user->password)) {
            if ($user !== null) {
                $user->registerFailedLogin();
                $this->audit->log('auth.login_failed', $user, context: [
                    'reason' => 'bad_password',
                    'attempts' => $user->failed_login_count,
                ], actor: $user);
            } else {
                // Logged without the address, so the audit trail does not become a list of
                // guessed email addresses.
                $this->audit->log('auth.login_failed', context: ['reason' => 'unknown_account']);
            }

            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        // Checked after the password, not before: answering differently to a deactivated
        // account than to a wrong password would turn this endpoint into a way to ask which
        // addresses have accounts here. Someone who already knows the password learns only
        // what they are entitled to learn — that their access was withdrawn.
        if (! $user->is_active) {
            $this->audit->log('auth.login_refused', $user, actor: $user, context: [
                'reason' => 'account_disabled',
            ]);

            throw ValidationException::withMessages([
                'email' => [__('auth.disabled')],
            ]);
        }

        if ($user->isLocked()) {
            $this->audit->log('auth.locked_out', $user, actor: $user, context: [
                'locked_until' => $user->locked_until?->toIso8601String(),
            ]);

            return response()->json([
                'message' => __('auth.throttle', ['seconds' => (int) CarbonImmutable::now()->diffInSeconds($user->locked_until, true)]),
                'error' => 'account_locked',
                'locked_until' => $user->locked_until?->toIso8601String(),
            ], 423);
        }

        if ($user->hasTwoFactorEnabled()) {
            $issued = $this->challenge->issue($user, $data['device_name'], $request->ip());

            return response()->json([
                'two_factor_required' => true,
                'challenge_token' => $issued['token'],
                'expires_in' => $issued['expires_in'],
                'recovery_available' => true,
            ]);
        }

        return $this->issueToken($user, $data['device_name'], $request);
    }

    /**
     * Mint the API token and return the signed-in user.
     *
     * Abilities are the user's own permission keys, so a stolen token cannot be used for
     * anything its owner could not do, and a permission revoked on the role applies on the
     * next request — abilities are a ceiling, not the authority itself.
     */
    public function issueToken(User $user, string $deviceName, Request $request): JsonResponse
    {
        $user->registerSuccessfulLogin($request->ip());

        $expiresAt = CarbonImmutable::now()->addMinutes((int) config('premier.token_ttl_minutes', 10080));

        $token = $user->createToken(
            mb_substr($deviceName, 0, 120),
            $user->permissionKeys() ?: ['*'],
            $expiresAt,
        );

        $this->audit->log('auth.login', $user, actor: $user, context: [
            'device_name' => $deviceName,
            'token_id' => $token->accessToken->getKey(),
        ]);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => new UserResource($user->load(['role', 'companies'])),
        ]);
    }
}
