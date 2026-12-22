<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks everything except the password-change endpoint while a forced change is pending,
 * so an administrator-set temporary password cannot be used to browse the data.
 */
class RequirePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->must_change_password) {
            if (! $request->routeIs('api.v1.auth.password.update', 'api.v1.auth.logout', 'api.v1.auth.me')) {
                return response()->json([
                    'message' => 'You must change your password before continuing.',
                    'message_ar' => 'غيّر كلمة المرور أولاً ثم تابع.',
                    'error' => 'password_change_required',
                ], 403);
            }
        }

        return $next($request);
    }
}
