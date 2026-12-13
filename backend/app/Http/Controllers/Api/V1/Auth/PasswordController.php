<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Changing your own password.
 *
 * A successful change revokes every other token for the account: if the old password was
 * compromised, the sessions it opened go with it. The current session stays signed in.
 */
class PasswordController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function update(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            // Not ->uncompromised(): that calls an external breach API this deployment does
            // not reach, and it passes silently when unreachable. Strength is checked here.
            'password' => ['required', 'confirmed', Password::min(14)->letters()->mixedCase()->numbers()->symbols()],
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['That password is not correct.'],
            ]);
        }

        if (Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'password' => ['Choose a password you have not used here before.'],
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
            'other_sessions_revoked' => $revoked,
        ]);
    }
}
