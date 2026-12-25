<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Models\Task;

/**
 * How far a piece of work has come. The board of tasks knows five states, and each stage stands in one of them:
 * where they would disagree, the stage was written past `OrderBoard`.
 */
enum Stage: string
{
    case Requested = 'requested';
    case Draft = 'draft';
    case Planned = 'planned';
    case Queued = 'queued';
    /** For something that has to be finished before it. */
    case Waiting = 'waiting';
    case RetryScheduled = 'retry_scheduled';
    case Reopened = 'reopened';
    case Running = 'running';
    case InReview = 'in_review';
    case Stopping = 'stopping';
    case NeedsAnswer = 'needs_answer';
    case NeedsApproval = 'needs_approval';
    case Blocked = 'blocked';
    case Paused = 'paused';
    case Failed = 'failed';
    /** With a result that passed its gates. */
    case Completed = 'completed';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    /** The state of the task beside it. */
    public function task(): string
    {
        return match ($this) {
            self::Requested, self::Draft, self::Planned, self::Queued, self::Waiting, self::RetryScheduled, self::Reopened => Task::OPEN,
            self::Running, self::InReview, self::Stopping => Task::IN_PROGRESS,
            self::NeedsAnswer, self::NeedsApproval, self::Blocked, self::Paused, self::Failed => Task::BLOCKED,
            self::Completed, self::Closed => Task::DONE,
            self::Cancelled => Task::CANCELLED,
        };
    }

    /** @return list<string> */
    public static function settled(): array
    {
        return array_values(array_map(static fn (self $one): string => $one->value, array_filter(self::cases(), static fn (self $one): bool => $one->isSettled())));
    }

    /** @return list<string> somebody is on it */
    public static function underway(): array
    {
        return [self::Queued->value, self::Running->value, self::InReview->value, self::Stopping->value];
    }

    /** Nothing more is done, unless somebody opens it again. */
    public function isSettled(): bool
    {
        return in_array($this->task(), Task::SETTLED, true);
    }
}
