<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\AuthorityInView;
use App\Http\Support\AddressedCompanies;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Says whose companies a request is about, before anything asks what its reader may do.
 *
 * Behind route binding, which has settled what the address names, and ahead of the permission on the
 * route. Somebody who may approve the closing of one company would otherwise be let through at the
 * address of another, or stopped at both.
 */
final class AuthorityStandsUnderTheAddress
{
    public function __construct(private readonly AuthorityInView $authority) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->authority->isAbout(static fn (): ?array => AddressedCompanies::of($request->route()));

        return $next($request);
    }
}
