<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * The company security boundary, applied to every query on every scoped model.
 *
 * Fails closed: when the caller has no authorised companies the query returns nothing,
 * never everything.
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

        if ($nullable) {
            $builder->where(function (Builder $q) use ($column, $ids) {
                $q->whereIn($column, $ids)->orWhereNull($column);
            });

            return;
        }

        $builder->whereIn($column, $ids);
    }
}
