<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\AdviserAssignments;
use App\Domain\Access\EngagementInForce;
use App\Domain\Access\LegalEntityContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A record that was not given to an adviser does not exist for them.
 *
 * On the query itself, as {@see PrivilegeScope} is and for its reason: a list, a count, a page number,
 * a search, a calendar, a file and a number typed into an address all give the same answer. For
 * whoever works here it adds nothing.
 *
 * It stands on every record of a legal entity and answers for the ones that can be given by number.
 * The others are on no page an adviser reaches without being given that page by its name.
 *
 * It asks who is reading and not which page they came by. Inside a piece of work that a request does
 * for one entity as nobody, the request is still the adviser's.
 */
final class AdviserScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $ofTheStrategy = str_starts_with($model->getTable(), 'strategy_');

        if (! $ofTheStrategy && ! AdviserAssignments::decidesAbout($model->getTable())) {
            return;
        }

        $reader = app(LegalEntityContext::class)->user() ?? app(EngagementInForce::class)->holder();

        if ($reader === null || ! $reader->isFromOutside()) {
            return;
        }

        // No engagement reaches into the strategic center, by whatever way somebody came.
        if ($ofTheStrategy) {
            $builder->whereRaw('1 = 0');

            return;
        }

        app(AdviserAssignments::class)->narrow($builder, $model->getTable(), $reader);
    }
}
