<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Support\EnterpriseDoor;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * In front of every address about one company of the connectivity center, `enterprise/companies/{entity}/…`. Behind it
 * exactly that company is in scope. It runs ahead of route binding, which then finds the records of this one alone.
 */
final readonly class EnterEnterpriseCompany
{
    /** For the address that turns the center on, which is asked while it is off. */
    public const WHILE_OFF = 'while_off';

    public function __construct(private EnterpriseDoor $door) {}

    public function handle(Request $request, Closure $next, ?string $evenIf = null): Response
    {
        $reader = $request->user();
        $id = (int) $request->route('entity');

        if (! $reader instanceof User) {
            throw new AuthenticationException;
        }

        $why = $this->door->whyNot($reader, [$id], $evenIf === self::WHILE_OFF);

        if ($why !== []) {
            return EnterpriseDoor::closed($why[$id]);
        }

        $this->door->enter($reader, [$id], []);

        return $next($request);
    }
}
