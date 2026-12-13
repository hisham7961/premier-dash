<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A record Odoo no longer has is not part of the business.
 *
 * Reconciliation marks `removed_at` on mirror rows it could not find in Odoo any more. They
 * stay in the database — the history of what was once there is worth keeping, and a run
 * against a half-answered Odoo must be able to change its mind — but they are out of every
 * figure, list and export by default, because Odoo's own reports no longer count them.
 *
 * To look at them deliberately: `Model::withoutGlobalScope(PresentInOdooScope::class)`.
 */
final class PresentInOdooScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $builder->whereNull($model->getTable().'.removed_at');
    }
}
