<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An address that names a record by a number larger than any the database can hold names nothing. It is answered as
 * every record that is not there, before anything is looked up by it.
 */
final class NumbersARecordCanHave
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        foreach ($request->route()?->originalParameters() ?? [] as $given) {
            abort_if(is_string($given) && ctype_digit($given) && (string) (int) $given !== (ltrim($given, '0') ?: '0'), 404);
        }

        return $next($request);
    }
}
