<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * The security boundary, applied to every query on every scoped model.
 *
 * Fails closed: when the caller has no authorised companies the query returns nothing,
 * never everything.
 *
 * Two shapes of row, two predicates. A transactional row names the company whose books it
 * belongs to, and is matched on that. A row Odoo shares between the companies of one
 * database — a contact, a product, a stock location — names no company at all, and is
 * matched on the **connection** it was read from instead.
 *
 * That second predicate is the one V3 §4 is about. `company_id IS NULL` alone is true of
 * every shared row in every Odoo account the installation has ever connected to, because
 * nothing in a null says which database produced it. Pairing it with the connection set
 * keeps sharing working inside an account and stops it between accounts.
 */
final class CompanyScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(CompanyContext::class);

        if ($context->isUnscoped()) {
            return;
        }

        $ids = $context->ids();
        $column = $model->getTable().'.company_id';

        if ($ids === []) {
            $builder->whereRaw('1 = 0');

            return;
        }

        /** @var bool $nullable */
        $nullable = method_exists($model, 'companyColumnIsNullable')
            && $model->companyColumnIsNullable();

        if (! $nullable) {
            $builder->whereIn($column, $ids);

            return;
        }

        // Non-empty, because the company set above is non-empty and every company belongs to
        // a connection. Asserted rather than assumed: a nullable-company model that did not
        // mirror Odoo would have no connection column, and failing closed on its shared rows
        // is the right answer to that rather than a SQL error.
        $connectionIds = $context->connectionIds();

        if ($connectionIds === []) {
            $builder->whereIn($column, $ids);

            return;
        }

        $connectionColumn = $model->getTable().'.odoo_connection_id';

        $builder->where(function (Builder $q) use ($column, $ids, $connectionColumn, $connectionIds) {
            $q->whereIn($column, $ids)
                ->orWhere(function (Builder $shared) use ($column, $connectionColumn, $connectionIds) {
                    $shared->whereNull($column)->whereIn($connectionColumn, $connectionIds);
                });
        });
    }
}
