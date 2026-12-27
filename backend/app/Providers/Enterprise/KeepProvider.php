<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Continuity\Views\ContinuityView;
use App\Domain\Enterprise\Continuity\Views\HangsOnView;
use App\Domain\Enterprise\Contracts\CanBeFound;
use App\Domain\Enterprise\Contracts\TellsHowCasesWent;
use App\Domain\Enterprise\Procedures\CasesTold;
use App\Domain\Enterprise\Procedures\Conformance;
use App\Domain\Enterprise\Procedures\FoundBySearch;
use App\Domain\Enterprise\Procedures\Views\ProceduresView;
use App\Domain\Enterprise\Search\FoundInTheCenter;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use App\Domain\Enterprise\Written\KeepMoved;
use App\Domain\Enterprise\Written\Versions;
use App\Domain\Workforce\Knowledge\Source;
use App\Providers\Enterprise\Keep\ProceduresForEmployees;
use App\Providers\Enterprise\Keep\ViewsForEmployees;
use Illuminate\Support\ServiceProvider;

/** What a company hangs on, its plans for the day something is gone, and how things are done there. */
final class KeepProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([HangsOnView::class, ContinuityView::class, ProceduresView::class], Areas::VIEWS);
        $this->app->tag(KeepMoved::class, SaysWhatMoved::TAG);
        $this->app->tag(FoundBySearch::class, CanBeFound::TAG);
        $this->app->when(FoundInTheCenter::class)->needs('$kinds')->giveTagged(CanBeFound::TAG);
        $this->app->tag([ProceduresForEmployees::class, ViewsForEmployees::class], Source::class);
        $this->app->tag(CasesTold::class, TellsHowCasesWent::TAG);
        $this->app->when(Conformance::class)->needs('$sources')->giveTagged(TellsHowCasesWent::TAG);
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::ENTERPRISE_PLAN_APPROVE, Versions::class);
            $rules->register(ApprovalOperation::ENTERPRISE_PROCEDURE_APPROVE, Versions::class);
        });
    }
}
