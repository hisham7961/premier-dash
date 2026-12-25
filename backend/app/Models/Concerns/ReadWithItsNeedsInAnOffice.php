<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Access\Permissions;
use App\Models\Scopes\OfficeNeedsScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Beside {@see KeptInAnOffice}, for a record that rests on more than the door of its office: `needs` says which
 * permissions its reader has to hold, for every company of the office. It is asked at every reading.
 *
 * The same as `ReadWithItsNeeds` of a company, for what has an office and may be of a group.
 *
 * @property list<string> $needs
 */
trait ReadWithItsNeedsInAnOffice
{
    public static function bootReadWithItsNeedsInAnOffice(): void
    {
        static::addGlobalScope(new OfficeNeedsScope);

        // One that is misspelt would be held by nobody, and the record would be gone without a word.
        static::saving(static function (Model $record): void {
            $strange = array_diff($record->needs ?? [], Permissions::all());

            if ($strange !== []) {
                throw new LogicException($record->getTable().' asks its reader for what is no permission: '.implode(', ', $strange));
            }
        });
    }

    public function initializeReadWithItsNeedsInAnOffice(): void
    {
        $this->mergeCasts(['needs' => 'array']);
        $this->attributes['needs'] ??= '[]';
    }

    /**
     * Whatever its reader holds: to count what is left out, or to find what is there already. Never to show it.
     *
     * @param  Builder<static>  $records
     * @return Builder<static>
     */
    public function scopeWhateverItNeeds(Builder $records): Builder
    {
        return $records->withoutGlobalScope(OfficeNeedsScope::class);
    }
}
