<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Connect\Contracts\HearsOfASource;
use App\Domain\Connect\Contracts\SaysWhetherItMayCost;
use App\Domain\Connect\Life\SaidByASecond;
use App\Domain\Connect\Life\Spending;
use App\Domain\Legal\Work\TaskSubjects;
use App\Models\ConnectAccount;
use App\Providers\Enterprise\Life\RightToRenew;
use App\Providers\Enterprise\Life\TellsOfALife;
use App\Providers\Enterprise\Life\WorkForAnEndedRight;
use Illuminate\Support\ServiceProvider;

/** An account from its first page to its last day: what stands behind its moves, and who hears of them. */
final class LifeProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SaysWhetherItMayCost::class, Spending::class);
        $this->app->tag([TellsOfALife::class, WorkForAnEndedRight::class], HearsOfASource::TAG);
        $this->app->afterResolving(TaskSubjects::class, static fn (TaskSubjects $subjects) => $subjects->register(ConnectAccount::class, RightToRenew::class, RightToRenew::kind()));
        $this->app->afterResolving(DecisionRules::class, static fn (DecisionRules $rules) => $rules->register(ApprovalOperation::ENTERPRISE_ASKING_BUDGET, SaidByASecond::class));
    }
}
