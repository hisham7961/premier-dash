<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\Reauthentication;
use App\Domain\Access\StrongReauthentication;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires the password and a code from the authenticator, both given within the last five minutes and
 * used for nothing else since.
 *
 * On the acts that let somebody else into an account. `reauth` on the rest asks for a second factor
 * only of whoever has one, and `two_factor` only where the owner turned it on. Neither is enough here,
 * and no setting takes this one off.
 *
 * It looks, and the act uses the confirmation up when it is carried out, so that a form with something
 * missing in it does not cost another code.
 */
final class EnsureStrongAuthentication
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401, 'Authentication required.');
        }

        if (! $user->hasTwoFactorEnabled()) {
            return self::withoutASecondFactor();
        }

        return StrongReauthentication::isFresh(Reauthentication::tokenOf($user)) ? $next($request) : self::confirmFirst();
    }

    public static function withoutASecondFactor(): JsonResponse
    {
        return response()->json([
            'error' => 'two_factor_required',
            'message' => __('account_recovery.set_up_yours_first', locale: 'en'),
            'message_ar' => __('account_recovery.set_up_yours_first', locale: 'ar'),
            'setup_url' => '/settings/security',
        ], 403);
    }

    public static function confirmFirst(): JsonResponse
    {
        return response()->json([
            'error' => 'reauth_required',
            'strong' => true,
            'message' => __('account_recovery.confirm_first', locale: 'en'),
            'message_ar' => __('account_recovery.confirm_first', locale: 'ar'),
            'window_minutes' => StrongReauthentication::MINUTES,
            'confirm_url' => '/api/v1/auth/reauthenticate',
        ], 403);
    }
}
