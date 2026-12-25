<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * In front of what is about one person, `workforce/mine/…`: the offices that are open to them now are in scope, and
 * no other. Where there is none they have nothing there, which is not a refusal.
 */
final readonly class EnterWorkforceOffices
{
    public function __construct(private OfficeContext $offices) {}

    public function handle(Request $request, Closure $next): Response
    {
        $reader = $request->user();

        if (! $reader instanceof User) {
            throw new AuthenticationException;
        }

        $this->offices->enterAllOf($reader);

        return $next($request);
    }
}
