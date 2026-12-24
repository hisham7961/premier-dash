<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Ai\Budget\ResearchPurse;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Research\Limits\PaysForResearch;
use App\Domain\Strategy\Approval\ApprovedRecords;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Spend\BudgetDesk;
use App\Domain\Strategy\Spend\ResearchInTheCenter;
use Illuminate\Support\ServiceProvider;

/** What research may cost: paid out of the ledger of models, approved by the shared gate, and told in the center. */
final class SpendProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaysForResearch::class, ResearchPurse::class);
        $this->app->tag([ResearchInTheCenter::class], [TellsTheTower::class, SaysWhatWaits::class]);

        $this->app->afterResolving(ApprovedRecords::class, static fn (ApprovedRecords $records) => $records->register(
            ApprovalOperation::RESEARCH_BUDGET_APPROVE, BudgetDesk::class,
        ));
    }
}
