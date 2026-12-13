<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires two-factor authentication on the routes that change who can see what.
 *
 * A password alone is enough to read the dashboard; it is not enough to install an Odoo
 * key, change someone's permissions or read the audit log.
 */
class EnsureTwoFactorConfirmed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401, 'Authentication required.');
        }

        if (! $user->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => 'Two-factor authentication is required for this action.',
                'error' => 'two_factor_required',
                'setup_url' => '/settings/security',
            ], 403);
        }

        return $next($request);
    }
}
