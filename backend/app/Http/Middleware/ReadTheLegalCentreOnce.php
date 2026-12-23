<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Legal\ReadOnce;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A request that only reads is told the law of a place, and whose books an entity has, from one reading.
 *
 * One that changes something goes past: it may write a rule and ask about it in the same breath.
 */
final class ReadTheLegalCentreOnce
{
    public function handle(Request $request, Closure $next): Response
    {
        return $request->isMethodSafe()
            ? ReadOnce::during(static fn (): Response => $next($request))
            : $next($request);
    }
}
