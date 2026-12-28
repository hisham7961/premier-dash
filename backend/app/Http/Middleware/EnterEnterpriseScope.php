<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\CombinedScopeNotPermitted;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Http\Support\EnterpriseDoor;
use App\Http\Support\NamedEntities;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * In front of every address about one company or several, `enterprise/views/…`.
 *
 * They are asked for by name, `?companies=3,5` or `?companies=all`, and never taken from what was chosen elsewhere. One
 * the reader may not know of is not there. One that is closed to them or off is left out, and `EnterpriseScope` says
 * which and why. More than one asks for the right to see companies together.
 */
final readonly class EnterEnterpriseScope
{
    public function __construct(private EnterpriseDoor $door) {}

    public function handle(Request $request, Closure $next): Response
    {
        $reader = $request->user();

        if (! $reader instanceof User) {
            throw new AuthenticationException;
        }

        $asked = NamedEntities::numbers($request, $reader, 'companies');

        if ($asked === []) {
            return EnterpriseDoor::closed('name_the_companies', 422);
        }

        $why = $this->door->whyNot($reader, $asked);

        if (count($asked) > 1 && ! $reader->hasPermission(Permissions::REPORTS_VIEW_COMBINED)) {
            throw CombinedScopeNotPermitted::forLegalEntities();
        }

        if (count($why) === count($asked)) {
            return EnterpriseDoor::closed(in_array(EnterpriseSwitch::OFF, $why, true) ? EnterpriseSwitch::OFF : reset($why));
        }

        $this->door->enter($reader, $asked, $why);

        return $next($request);
    }
}
