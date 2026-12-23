<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CredentialCheck;
use App\Domain\Access\PasswordPolicy;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Changing your own password.
 *
 * A successful change revokes every other token for the account: if the old password was
 * compromised, the sessions it opened go with it. The current session stays signed in.
 *
 * The current password is verified through `CredentialCheck`, which treats it as the
 * authentication attempt it is — counted, locked after five, and audited. Before that it was a
 * validation rule, so an attacker holding a stolen token could work through the owner's
 * password here at the pace of `throttle:api` and leave nothing behind.
 */
class PasswordController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CredentialCheck $credentials,
    ) {}

    public function update(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $policy = PasswordPolicy::for($user);

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            // The policy, read from the one place that holds it, so this flow and the
            // administrator's create-user flow cannot disagree about what is acceptable. The
            // rules were written out here as `Password::min(14)->letters()->mixedCase()
            // ->numbers()->symbols()`, and in three other files besides, which is how a policy
            // becomes four policies. {@see PasswordPolicy} for what ships and why.
            'password' => ['required', 'confirmed', ...$policy->rules()],
        ]);

        $this->credentials->verify($user, $data['current_password'], 'password_change');

        if (Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'password' => [__('auth.password_same')],
            ]);
        }

        $current = $user->currentAccessToken();
        $currentId = $current instanceof PersonalAccessToken ? $current->getKey() : null;

        $user->forceFill([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();

        $revoked = $user->tokens()->when($currentId !== null, fn ($q) => $q->whereKeyNot($currentId))->count();
        $user->tokens()->when($currentId !== null, fn ($q) => $q->whereKeyNot($currentId))->delete();

        $this->audit->log('auth.password_changed', $user, actor: $user, context: ['other_sessions_revoked' => $revoked]);

        return response()->json([
            'message' => 'Password changed.',
            'message_ar' => 'تغيّرت كلمة المرور.',
            'other_sessions_revoked' => $revoked,
        ]);
    }
}
