<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Officer\Rounds;
use App\Domain\Strategy\Planning\PlanReviewing;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\LegalEntity;
use App\Models\StrategyPlan;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Looks again at the plans in force of one company, or at one of them, after something they rest on has changed. */
final class ReviewPlans implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [120];

    public int $timeout = 600;

    public function __construct(public readonly int $legalEntityId, public readonly ?int $planId = null)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-plans:{$this->legalEntityId}:".($this->planId ?? 'all');
    }

    public function uniqueFor(): int
    {
        return 1500;
    }

    /** A person asks for one of them. For all of them only a change asks, and that takes its place in the day of the adviser. */
    public function handle(LegalEntityContext $entities, StrategySwitch $switch, CompanyKnowledge $knowledge, PlanReviewing $reviews, Rounds $rounds): void
    {
        if ($this->planId === null) {
            TakeATurn::go($this->legalEntityId, $rounds->afterAChange($this->legalEntityId, 'strategy.plans.review'));

            return;
        }

        $entities->runOnly($this->legalEntityId, function () use ($switch, $knowledge, $reviews): void {
            $company = LegalEntity::query()->find($this->legalEntityId);

            if ($company === null || ! $switch->worksFor($company)) {
                return;
            }

            $plan = StrategyPlan::query()->whateverItNeeds()->find($this->planId);
            $plan === null || $reviews->look($knowledge->of($company), $plan);
        });
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('strategy.plans.not_reviewed', ['entity' => $this->legalEntityId, 'plan' => $this->planId, 'why' => $e === null ? null : $e::class]);
    }
}
