<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Work for somebody, on the one task board. A task approves nothing. */
interface StrategyTasks
{
    /**
     * Give somebody work about a record of the center. The kind is one a piece declared to
     * `KindsOfWork` for that class of record.
     *
     * @return array{0: int|null, 1: list<string>} the number of the task, and what stands in the way
     */
    public function open(Model $record, string $kind, TaskAsk $ask, ?User $by, ?User $for = null): array;

    /**
     * What there is to do about a record, as this reader may see it.
     *
     * @return list<array{id: int, kind: string, title: string, state: string, assigned_to: string|null, target_on: string|null, is_mine: bool}>
     */
    public function about(Model $record, User $reader): array;
}
