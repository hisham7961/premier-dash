<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Models\StrategyGroupView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A record of several companies is there where every one of them is in reach, and where its reader holds for
 * every one of them what it takes. One company short, and there is no such record.
 */
final class HoldsAllItsCompaniesScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(LegalEntityContext::class);

        if ($context->isUnscoped()) {
            return;
        }

        $ids = $context->ids();

        if ($ids === []) {
            $builder->whereRaw('1 = 0');

            return;
        }

        self::allAmong($builder, $ids);
        $reader = $context->user();

        $ceiling = app(AuthorityCeiling::class);

        if ($reader === null ? ! $ceiling->stands() : $reader->actsAsOwner()) {
            return;
        }

        foreach (StrategyGroupView::MAY_NEED as $permission) {
            $held = array_values(array_filter($ids, static fn (int $id): bool => $reader === null
                ? $ceiling->allows($permission)
                : CompanyAuthority::holdsForEntity($reader, $permission, $id)));

            if ($held !== $ids) {
                $builder->where(static fn (Builder $either): Builder => self::allAmong(
                    $either->whereRaw('NOT jsonb_exists(strategy_group_views.needs, ?)', [$permission]), $held, 'or',
                ));
            }
        }
    }

    /** @param  list<int>  $ids */
    private static function allAmong(Builder $records, array $ids, string $as = 'and'): Builder
    {
        return $records->whereRaw(
            'strategy_group_views.companies_count = (SELECT count(*) FROM strategy_group_view_members AS its WHERE its.strategy_group_view_id = strategy_group_views.id AND its.legal_entity_id = ANY (?::bigint[]))',
            ['{'.implode(',', $ids).'}'], $as,
        );
    }
}
