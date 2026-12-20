<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\LegalEntityContext;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * V4 §29's security boundary: applied to every query on every legal record.
 *
 * Fails closed. When the caller reaches no legal entity the query returns nothing, never
 * everything — `whereRaw('1 = 0')`, the same refusal {@see CompanyScope} makes, for the same
 * reason: an empty scope is the state of a caller with no grants, and a scope that degraded to
 * "no filter" on empty would serve every entity's legal records to exactly the people who are
 * entitled to none.
 *
 * ## One predicate, deliberately
 *
 * `CompanyScope` needs two. A transactional row names the company whose books it belongs to; a
 * row Odoo shares between the companies of one database names no company at all and has to be
 * matched on the connection it was read from instead. That second predicate exists because
 * `company_id IS NULL` is true of every shared row in every Odoo account the installation has ever
 * connected to, and nothing in a null says which database produced it.
 *
 * Nothing here is shared between legal entities. A shareholding, an obligation, a filing, a
 * licence — each belongs to exactly one legal person, which is what being a legal person means. So
 * `legal_entity_id` is NOT NULL on every private V4 table, there is no nullable variant, and this
 * scope is one `whereIn` with one failure mode.
 *
 * That is worth stating because the absence of the second predicate is load-bearing: a later
 * session adding a V4 table with a nullable scope column would reintroduce the whole class of
 * problem V3 spent a release closing, and would do it without this file changing.
 * `LegalSchemaScopeTest` asserts that every table a `LegalEntityScoped` model reads has the column
 * and that the column is NOT NULL, so that drift is a red test rather than a silent leak.
 *
 * ## The scope column is configurable for exactly one model
 *
 * `LegalEntity` itself is scoped on its own `id`; every other model is scoped on
 * `legal_entity_id`. {@see LegalEntityScoped::legalEntityScopeColumn()}
 * carries that, defaulting to `legal_entity_id` so the exception is the thing that has to be
 * written down.
 */
final class LegalEntityScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(LegalEntityContext::class);

        if ($context->isUnscoped()) {
            return;
        }

        $ids = $context->ids();

        /** @var string $column */
        $column = method_exists($model, 'legalEntityScopeColumn')
            ? $model->legalEntityScopeColumn()
            : 'legal_entity_id';

        if ($ids === []) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->whereIn($model->getTable().'.'.$column, $ids);
    }
}
