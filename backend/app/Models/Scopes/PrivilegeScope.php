<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A privileged document does not exist for a reader without the key.
 *
 * Absent and not masked: a row saying that something is withheld already tells the other side that
 * advice was taken, on what day and about which company. On the query itself, so that a list, a
 * count, a search, an export and a number typed into an address all give the same answer.
 */
final class PrivilegeScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(LegalEntityContext::class);

        if ($context->isUnscoped() || $context->isUpkeep() || $context->user()?->hasPermission(Permissions::LEGAL_VIEW_PRIVILEGED) === true) {
            return;
        }

        $builder->whereNull($model->getTable().'.privileged_at');
    }
}
