<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A record is there for whoever holds, for every company of its office, each permission it names. In work with
 * nobody behind it nothing is asked: what comes out of it is asked for again where it is read. What an employee
 * may at most know holds for whoever it works for, an owner included, and for work with nobody behind it.
 */
final class OfficeNeedsScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(OfficeContext::class);
        $reader = $context->reader();
        $table = $model->getTable();

        if ($reader === null) {
            $ceiling = app(AuthorityCeiling::class)->permissions();
            $ceiling === null || $builder->whereRaw($table.'.needs <@ ?::jsonb', [json_encode($ceiling, JSON_THROW_ON_ERROR)]);

            return;
        }

        if ($reader->actsAsOwner()) {
            return;
        }

        $builder->where(static function (Builder $any) use ($context, $reader, $table): void {
            $any->whereRaw('1 = 0');

            foreach ($context->ids() as $office) {
                $any->orWhere(static fn (Builder $one): Builder => $one->where($table.'.office_id', $office)
                    ->whereRaw($table.'.needs <@ ?::jsonb', [json_encode(OfficesInReach::heldAt($reader, $office), JSON_THROW_ON_ERROR)]));
            }
        });
    }
}
