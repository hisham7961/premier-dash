<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Scopes\AdviserScope;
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
 * The opt-outs are enumerated by `LegalEntityScopeOptOutTest`, the way `HttpCompanyScopeTest`
 * enumerates the company ones. There are six call sites across five methods, all in the domain
 * layer — the directory that writes legal records and the context that derives the scope — and
 * **none in `app/Http`**, which that test asserts rather than assumes. Each entry declares a kind
 * the test can verify: it re-checks the grant in the same method, it creates a row no scope could
 * have contained, it is an existence probe that cannot return a row, or it is the derivation of the
 * scope itself.
 *
 * An earlier revision of this docblock said the list started at zero. It did not: five of the six
 * shipped in the same commit as this trait. The sentence was the kind a reader acts on — it is what
 * would stop somebody looking for the grant check in the five methods that have one.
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
        // Beside it and on every one of them: which records of the entity somebody from outside was given.
        static::addGlobalScope(new AdviserScope);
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
     * Escape hatch for the domain services that write a legal record or derive the scope itself.
     * Every site is listed in `LegalEntityScopeOptOutTest` with its kind and its reason, and that
     * test fails in both directions: an unlisted call site fails the build, and so does a listed one
     * that no longer exists.
     */
    public function scopeWithoutLegalEntityScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope(LegalEntityScope::class);
    }
}
