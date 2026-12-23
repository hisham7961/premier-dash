<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\CompanyContext;
use App\Models\Concerns\ReadByHolders;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Query\Builder as Statement;
use Illuminate\Support\Facades\DB;

/**
 * A record of a group is shown to whoever holds the companies it is about, and to nobody else.
 *
 * It asks what the reader was given, and not which company they are looking at: a group reaches over
 * several Odoo accounts, and the company selector never does. Somebody who has none of the companies
 * is told nothing, which includes that there is a group.
 *
 * What it takes differs by record. The group itself is known to whoever holds one of its companies.
 * A figure takes every company added into it, because a total less what a reader knows is the books of
 * the company they were not given.
 */
final class ConsolidationScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(CompanyContext::class);

        if ($context->isUnscoped()) {
            return;
        }

        $held = $context->heldIds();

        if ($held === [] || ! $model instanceof ReadByHolders) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $model->whereHeld($builder, $held);
    }

    /**
     * The keys whose every company is among these, from a table that lists the companies of each.
     *
     * One that lists no company at all is not among the answers.
     *
     * @param  non-empty-list<int>  $held
     */
    public static function whole(string $table, string $key, array $held): Statement
    {
        return DB::table($table)
            ->select($key)
            ->groupBy($key)
            ->havingRaw('bool_and(company_id in ('.implode(', ', array_fill(0, count($held), '?')).'))', $held);
    }
}
