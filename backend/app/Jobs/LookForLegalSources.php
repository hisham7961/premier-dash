<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Legal\Fetch\Search\SourceSearches;
use App\Jobs\Contracts\LegalWork;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * One search of the web for where the law of a place is published, which leaves proposals and nothing else.
 *
 * Once and not again: the search is paid for when it is asked, and a second attempt would pay for it twice.
 */
final class LookForLegalSources implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @var list<int> */
    public array $backoff = [];

    /** The model is waited for no longer than its own limit, which is shorter than this. */
    public int $timeout = 420;

    public function __construct(public readonly int $searchId, public readonly ?int $companyId = null)
    {
        $this->onQueue('legal');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return 'legal-source-search:'.$this->searchId;
    }

    public function uniqueFor(): int
    {
        return 900;
    }

    public function handle(SourceSearches $searches): void
    {
        $searches->carryOut($this->searchId, $this->companyId);
    }

    public function failed(?Throwable $e): void
    {
        app(SourceSearches::class)->wasCutOff($this->searchId, $this->companyId);
    }
}
