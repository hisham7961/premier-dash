<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\Reauthentication;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires the password again before an act that changes who can see what.
 *
 * `two_factor` on these same routes asks whether the account has a second factor at all. It
 * does not ask whether anybody used it lately, so a token lifted off a laptop still carried
 * full administrative authority for the rest of its week. This asks the narrower question:
 * has this token, on this device, proved itself inside the window.
 *
 * The refusal is a 403 carrying `reauth_required` and the window, which is what the web
 * client needs to raise its password prompt and retry the request. It is deliberately not a
 * 401: the token is valid, and a client that treats it as a sign-out would throw the
 * administrator back to the login screen for want of a password it was about to ask for.
 */
class EnsureRecentAuthentication
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401, 'Authentication required.');
        }

        if (Reauthentication::isFresh(Reauthentication::tokenOf($user))) {
            return $next($request);
        }

        return self::refusal();
    }

    /** The answer a client raises its password prompt from, for a check made further in than a route. */
    public static function refusal(): JsonResponse
    {
        return response()->json([
            'error' => 'reauth_required',
            'message' => 'Please confirm your password to continue.',
            'window_minutes' => Reauthentication::windowMinutes(),
            'confirm_url' => '/api/v1/auth/reauthenticate',
        ], 403);
    }
}
