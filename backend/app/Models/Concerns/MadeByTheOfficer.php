<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\LegalOfficerItem;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A record that a person makes, or the legal officer by itself.
 *
 * The officer works with the rights of whoever let it, and their number stands on the row as its maker. They made
 * nothing of it. Whatever names who made such a record asks here first.
 *
 * The model says in OFFICER_KIND what a run calls a record like it.
 */
trait MadeByTheOfficer
{
    /** The line of the run it was made in, or none where a person made it. */
    public function officerItem(): HasOne
    {
        return $this->hasOne(LegalOfficerItem::class, 'record_id')
            ->where('kind', '=', self::OFFICER_KIND)
            ->where('part', '=', LegalOfficerItem::MADE);
    }

    public function isTheOfficers(): bool
    {
        return $this->officerItem !== null;
    }
}
