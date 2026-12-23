<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Sync\MapperRegistry;
use App\Models\SyncCheckpoint;

/**
 * An account whose data has been read from Odoo and holds nothing.
 *
 * Without it an empty mirror is one that nobody has ever read, and nothing measured over it is a nought.
 */
trait SaysWhatWasRead
{
    private function wasRead(int $connection, string ...$steps): void
    {
        foreach ($steps as $step) {
            SyncCheckpoint::query()->create([
                'odoo_connection_id' => $connection,
                'model' => (string) MapperRegistry::step($step)['model'],
                'step_key' => $step,
                'last_success_at' => now()->subMinutes(2),
                'last_attempt_at' => now()->subMinutes(2),
                'consecutive_failures' => 0,
            ]);
        }
    }
}
