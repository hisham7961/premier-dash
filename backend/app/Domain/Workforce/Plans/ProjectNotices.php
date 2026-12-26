<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceProject;

/** Tells one person of a project that waits for them: it stands still, its result wants a decision, or its day has come. */
final readonly class ProjectNotices
{
    private const TOLD = [WorkforceProject::STUCK, WorkforceProject::TO_DECIDE];

    public function __construct(private NotificationDispatcher $dispatcher) {}

    public function moved(WorkforceProject $project, WorkforceOffice $office, ?User $by): void
    {
        in_array($project->state, self::TOLD, true) && $this->tell($project, $office, $project->state, (string) $project->state_at->getTimestamp(), $by);
    }

    /**
     * It began by an hour or by what was heard, and has a plan that waits for a yes, or a question.
     *
     * @param  string|null  $because  what more was heard since, for which it is told once more
     */
    public function waits(WorkforceProject $project, WorkforceOffice $office, ?string $because = null): void
    {
        $this->tell($project, $office, $project->state, $because ?? (string) $project->once_as, null);
    }

    /** That the day has come to look at what became of it. Once for each day that is named. */
    public function look(WorkforceProject $project, WorkforceOffice $office): void
    {
        $this->tell($project, $office, 'look', (string) $project->look_on?->toDateString(), null);
    }

    private function tell(WorkforceProject $project, WorkforceOffice $office, string $what, string $mark, ?User $by): void
    {
        $person = OfficesInReach::person($project->responsible_user_id, (int) $office->id) ?? OfficesInReach::person($project->asked_by, (int) $office->id);

        if ($person === null || $person->is($by) || OfficesInReach::whyNot($person, (int) $office->id) !== null) {
            return;
        }

        $companies = $office->companyIds();
        $this->dispatcher->dispatch(new Candidate(
            type: NotificationTypes::WORKFORCE_WAITS, companyId: null, dedupeKey: "workforce_project:{$project->id}:{$what}:{$mark}", severity: $what === WorkforceProject::STUCK ? 'warning' : 'info',
            title: (string) __('workforce_chief.notices.'.$what, locale: 'en'), titleAr: (string) __('workforce_chief.notices.'.$what, locale: 'ar'),
            body: $project->title, bodyAr: $project->title,
            data: ['project_id' => (int) $project->id, 'office_id' => (int) $office->id], deepLink: '/workforce/projects/'.$project->id.'?office='.$office->id,
            onlyForUserId: (int) $person->id, ageExempt: true, announceOnFirstRun: true, legalEntityId: $companies[0],
            needsCompanies: array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $companies)))),
        ), new DetectionWindow(null, now()->toImmutable()));
    }
}
