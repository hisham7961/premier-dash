<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** While the task board is not joined: no task is opened, and that is said. */
final readonly class NoTaskBoard implements StrategyTasks
{
    public function open(Model $record, string $kind, TaskAsk $ask, ?User $by, ?User $for = null): array
    {
        return [null, ['tasks_not_connected']];
    }

    public function about(Model $record, User $reader): array
    {
        return [];
    }
}
