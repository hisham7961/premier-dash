<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Ai\Budget\KeepsPaidAnswers;
use App\Domain\Ai\Budget\NamesTheAccount;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Research\Limits\CountsPagesToo;
use App\Domain\Workforce\Contracts\Ledger;
use App\Domain\Workforce\Contracts\Purses;
use App\Domain\Workforce\Contracts\PursesOfRuns;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Costs\AccountInView;
use App\Domain\Workforce\Costs\BudgetDesk;
use App\Domain\Workforce\Costs\KeptResults;
use App\Domain\Workforce\Costs\OfficeLedger;
use App\Domain\Workforce\Costs\PagesAndPlaces;
use App\Domain\Workforce\Costs\PaidAnswers;
use App\Domain\Workforce\Costs\RunPurses;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Log\Context\Repository;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\ServiceProvider;

/** What the workforce costs: the account every call is put to, the purses, the limits and what they came to. */
final class CostProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(AccountInView::class);
        $this->app->bind(NamesTheAccount::class, AccountInView::class);
        $this->app->bind(KeepsPaidAnswers::class, PaidAnswers::class);
        $this->app->bind(CountsPagesToo::class, PagesAndPlaces::class);
        $this->app->bind(PursesOfRuns::class, RunPurses::class);
        $this->app->bind(Purses::class, RunPurses::class);
        $this->app->bind(Ledger::class, OfficeLedger::class);
        // Whoever answers it, now or later.
        $this->app->extend(SkillDesk::class, static fn (SkillDesk $desk, Application $app): SkillDesk => $app->make(KeptResults::class, ['desk' => $desk]));
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::WORKFORCE_BUDGET_RAISE, BudgetDesk::class);
        });
    }

    public function boot(): void
    {
        // What an employee has done by a job is paid from the account of the work that asked for it.
        Context::dehydrating(static fn (Repository $along) => app(AccountInView::class)->handOver($along));
    }
}
