<?php

declare(strict_types=1);

namespace App\Domain\Platform\Restore;

use Illuminate\Support\Facades\Queue;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;

/**
 * Work that was waiting when the database under it was replaced.
 *
 * It names records by number, and the numbers belong to the database that is gone. At best such a
 * job fails; at worst it finds another record under the number.
 */
final class WaitingWork
{
    /** @return array<string, int> how many wait in each lane the workers read, those put off and those in hand too */
    public function lanes(): array
    {
        $lanes = [];

        foreach (self::names() as $lane) {
            $lanes[$lane] = Queue::connection('redis')->size($lane);
        }

        return $lanes;
    }

    /** @return array<string, int> how many were thrown away */
    public function clear(): array
    {
        $cleared = [];

        foreach (self::names() as $lane) {
            $cleared[$lane] = (int) Queue::connection('redis')->clear($lane);
        }

        return $cleared;
    }

    /** A worker that is still running has work of the old database in its hands. */
    public function workersAreRunning(): bool
    {
        return app(MasterSupervisorRepository::class)->all() !== [];
    }

    /** @return list<string> */
    private static function names(): array
    {
        return array_values(array_unique(array_merge(...array_column(config('horizon.defaults'), 'queue'))));
    }
}
