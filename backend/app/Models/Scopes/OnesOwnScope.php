<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Workforce\Offices\OfficeContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * What one person said about themselves: there for that person, for the offices in scope and for what holds in all
 * of them. With nobody in scope there is nothing, also not in a sweep.
 */
final class OnesOwnScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(OfficeContext::class);
        $reader = $context->reader();
        $table = $model->getTable();

        if ($reader === null) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($table.'.user_id', $reader->id)->where(static fn (Builder $where): Builder => $where->whereNull($table.'.office_id')->orWhereIn($table.'.office_id', $context->ids()));
    }
}
