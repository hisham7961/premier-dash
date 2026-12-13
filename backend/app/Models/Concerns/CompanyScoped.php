<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Applies the request's resolved company scope to every query on the model.
 *
 * A model using this trait cannot be queried outside the caller's authorised companies
 * unless the query explicitly opts out with withoutCompanyScope() — which the sync engine
 * does, and the HTTP layer never does (enforced by an architecture test).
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
