<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Ai\Executives\ExecutiveReview;
use App\Jobs\Contracts\LegalWork;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * One review of one legal entity by the executives together.
 *
 * It carries two numbers and nothing that was true when it was put in the queue. A step that is done is
 * not done again, so a worker that dies on the way costs the step it was on.
 */
final class RunExecutiveReview implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [60];

    public int $timeout = 900;

    public function __construct(public readonly int $legalEntityId, public readonly int $runId)
    {
        $this->onQueue('legal');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return 'executive-review:'.$this->runId;
    }

    /** A lock that nobody released is let go of after the longest two attempts can take. */
    public function uniqueFor(): int
    {
        return 3600;
    }

    public function handle(ExecutiveReview $review): void
    {
        $review->carryOut($this->legalEntityId, $this->runId, $this->attempts() > 1);
    }

    public function failed(?Throwable $e): void
    {
        app(ExecutiveReview::class)->wasCutOff($this->legalEntityId, $this->runId);
    }
}
