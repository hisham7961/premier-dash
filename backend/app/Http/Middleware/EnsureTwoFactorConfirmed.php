<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\TwoFactorPolicy;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires two-factor authentication on the routes that change who can see what — when, and
 * only when, this installation says a second factor is required at all.
 *
 * A password alone is enough to read the dashboard; it is not enough to install an Odoo
 * key, change someone's permissions or read the audit log. Those routes therefore cost
 * `reauth` — the password, typed again, inside a short window — and that has not changed.
 *
 * What has changed is the second factor. This middleware refused those routes outright to any
 * account without a confirmed second factor, which made enrolment compulsory for whoever
 * administers the dashboard: the owner could not add a colleague without first enrolling, and
 * could not un-enrol afterwards without losing the screen. Note ٤ of
 * `docs/feature-requests/OWNER_NOTES.md` is explicit that two-factor is not to be a condition
 * on every user, the owner included, so the requirement is now
 * {@see TwoFactorPolicy::requiredForAdministration()} — a stored setting, shipped off.
 *
 * The middleware stays declared on the same routes. Which acts are sensitive has not changed,
 * and leaving it in place is what lets the owner put the requirement back with one setting
 * rather than a change to the routes file.
 */
class EnsureTwoFactorConfirmed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401, 'Authentication required.');
        }

        if (TwoFactorPolicy::requiredForAdministration() && ! $user->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => 'Two-factor authentication is required for this action.',
                'message_ar' => 'يحتاج هذا الإجراء إلى تفعيل التحقق بخطوتين.',
                'error' => 'two_factor_required',
                'setup_url' => '/settings/security',
            ], 403);
        }

        return $next($request);
    }
}
