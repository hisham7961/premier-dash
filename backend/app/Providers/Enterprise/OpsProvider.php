<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Operations\AgreedByTwo;
use App\Domain\Enterprise\Operations\Looks;
use App\Domain\Enterprise\Operations\OperationalScore;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Enterprise\Operations\ProcessesMoved;
use App\Domain\Enterprise\Operations\Views\BesideView;
use App\Domain\Enterprise\Operations\Views\CapacityView;
use App\Domain\Enterprise\Operations\Views\HoldupsView;
use App\Domain\Enterprise\Operations\Views\ProcessView;
use App\Domain\Enterprise\Operations\Views\RecurringView;
use App\Domain\Enterprise\Operations\Views\ScoreView;
use App\Domain\Enterprise\Operations\Views\TargetsView;
use App\Domain\Enterprise\Operations\Views\TodayView;
use App\Domain\Enterprise\Operations\Views\TwiceView;
use App\Domain\Enterprise\Operations\Views\UnusedView;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use App\Domain\Strategy\Scoring\ScoreModels;
use Illuminate\Support\ServiceProvider;

/** How the work of a company runs: its processes, what was agreed on them, and what they come to. */
final class OpsProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([TodayView::class, ProcessView::class, HoldupsView::class, UnusedView::class, RecurringView::class, TwiceView::class, CapacityView::class, BesideView::class, TargetsView::class, ScoreView::class], Areas::VIEWS);
        $this->app->tag(ProcessesMoved::class, SaysWhatMoved::TAG);
        // What was found out about a company within a request is asked once by all blocks of a page.
        $this->app->scoped(Processes::class);
        $this->app->scoped(Looks::class);
        $this->app->afterResolving(DecisionRules::class, static fn (DecisionRules $rules) => $rules->register(ApprovalOperation::ENTERPRISE_PROCESS_AGREE, AgreedByTwo::class));
        $this->app->afterResolving(ScoreModels::class, static fn (ScoreModels $models) => OperationalScore::declare($models));
    }
}
