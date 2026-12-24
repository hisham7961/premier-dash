<?php

declare(strict_types=1);

namespace App\Models\Concerns;

/**
 * Something that comes round, and since when it has waited for the turns it now has.
 *
 * A turn that was missed is made up for. One that lies before somebody set this up, set it for another day or
 * switched it on again was never missed, and `waits_since` is what tells the two apart.
 */
trait WaitsForItsTurn
{
    private const WHEN_IT_COMES = ['cadence', 'hour', 'weekday', 'day_of_month', 'month', 'enabled'];

    public static function bootWaitsForItsTurn(): void
    {
        static::saving(static function (self $row): void {
            if (! $row->isDirty('waits_since') && (! $row->exists || $row->isDirty(self::WHEN_IT_COMES))) {
                $row->setAttribute('waits_since', now());
            }
        });
    }

    public function initializeWaitsForItsTurn(): void
    {
        $this->mergeCasts(['waits_since' => 'immutable_datetime', 'last_due_on' => 'date:Y-m-d']);
    }
}
