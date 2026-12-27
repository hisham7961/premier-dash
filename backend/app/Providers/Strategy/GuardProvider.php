<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Intelligence\Insights\Watch\Ahead;
use App\Domain\Strategy\Approval\ApprovedRecords;
use App\Domain\Strategy\Contracts\AnswersForItself;
use App\Domain\Strategy\Contracts\AsksForAGuardian;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TellsWhatStands;
use App\Domain\Strategy\Guard\ApprovalOfARemedy;
use App\Domain\Strategy\Guard\ChangeOfAGuardian;
use App\Domain\Strategy\Guard\GuardFollow;
use App\Domain\Strategy\Guard\GuardHears;
use App\Domain\Strategy\Guard\GuardLook;
use App\Domain\Strategy\Guard\HowTheGuardiansDid;
use App\Domain\Strategy\Guard\IncidentOnAPlan;
use App\Domain\Strategy\Guard\OtherParts;
use App\Domain\Strategy\Guard\Questions;
use App\Domain\Strategy\Guard\RemedyDesk;
use App\Domain\Strategy\Guard\WhatTheGuardiansTell;
use App\Domain\Strategy\Planning\HangsOnAPlan;
use App\Domain\Strategy\Work\KindOfWork;
use App\Domain\Strategy\Work\KindsOfWork;
use App\Models\StrategyRemedy;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** The guardians of a company: their turns, what they hear, what they open and what they tell. */
final class GuardProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Ahead::class);
        $this->app->when(Questions::class)->needs('$askers')->giveTagged(AsksForAGuardian::TAG);
        $this->app->bind(OtherParts::class, static fn (Application $app): OtherParts => new OtherParts($app->tagged(SpeaksInABrief::class), $app->tagged(TellsWhatStands::class)));

        $this->app->tag([GuardLook::class, GuardFollow::class], TakesATurn::class);
        $this->app->tag(GuardHears::class, HearsOfAChange::class);
        $this->app->tag(HowTheGuardiansDid::class, AnswersForItself::class);
        $this->app->tag(IncidentOnAPlan::class, HangsOnAPlan::class);

        foreach ([SaysWhatWaits::class, TellsTheTower::class, IsFoundBySearch::class, SpeaksInABrief::class, StandsInThePortfolio::class] as $surface) {
            $this->app->tag(WhatTheGuardiansTell::class, $surface);
        }

        $this->app->afterResolving(ApprovedRecords::class, static function (ApprovedRecords $records): void {
            $records->register(ApprovalOperation::STRATEGY_GUARDIAN_CHANGE, ChangeOfAGuardian::class);
            $records->register(ApprovalOperation::STRATEGY_REMEDY_APPROVE, ApprovalOfARemedy::class);
        });
        $this->app->afterResolving(KindsOfWork::class, static fn (KindsOfWork $kinds) => $kinds->register(new KindOfWork(
            StrategyRemedy::class, RemedyDesk::KIND, 'Remedy of an incident', 'معالجة حادثة', Permissions::STRATEGY_VIEW, Permissions::STRATEGY_PREPARE,
        )));
    }
}
