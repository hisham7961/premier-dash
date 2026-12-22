<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Access\CompanyContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * A record about one set of books, on a page that opened those books by their name.
 *
 * The page asks what its reader holds and not which companies they are looking at, so the address of a
 * record on it does the same. With the choice alone in its place, a payment listed on the page could
 * not be taken off it. A company the reader does not hold is still no address at all.
 */
trait FoundByGrant
{
    /**
     * @param  Builder<static>|static  $query
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBindingQuery($query, $value, $field = null): Builder
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)
            ->withoutCompanyScope()
            ->whereIn($this->qualifyColumn('company_id'), app(CompanyContext::class)->grantedIds());
    }
}
