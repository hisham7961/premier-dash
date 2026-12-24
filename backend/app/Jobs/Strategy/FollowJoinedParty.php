<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Watching\FollowsAParty;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Two parties of a company became one, and what the research keeps of the one that went goes over to the one that stayed. */
final class FollowJoinedParty implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public int $timeout = 120;

    public function __construct(public readonly int $entityId, public readonly int $went)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function handle(Turns $turns, FollowsAParty $rows, CompanyKnowledge $knowledge): void
    {
        $turns->workFor($this->entityId, fn ($company): int => $rows->follow($knowledge->of($company), $this->went));
    }

    /** It changes all of them or none, so nothing is left half done. The next merge of the same party begins again. */
    public function failed(?Throwable $e): void {}
}
