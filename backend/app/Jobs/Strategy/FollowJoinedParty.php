<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Parties\JoinedParties;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\LegalEntity;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Two parties of a company became one, and what every piece keeps of the one that went goes over to the one that stayed.
 *
 * It finishes what a person did, asks nobody outside and costs nothing, so it does not wait for a center that is paused.
 */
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

    public function handle(InsideOneCompany $inside, JoinedParties $parties, CompanyKnowledge $knowledge): void
    {
        $inside->run($this->entityId, fn (): int => $parties->follow($knowledge->of(LegalEntity::query()->findOrFail($this->entityId)), $this->went));
    }

    /** All of them went over or none did, so nothing is left half done. The next that is joined in this company takes this one along. */
    public function failed(?Throwable $e): void
    {
        Log::warning('strategy.party.not_followed', ['entity' => $this->entityId, 'party' => $this->went, 'why' => $e === null ? null : $e::class]);
    }
}
