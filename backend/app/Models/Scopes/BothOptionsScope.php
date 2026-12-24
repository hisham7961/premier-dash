<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Models\StrategyCapitalOption;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** A tie is there for whoever may read what stands at both of its ends, and for nobody else. */
final class BothOptionsScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        foreach (['option_id', 'other_option_id'] as $end) {
            $builder->whereIn($model->getTable().'.'.$end, StrategyCapitalOption::query()->select('strategy_capital_options.id'));
        }
    }
}
