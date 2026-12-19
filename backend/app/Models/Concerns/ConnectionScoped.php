<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Scopes\ConnectionScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Applies the request's resolved Odoo-connection scope to every query on the model.
 *
 * For mirrored reference tables that have no `company_id` column at all — see
 * {@see ConnectionScope} for why those exist and which they are. A model using this trait cannot
 * be read outside the connections the caller's authorised companies belong to unless the query
 * says so with `withoutConnectionScope()`, which the sync engine does and the HTTP layer does not.
 */
trait ConnectionScoped
{
    public static function bootConnectionScoped(): void
    {
        static::addGlobalScope(new ConnectionScope);
    }

    /** Escape hatch for the sync engine and scheduled jobs only. */
    public function scopeWithoutConnectionScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope(ConnectionScope::class);
    }
}
