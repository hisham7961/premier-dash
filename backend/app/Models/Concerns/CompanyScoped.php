<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Builder;
use Tests\Architecture\HttpCompanyScopeTest;

/**
 * Applies the request's resolved company scope to every query on the model.
 *
 * A model using this trait cannot be queried outside the caller's authorised companies
 * unless the query explicitly opts out with withoutCompanyScope() or withoutGlobalScopes().
 * The sync engine does, throughout. The HTTP layer does too, in a named set of configuration and
 * administration surfaces — the tax and account-classification controls, the Integration Center
 * and the sync completeness report — each of which either re-checks the grant by hand on the
 * record it reached, or bounds its query by the resolved company context or by a connection the
 * route already authorised.
 *
 * This docblock used to say the HTTP layer never opts out, and name an architecture test as the
 * thing enforcing it. Six controllers did opt out and the test did not exist, which is the worse
 * half: the sentence is the one that would stop a reader looking for the grant check when they
 * read one of those six methods. The set is held by
 * {@see HttpCompanyScopeTest} now, which lists every site with its kind and
 * its reason, fails when a seventh appears unlisted, and requires a grant check in any method
 * that reaches a record by id.
 *
 * Models whose company_id is nullable (shared master records such as partners and
 * products) also return the shared rows, because a contact shared between companies is
 * legitimately visible to both. Their *transactions* remain strictly scoped.
 */
trait CompanyScoped
{
    public static function bootCompanyScoped(): void
    {
        static::addGlobalScope(new CompanyScope);
    }

    /**
     * Shared master data (partners, products, locations) may carry a null company_id.
     * Transactional models leave this false.
     */
    public function companyColumnIsNullable(): bool
    {
        return false;
    }

    /**
     * Escape hatch for the sync engine and scheduled jobs only.
     */
    public function scopeWithoutCompanyScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope(CompanyScope::class);
    }
}
