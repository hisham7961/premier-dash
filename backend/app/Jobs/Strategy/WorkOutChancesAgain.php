<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Chances\ChanceScore;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\LegalEntity;
use App\Models\StrategyOpportunity;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** After the profile, the law or evidence changed: what is known of the open opportunities is worked out anew. */
final class WorkOutChancesAgain implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [120];

    public int $timeout = 600;

    public function __construct(public readonly int $entityId)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-chances-again:{$this->entityId}";
    }

    public function uniqueFor(): int
    {
        return 1800;
    }

    public function handle(Turns $turns, ChanceScore $score, CompanyKnowledge $knowledge, EntityClock $clock): void
    {
        $turns->workFor($this->entityId, static function (LegalEntity $company) use ($score, $knowledge, $clock): void {
            $who = $knowledge->of($company);

            foreach (StrategyOpportunity::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->whereIn('stage', StrategyOpportunity::OPEN)->whereNull('worked_at')->lazyById(100) as $one) {
                try {
                    $score->assess($one, $who, $clock->today($company));
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });
    }

    /** Whatever is left is worked out by the next look of the day. */
    public function failed(?Throwable $e): void {}
}
