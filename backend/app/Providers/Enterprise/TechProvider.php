<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Contracts\SaysWhatWasPromised;
use App\Domain\Enterprise\Contracts\TellsWhatAiCost;
use App\Domain\Enterprise\Technology\CostRules;
use App\Domain\Enterprise\Technology\ProjectPlans;
use App\Domain\Enterprise\Technology\Views;
use App\Providers\Enterprise\Technology\ToldByTheLedgerOfAi;
use Illuminate\Support\ServiceProvider;

/** Technology: what software, clouds and services bring, cost and do. */
final class TechProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([
            Views\ProjectsView::class, Views\RecurringView::class, Views\StayingView::class, Views\PlansView::class, Views\CloudsView::class, Views\InterfacesView::class, Views\ModelsView::class, Views\ServicesView::class,
            Views\ProductView::class, Views\WorkView::class, Views\RisksView::class, Views\LicencesView::class,
        ], Areas::VIEWS);
        $this->app->bind(TellsWhatAiCost::class, ToldByTheLedgerOfAi::class);
        $this->app->when(Views\ServicesView::class)->needs('$promised')->giveTagged(SaysWhatWasPromised::TAG);
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::ENTERPRISE_PROJECT_PLAN_APPROVE, ProjectPlans::class);
            $rules->register(ApprovalOperation::ENTERPRISE_COST_RULE_CHANGE, CostRules::class);
        });
    }
}
