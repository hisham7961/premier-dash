<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * A record about one set of books, on a page that opened those books by their name.
 *
 * The page asks what its reader holds and not which companies they are looking at, so the address of a
 * record on it does the same. With the choice alone in its place, a payment listed on the page could
 * not be taken off it. A company the reader does not hold is still no address at all.
 *
 * A record of the books an entity keeps itself names no company, and is found by whoever holds the entity.
 *
 * Where a record carries the scope of its entity alone, this is what asks for its company: whoever holds one
 * of an entity's two companies reaches the entity, and nothing that was recorded about the books of the other.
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
        $company = $this->qualifyColumn('company_id');

        return parent::resolveRouteBindingQuery($query, $value, $field)
            ->withoutGlobalScope(CompanyScope::class)
            ->where(fn (Builder $theirs): Builder => $theirs
                ->whereIn($company, app(CompanyContext::class)->grantedIds())
                ->when(method_exists($this, 'ownBooksColumn'), fn (Builder $either): Builder => $either->orWhere(
                    fn (Builder $own): Builder => $own->whereNull($company)
                        ->whereIntegerInRaw($this->qualifyColumn($this->ownBooksColumn()), app(LegalEntityContext::class)->ids()),
                )));
    }
}
