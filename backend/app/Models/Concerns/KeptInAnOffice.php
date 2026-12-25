<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Scopes\OfficeScope;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For every private record of the workforce: it belongs to one office and is there only while that office is in
 * scope. With no office in scope there is none.
 *
 * @property int $office_id
 */
trait KeptInAnOffice
{
    public static function bootKeptInAnOffice(): void
    {
        static::addGlobalScope(new OfficeScope);
    }

    /** The office itself is found by its own number. Overridden there and nowhere else. */
    public function officeColumn(): string
    {
        return 'office_id';
    }

    /**
     * Past the office in scope: to work the scope out, or to find what is there already. Never to show it.
     *
     * @param  Builder<static>  $records
     * @return Builder<static>
     */
    public function scopeWhateverTheOffice(Builder $records): Builder
    {
        return $records->withoutGlobalScope(OfficeScope::class);
    }

    /** @return BelongsTo<WorkforceOffice, $this> */
    public function office(): BelongsTo
    {
        return $this->belongsTo(WorkforceOffice::class, 'office_id');
    }
}
