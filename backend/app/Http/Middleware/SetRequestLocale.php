<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chooses the locale and timezone for the request.
 *
 * Order of preference: an explicit ?locale= or Accept-Language on the request, then the
 * signed-in user's saved preference, then the application default (Arabic). Only locales
 * the platform actually ships are honoured, so a crafted header cannot select an
 * untranslated locale.
 *
 * The timezone is set for formatting only. Timestamps are stored in UTC throughout.
 */
class SetRequestLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = (array) config('premier.supported_locales', ['ar', 'en']);
        $user = $request->user();

        $requested = $request->query('locale')
            ?? $request->header('X-Locale')
            ?? ($user instanceof User ? $user->locale : null)
            ?? $request->getPreferredLanguage($supported);

        $locale = in_array($requested, $supported, true)
            ? (string) $requested
            : (string) config('app.locale', 'ar');

        app()->setLocale($locale);

        $timezone = $user instanceof User
            ? $user->effectiveTimezone()
            : (string) config('premier.business_timezone', 'Asia/Kuwait');

        config(['app.display_timezone' => $timezone]);

        $response = $next($request);

        $response->headers->set('Content-Language', $locale);

        return $response;
    }
}
