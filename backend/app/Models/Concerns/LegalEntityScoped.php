<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Scopes\LegalEntityScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Applies the request's resolved legal-entity scope to every query on the model.
 *
 * V4 §29: "Every private legal record must carry a canonical legal-entity/workspace scope", and
 * "Legal entities without Odoo must have the same fail-closed authorization, not an unscoped
 * exception." A model using this trait cannot be queried outside the caller's authorised legal
 * entities unless the query explicitly opts out with `withoutLegalEntityScope()`.
 *
 * The opt-outs are enumerated by `LegalHttpScopeTest`, the way `HttpCompanyScopeTest` enumerates
 * the company ones. Starting that list at zero is the point: the company list reached six before
 * anybody wrote the test, and six is what it costs to add the enforcement after the fact.
 *
 * ## There is no nullable variant
 *
 * `CompanyScoped` has `companyColumnIsNullable()`, because Odoo shares contacts and products
 * between the companies of one database and leaves their `company_id` null. Nothing is shared
 * between legal entities, so this trait has no equivalent and no model may add one: a nullable
 * scope column would mean rows matched by something other than the scope, which is the shape of
 * every cross-tenant leak V3 closed. `LegalSchemaScopeTest` holds the column to NOT NULL in the
 * database so the invariant is checked against Postgres rather than against a convention.
 */
trait LegalEntityScoped
{
    public static function bootLegalEntityScoped(): void
    {
        static::addGlobalScope(new LegalEntityScope);
    }

    /**
     * The column this model is scoped on.
     *
     * `legal_entity_id` for everything except `LegalEntity` itself, which is scoped on its own
     * primary key. Overridden there and nowhere else.
     */
    public function legalEntityScopeColumn(): string
    {
        return 'legal_entity_id';
    }

    /**
     * Escape hatch for scheduled jobs, migrations and the administrative surfaces that resolve a
     * scope of their own. Every site is listed in `LegalHttpScopeTest` with its reason.
     */
    public function scopeWithoutLegalEntityScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope(LegalEntityScope::class);
    }
}
