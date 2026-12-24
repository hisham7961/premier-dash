<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Models\Scopes\NeedsScope;
use App\Models\User;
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

    /** For what is found whatever its reader holds: whether this one of them may be told of it. */
    public function mayBeReadBy(User $reader): bool
    {
        return array_filter($this->needs, fn (string $permission): bool => ! CompanyAuthority::holdsForEntity($reader, $permission, (int) $this->getAttribute('legal_entity_id'))) === [];
    }

    /** Whatever its reader holds: to count what is left out, or to find what is there already. Never to show it. */
    public function scopeWhateverItNeeds(Builder $records): Builder
    {
        return $records->withoutGlobalScope(NeedsScope::class);
    }
}
