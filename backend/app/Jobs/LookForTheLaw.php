<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Legal\Discovery\Discoveries;
use App\Jobs\Contracts\LegalWork;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** One walk through what the public bodies of a place publish. It leaves sources that are only observed. */
final class LookForTheLaw implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** A walk that was cut off is seen as such, and the next one goes on from what is kept. */
    public int $tries = 1;

    /** @var list<int> */
    public array $backoff = [];

    public int $timeout = 900;

    public function __construct(public readonly int $walkId, public readonly ?int $companyId = null)
    {
        $this->onQueue('legal');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return 'legal-law-discovery:'.$this->walkId;
    }

    public function uniqueFor(): int
    {
        return 3_600;
    }

    public function handle(Discoveries $discoveries): void
    {
        $discoveries->carryOut($this->walkId, $this->companyId);
    }

    public function failed(?Throwable $e): void
    {
        app(Discoveries::class)->wasCutOff($this->walkId, $this->companyId);
    }
}
