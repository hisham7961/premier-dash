<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Scopes\PresentInOdooScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * A mirror of an Odoo record, which Odoo may stop having.
 *
 * Incremental synchronisation reads by `write_date` and so can never see a deletion: a
 * record that is gone has nothing left to read. The reconciliation pass closes that by
 * reading a model whole and marking `removed_at` on everything it holds but Odoo no longer
 * returned. This trait keeps those rows out of every query by default, so a deleted order
 * stops being counted the moment reconciliation notices it is gone.
 */
trait MirrorsOdoo
{
    public static function bootMirrorsOdoo(): void
    {
        static::addGlobalScope(new PresentInOdooScope);
    }

    /** For the sync engine and the admin screens that report drift. */
    public function scopeWithRemoved(Builder $query): Builder
    {
        return $query->withoutGlobalScope(PresentInOdooScope::class);
    }

    public function scopeOnlyRemoved(Builder $query): Builder
    {
        return $query->withoutGlobalScope(PresentInOdooScope::class)->whereNotNull($this->getTable().'.removed_at');
    }
}
