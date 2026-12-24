<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Models\StrategyGroupView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** What hangs from a record of several companies is there where the record is. */
final class OfAGroupViewScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $builder->whereIn($model->getTable().'.strategy_group_view_id', StrategyGroupView::query()->select('strategy_group_views.id'));
    }
}
