<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Legal\Packs\Research\PlaceResearch;
use App\Jobs\Contracts\LegalWork;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * One reading of a place's official texts by a model, which writes drafts of rules and nothing else.
 *
 * Once and not again: every part of a text it puts to the model is paid for, and a second attempt would
 * pay for the same parts twice. What a run had written when it was cut off stays, and it says so.
 */
final class ResearchPlaceRules implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @var list<int> */
    public array $backoff = [];

    /** The run itself stops asking long before this, so that what it has is always said. */
    public int $timeout = 900;

    public function __construct(public readonly int $runId)
    {
        $this->onQueue('legal');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return 'legal-rule-research:'.$this->runId;
    }

    public function uniqueFor(): int
    {
        return 1800;
    }

    public function handle(PlaceResearch $research): void
    {
        $research->carryOut($this->runId);
    }

    public function failed(?Throwable $e): void
    {
        app(PlaceResearch::class)->wasCutOff($this->runId);
    }
}
