<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Contracts;

use App\Domain\Enterprise\Tower\Heard;
use App\Models\User;

/**
 * An engine that finds things somebody has to look at. The one list of alerts asks each for what is open, lays
 * together what tells of one cause and keeps none of it: a thing is put off and closed where it lives.
 */
interface RaisesAlerts
{
    public const TAG = 'enterprise.alerts';

    /** What it is called in the list, a key of `enterprise_tower.from`. */
    public function from(): string;

    /**
     * Asked inside the scope of these companies. What the reader may not see is left out and said as that.
     *
     * @param  non-empty-list<int>  $companies
     */
    public function heard(User $reader, array $companies): Heard;
}
