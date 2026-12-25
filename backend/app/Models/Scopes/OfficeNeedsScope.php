<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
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

        self::among($builder, $table, $context->ids(), $reader);
    }

    /**
     * The records of the offices open to somebody that they may read, wherever they are asked from. A page of
     * another center stands in no office, and still says who may open the work it shows.
     *
     * @param  Builder<covariant Model>  $records
     * @return Builder<covariant Model>
     */
    public static function openTo(Builder $records, ?User $reader): Builder
    {
        $table = $records->getModel()->getTable();
        $records->withoutGlobalScopes([OfficeScope::class, self::class]);
        $offices = $reader === null ? [] : OfficesInReach::of($reader);
        $records->whereIn($table.'.office_id', $offices);

        // What belongs to one person alone says so itself.
        if ($reader !== null && $records->getModel()->hasNamedScope('seenBy')) {
            $records->seenBy($reader);
        }

        if ($reader !== null && ! $reader->actsAsOwner() && $offices !== []) {
            self::among($records, $table, $offices, $reader);
        }

        return $records;
    }

    /**
     * @param  Builder<covariant Model>  $records
     * @param  list<int>  $offices
     */
    private static function among(Builder $records, string $table, array $offices, User $reader): void
    {
        $records->where(static function (Builder $any) use ($offices, $reader, $table): void {
            $any->whereRaw('1 = 0');

            foreach ($offices as $office) {
                $any->orWhere(static fn (Builder $one): Builder => $one->where($table.'.office_id', $office)
                    ->whereRaw($table.'.needs <@ ?::jsonb', [json_encode(OfficesInReach::heldAt($reader, $office), JSON_THROW_ON_ERROR)]));
            }
        });
    }
}
