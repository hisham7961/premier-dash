<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Enterprise\Assurance\LetGoByTwo;
use App\Domain\Enterprise\Assurance\NobodyKeepsAgreements;
use App\Domain\Enterprise\Assurance\Views\MissingMoneyView;
use App\Domain\Enterprise\Assurance\Views\MissingSalesView;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Contracts\WhatWasPromisedUs;
use App\Domain\Enterprise\Value\ApprovedByAnother;
use App\Domain\Enterprise\Value\HearsOfTheBoard;
use App\Domain\Enterprise\Value\ImprovementWork;
use App\Domain\Enterprise\Value\Views\ImprovementsView;
use App\Domain\Enterprise\Value\Views\LearnedView;
use App\Domain\Enterprise\Value\Views\WorthView;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Workforce\Knowledge\Source;
use App\Models\EnterpriseImprovement;
use App\Providers\Enterprise\Assure\LessonsForEmployees;
use Illuminate\Support\ServiceProvider;

/** What is improved and what it is worth, and money that seems to be missing. */
final class AssureProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([MissingMoneyView::class, MissingSalesView::class, ImprovementsView::class, WorthView::class, LearnedView::class], Areas::VIEWS);
        $this->app->tag([HearsOfTheBoard::class], HearsOfAChange::class);
        $this->app->tag(LessonsForEmployees::class, Source::class);
        // Whoever keeps the numbers of agreements binds this to theirs.
        $this->app->bindIf(WhatWasPromisedUs::class, NobodyKeepsAgreements::class);
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::ENTERPRISE_IMPROVEMENT_APPROVE, ApprovedByAnother::class);
            $rules->register(ApprovalOperation::ENTERPRISE_LEAK_ACCEPT, LetGoByTwo::class);
        });
        $this->app->afterResolving(TaskSubjects::class, static fn (TaskSubjects $subjects) => $subjects->register(EnterpriseImprovement::class, ImprovementWork::class, ...ImprovementWork::kinds()));
    }
}
