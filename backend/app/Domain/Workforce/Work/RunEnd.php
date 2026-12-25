<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Workforce\Orders\Stage;
use App\Models\WorkforceRun;
use DateTimeInterface;

/** How a run ends or is laid by, why, and what becomes of the work by it. */
final readonly class RunEnd
{
    /**
     * @param  string|null  $outcome  null: it is laid by and goes on later from where it stands
     * @param  array{note?: string, retry_at?: DateTimeInterface, deliverable?: int}  $facts  what the move of the order asks for
     * @param  array<string, mixed>|null  $asks  what somebody has to say first: {@see Questions}
     */
    private function __construct(public ?string $outcome, public ?string $why, public ?Stage $to, public array $facts = [], public ?array $asks = null, public ?DateTimeInterface $notBefore = null) {}

    public static function restsUntil(DateTimeInterface $moment, string $why): self
    {
        return new self(null, $why, Stage::Queued, notBefore: $moment);
    }

    public static function completed(int $deliverable): self
    {
        return new self(WorkforceRun::COMPLETED, null, Stage::Completed, ['deliverable' => $deliverable]);
    }

    public static function inReview(string $why): self
    {
        return new self(WorkforceRun::IN_REVIEW, $why, Stage::InReview);
    }

    /** @param  array<string, mixed>  $asks */
    public static function asks(string $why, string $question, array $asks): self
    {
        return new self(WorkforceRun::NEEDS_ANSWER, $why, Stage::NeedsAnswer, ['note' => $question], $asks);
    }

    public static function needsApproval(string $why): self
    {
        return new self(WorkforceRun::NEEDS_APPROVAL, $why, Stage::NeedsApproval);
    }

    public static function again(string $why, DateTimeInterface $at): self
    {
        return new self(WorkforceRun::RETRY, $why, Stage::RetryScheduled, ['retry_at' => $at]);
    }

    public static function blocked(string $why): self
    {
        return new self(WorkforceRun::BLOCKED, $why, Stage::Blocked);
    }

    public static function failed(string $why): self
    {
        return new self(WorkforceRun::FAILED, $why, Stage::Failed);
    }

    /** Somebody told it to end, or its work went on without it. The order is not moved by the run. */
    public static function stopped(string $why): self
    {
        return new self(in_array($why, ['to_cancel', 'called_off', 'called_off_on_the_board'], true) ? WorkforceRun::CANCELLED : WorkforceRun::STOPPED, $why, null);
    }
}
