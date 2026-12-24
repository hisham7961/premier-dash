<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Access\Permissions;
use App\Models\Scopes\NeedsScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * For a record of the strategic center whose `needs` says which permissions its reader has to hold.
 *
 * Beside {@see LegalEntityScoped}, and on every table of the center that says something about a company.
 *
 * @property list<string> $needs
 */
trait ReadWithItsNeeds
{
    public static function bootReadWithItsNeeds(): void
    {
        static::addGlobalScope(new NeedsScope);

        // One that is misspelt would be held by nobody, and the record would be gone without a word.
        static::saving(static function (Model $record): void {
            $strange = array_diff($record->needs ?? [], Permissions::all());

            if ($strange !== []) {
                throw new LogicException($record->getTable().' asks its reader for what is no permission: '.implode(', ', $strange));
            }
        });
    }

    public function initializeReadWithItsNeeds(): void
    {
        $this->mergeCasts(['needs' => 'array']);
        $this->attributes['needs'] ??= '[]';
    }

    /** Whatever its reader holds: to count what is left out, or to find what is there already. Never to show it. */
    public function scopeWhateverItNeeds(Builder $records): Builder
    {
        return $records->withoutGlobalScope(NeedsScope::class);
    }
}
