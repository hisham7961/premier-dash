<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route-level permission check.
 *
 * Usage: ->middleware('permission:finance.view_profit'), or several keys separated by a
 * pipe when any one of them is enough.
 *
 * This is a gate, not the whole story: an endpoint that returns a sensitive figure also
 * checks the permission where the figure is assembled, so a route added without a
 * middleware line cannot leak it.
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401, 'Authentication required.');
        }

        foreach (explode('|', $permissions) as $permission) {
            if ($user->hasPermission(trim($permission))) {
                return $next($request);
            }
        }

        abort(403, 'You do not have permission to view this.');
    }
}
