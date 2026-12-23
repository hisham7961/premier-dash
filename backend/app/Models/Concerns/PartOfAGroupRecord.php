<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Scopes\ConsolidationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A row that belongs to one record of a group and is shown to whoever may be shown that record.
 */
trait PartOfAGroupRecord
{
    public static function bootPartOfAGroupRecord(): void
    {
        static::addGlobalScope(new ConsolidationScope);
    }

    /** @return class-string<Model&ReadByHolders> */
    abstract public static function partOf(): string;

    public function whereHeld(Builder $records, array $held): void
    {
        $whole = new (static::partOf());
        $open = $whole->newQueryWithoutScopes()->select($whole->getTable().'.id');
        $whole->whereHeld($open, $held);

        $records->whereIn($this->getTable().'.'.$whole->getForeignKey(), $open);
    }
}
