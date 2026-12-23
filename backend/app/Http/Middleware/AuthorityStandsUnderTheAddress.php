<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Http\Support\AddressedCompanies;
use App\Models\User;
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

    /** Where an answer can be drawn from every legal entity its reader reaches. Everywhere else it is of the chosen companies. */
    private const SPANS_ENTITIES = ['api/*/legal/*', 'api/*/ai/*'];

    /**
     * Pages that show one company after another and leave out each their reader may not read, by the
     * permission they are read with. One such company does not close the page of the others.
     */
    private const COMPANY_BY_COMPANY = ['api/*/tax/settings' => Permissions::TAX_VIEW_REGISTRATIONS];

    public function handle(Request $request, Closure $next): Response
    {
        $this->authority->isAbout(
            static fn (): ?array => self::readable($request) ?? AddressedCompanies::of($request->route()),
            $request->is(self::SPANS_ENTITIES),
        );

        return $next($request);
    }

    /** @return list<int>|null the companies of such a page this reader may read */
    private static function readable(Request $request): ?array
    {
        foreach (self::COMPANY_BY_COMPANY as $page => $permission) {
            if ($request->isMethod('GET') && $request->is($page) && ($reader = $request->user()) instanceof User) {
                return CompanyAuthority::companyIdsHolding($reader, $permission);
            }
        }

        return null;
    }
}
