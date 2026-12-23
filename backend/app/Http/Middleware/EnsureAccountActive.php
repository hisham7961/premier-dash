<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Support\RecoveryView;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A deactivated account cannot use a token it already holds.
 *
 * Deactivation revokes the account's tokens at the moment it happens, and that is almost
 * enough. What it cannot catch is a token minted a moment earlier by a request already in
 * flight, or one issued by a second admin session between the read and the write. Checking
 * on every request closes that window and makes the control hold even if a future code path
 * forgets to revoke.
 *
 * It answers 401 rather than 403 because the session is what is no longer valid, and the
 * client's existing handling for 401 — clear the token, return to sign-in — is exactly the
 * right behaviour. The distinct `error` code lets a client say why rather than implying the
 * password was wrong.
 *
 * An account that is being recovered is the same case: opening the recovery ended every session, and
 * none answers until it is over.
 */
final class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active) {
            // Belt to the brace: the account should have no live tokens at all, so if one
            // reached here it outlived its revocation. Take it out of circulation.
            $request->user()->currentAccessToken()?->delete();

            return response()->json([
                'error' => 'account_disabled',
                'message' => 'This account has been deactivated.',
                'message_ar' => 'أُوقف هذا الحساب.',
            ], 401);
        }

        if ($user !== null && $user->recovering_since !== null) {
            $user->currentAccessToken()?->delete();

            return RecoveryView::accountIsShut(401);
        }

        return $next($request);
    }
}
