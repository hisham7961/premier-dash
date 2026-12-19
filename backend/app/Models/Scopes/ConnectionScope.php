<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * The security boundary for mirrored reference data that carries no company at all.
 *
 * `CompanyScope` needs a `company_id` to match on, and reads a nullable one as "shared, within
 * this Odoo account". A few mirrored tables have no such column in the first place —
 * `product_categories` is the one that matters — because Odoo keeps the record once per database
 * and never attributes it to a company. For those, the connection *is* the whole scope: a
 * category belongs to the Odoo account it was read from and to nothing narrower.
 *
 * Without this, `ProductCategory::query()` returned every connected account's categories to any
 * caller. The budget subject picker listed, and stored, categories from an Odoo account the
 * reader holds no company in, and a budget could be bound to one of them.
 *
 * Fails closed, the same as `CompanyScope`: a caller with no resolved scope sees nothing rather
 * than everything. The sync engine, which legitimately writes across accounts, opts out
 * explicitly with `withoutConnectionScope()`.
 */
final class ConnectionScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(CompanyContext::class);

        if ($context->isUnscoped()) {
            return;
        }

        $connectionIds = $context->connectionIds();
        $column = $model->getTable().'.odoo_connection_id';

        if ($connectionIds === []) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->whereIn($column, $connectionIds);
    }
}
