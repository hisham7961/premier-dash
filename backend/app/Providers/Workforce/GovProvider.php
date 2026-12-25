<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Access\SpendsForAnEmployee;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Workforce\Contracts;
use App\Domain\Workforce\Governance\AsksForApproval;
use App\Domain\Workforce\Governance\GrantDecision;
use App\Domain\Workforce\Governance\GrantsInForce;
use App\Domain\Workforce\Governance\HoldsInForce;
use App\Domain\Workforce\Governance\MoneyForAnEmployee;
use App\Domain\Workforce\Governance\Resolver;
use App\Domain\Workforce\Governance\VersionDecision;
use App\Domain\Workforce\Governance\WorkDecision;
use App\Domain\Workforce\Skills\AnswersASkill;
use Illuminate\Support\ServiceProvider;

/** What an employee may do, what was stopped, what was lent, and who says yes. */
final class GovProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Contracts\Capabilities::class, Resolver::class);
        $this->app->bind(Contracts\Holds::class, HoldsInForce::class);
        $this->app->bind(Contracts\Grants::class, GrantsInForce::class);
        $this->app->tag([AsksForApproval::class], AnswersASkill::class);
        $this->app->bind(SpendsForAnEmployee::class, MoneyForAnEmployee::class);
    }

    public function boot(): void
    {
        $this->callAfterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::WORKFORCE_VERSION_APPROVE, VersionDecision::class);
            $rules->register(ApprovalOperation::WORKFORCE_GRANT_GIVE, GrantDecision::class);
            $rules->register(ApprovalOperation::WORKFORCE_WORK_APPROVE, WorkDecision::class);
        });
    }
}
