<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Markets\PartnerDesk;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\StrategyParty;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Brings what is known of a possible partner to the party it turned out to be. */
final class JoinPartners implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 300];

    public int $timeout = 60;

    public function __construct(public readonly int $legalEntityId, public readonly int $partyId)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-partners-join:{$this->legalEntityId}:{$this->partyId}";
    }

    public function uniqueFor(): int
    {
        return 900;
    }

    public function handle(LegalEntityContext $entities, CompanyKnowledge $knowledge, PartnerDesk $partners): void
    {
        $entities->runOnly($this->legalEntityId, function () use ($knowledge, $partners): void {
            $goes = StrategyParty::query()->whateverItNeeds()->where('state', StrategyParty::MERGED)->find($this->partyId);
            $stays = $goes === null ? null : StrategyParty::query()->whateverItNeeds()->find($goes->merged_into_id);

            $stays === null || $partners->carryOver($knowledge->of($goes->legalEntity()->firstOrFail()), $goes, $stays);
        });
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('strategy.partners.not_joined', ['entity' => $this->legalEntityId, 'party' => $this->partyId, 'why' => $e === null ? null : $e::class]);
    }
}
