<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\WorkforceDeployment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * An employee is there in the office it was made for, and in an office it is deployed in. That a shared one works
 * elsewhere as well is told in neither.
 */
final class EmployeeScope implements Scope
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

        $builder->where(static fn (Builder $here): Builder => $here->whereIn('workforce_employees.home_office_id', $ids)
            ->orWhereIn('workforce_employees.id', WorkforceDeployment::query()->select('employee_id')));
    }
}
