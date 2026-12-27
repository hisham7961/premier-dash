<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Enterprise\Operations\AgreedByTwo;
use App\Domain\Enterprise\Operations\Looks;
use App\Domain\Enterprise\Operations\OperationalScore;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Strategy\Scoring\ScoreModels;
use Illuminate\Support\ServiceProvider;

/** How the work of a company runs: its processes, what was agreed on them, and what they come to. */
final class OpsProvider extends ServiceProvider
{
    public function register(): void
    {
        // What was found out about a company within a request is asked once by all blocks of a page.
        $this->app->scoped(Processes::class);
        $this->app->scoped(Looks::class);
        $this->app->afterResolving(DecisionRules::class, static fn (DecisionRules $rules) => $rules->register(ApprovalOperation::ENTERPRISE_PROCESS_AGREE, AgreedByTwo::class));
        $this->app->afterResolving(ScoreModels::class, static fn (ScoreModels $models) => OperationalScore::declare($models));
    }
}
