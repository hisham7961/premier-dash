<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Workforce\Offices\OfficeContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** A record of an office is there where its office is in scope. With none in scope there is no such record. */
final class OfficeScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(OfficeContext::class);

        if ($context->isUpkeepOfAll()) {
            return;
        }

        $ids = $context->ids();

        if ($ids === []) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->whereIn($model->getTable().'.'.$model->officeColumn(), $ids);
    }
}
