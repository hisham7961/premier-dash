<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Connect\Contracts\HearsOfASource;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Trust\ApprovedVoices;
use App\Domain\Enterprise\Trust\Approving;
use App\Domain\Enterprise\Trust\DoubtsOfAFigure;
use App\Domain\Enterprise\Trust\FiguresKnown;
use App\Domain\Enterprise\Trust\KeepsWhatWasReported;
use App\Domain\Enterprise\Trust\TrustMoved;
use App\Domain\Enterprise\Trust\Views\FigureOriginView;
use App\Domain\Enterprise\Trust\Views\ReportMadeView;
use App\Domain\Enterprise\Trust\Views\TrustView;
use App\Domain\Enterprise\Trust\WhoWasBelieved;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use App\Domain\Fabric\Authority\SomebodySpeaks;
use App\Domain\Fabric\Contracts\AsksForApproval;
use App\Domain\Fabric\Contracts\KnowsFigures;
use App\Domain\Fabric\Contracts\NotesAConflict;
use App\Domain\Fabric\Contracts\SaysWhatAgrees;
use App\Domain\Fabric\Contracts\SaysWhatIsClosed;
use App\Domain\Fabric\Reconcile\HowMuchIsTied;
use App\Domain\Fabric\Trust\Conflicts;
use App\Domain\Intelligence\Told\RemembersWhatItRestsOn;
use App\Domain\Intelligence\Told\SaysWhatIsDoubted;
use App\Domain\Intelligence\Told\SaysWhoSpeaks;
use App\Domain\Quality\SourceReadiness;
use App\Domain\Reporting\AReportWasMade;
use App\Jobs\Enterprise\LookForWhatDisagrees;
use App\Providers\Enterprise\Trust\ClosedDays;
use App\Providers\Enterprise\Trust\HearsOfAChange;
use App\Providers\Enterprise\Trust\WhatSourcesLack;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Who is believed, what contradicts, what changed at a source, and what of all that a figure has to say. */
final class TrustProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SaysWhatIsClosed::class, ClosedDays::class);
        $this->app->bind(NotesAConflict::class, Conflicts::class);
        $this->app->bind(SaysWhoSpeaks::class, ApprovedVoices::class);
        $this->app->bind(RemembersWhatItRestsOn::class, WhoWasBelieved::class);
        $this->app->bind(SaysWhatIsDoubted::class, DoubtsOfAFigure::class);
        $this->app->bind(KnowsFigures::class, FiguresKnown::class);
        $this->app->bind(AsksForApproval::class, Approving::class);
        $this->app->bind(SourceReadiness::class, WhatSourcesLack::class);
        $this->app->bind(SaysWhatAgrees::class, HowMuchIsTied::class);
        $this->app->tag([TrustView::class, FigureOriginView::class, ReportMadeView::class], Areas::VIEWS);
        $this->app->tag(TrustMoved::class, SaysWhatMoved::TAG);
        $this->app->tag(HearsOfAChange::class, HearsOfASource::TAG);
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::ENTERPRISE_AUTHORITY_APPROVE, Approving::class);
        });
    }

    public function boot(): void
    {
        // Whoever is believed now, or whatever is let pass now, is held against what was found before.
        Event::listen(SomebodySpeaks::class, static fn (SomebodySpeaks $change): mixed => LookForWhatDisagrees::dispatch($change->company));
        Event::listen(AReportWasMade::class, KeepsWhatWasReported::class);
    }
}
