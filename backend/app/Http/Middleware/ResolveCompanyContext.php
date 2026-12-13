<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\CompanyContext;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the company scope once per request.
 *
 * `?companies=1,3` narrows the scope; it can never widen it, because CompanyContext
 * intersects the request with the user's granted companies. A user with no company access
 * ends up with an empty scope, and CompanyScope then fails closed — no rows rather than
 * all rows.
 */
class ResolveCompanyContext
{
    public function __construct(private readonly CompanyContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $requested = null;

        if ($request->has('companies')) {
            $raw = $request->input('companies');
            $values = is_array($raw) ? $raw : explode(',', (string) $raw);

            $requested = array_values(array_filter(
                array_map(static fn ($v) => (int) trim((string) $v), $values),
                static fn (int $v) => $v > 0,
            ));
        }

        $this->context->resolve($user instanceof User ? $user : null, $requested);

        return $next($request);
    }
}
