<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Continuity\Views\ContinuityView;
use App\Domain\Enterprise\Continuity\Views\HangsOnView;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use App\Domain\Enterprise\Written\KeepMoved;
use App\Domain\Enterprise\Written\Versions;
use Illuminate\Support\ServiceProvider;

/** What a company hangs on, its plans for the day something is gone, and how things are done there. */
final class KeepProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([HangsOnView::class, ContinuityView::class], Areas::VIEWS);
        $this->app->tag(KeepMoved::class, SaysWhatMoved::TAG);
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::ENTERPRISE_PLAN_APPROVE, Versions::class);
            $rules->register(ApprovalOperation::ENTERPRISE_PROCEDURE_APPROVE, Versions::class);
        });
    }
}
