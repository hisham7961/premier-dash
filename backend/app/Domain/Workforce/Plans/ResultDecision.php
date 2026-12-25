<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Workforce\Governance\AtTheGate;
use App\Domain\Workforce\Governance\InItsOffice;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceProject;

/**
 * What a project found out about the law is accepted by a person who may approve legal matters, and by nobody who asked
 * for it. A yes accepts the result. It files, signs and sends nothing.
 */
final readonly class ResultDecision implements DecisionRule, NamesWhoPrepared
{
    public function __construct(private ProjectDesk $desk, private AtTheGate $gate, private InItsOffice $inside) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        return array_filter([PlanDecision::project($request)?->asked_by]);
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $project = PlanDecision::project($request);

        return match (true) {
            $project === null => ['unknown:record'],
            ! $this->isTheSame($project, $request) => ['state_moved'],
            default => $this->inside->whyNot($request, $by, static fn (WorkforceOffice $office): array => OfficesInReach::holdsFor($by, Permissions::LEGAL_APPROVE_ACTIONS, $office) ? [] : ['not_permitted']),
        };
    }

    public function decided(Approval $decided, User $by): void
    {
        $this->inside->do($decided, $by, function (WorkforceOffice $office) use ($decided, $by): void {
            $project = WorkforceProject::query()->findOrFail($decided->subject_id);
            $this->desk->decidedElsewhere($project, (int) $decided->subject_version, $decided->status === Approval::APPROVED, $decided->decision_note, $by);
            $this->gate->answered($office, $decided, $by, ['deployment' => $project->chief_id, 'order' => $project->whole_id]);
        });
    }

    private function isTheSame(WorkforceProject $project, Approval $request): bool
    {
        return $project->state === WorkforceProject::TO_DECIDE && (string) $project->result_id === (string) $request->subject_version;
    }
}
