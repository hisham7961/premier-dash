<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HoldsItsRecord;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Workforce\Governance\AtTheGate;
use App\Domain\Workforce\Governance\InItsOffice;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePlan;
use App\Models\WorkforceProject;
use RuntimeException;

/** A yes begins exactly the version of the plan that was asked about. A no leaves it, with the reason. */
final readonly class PlanDecision implements DecisionRule, HoldsItsRecord, NamesWhoPrepared
{
    public function __construct(private ProjectDesk $desk, private AtTheGate $gate, private InItsOffice $inside) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        $project = self::project($request);

        return $project === null ? [] : array_values(array_unique(array_filter([$project->asked_by, $this->plan($project, $request)?->user_id])));
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $project = self::project($request);

        return match (true) {
            $project === null => ['unknown:record'],
            $this->plan($project, $request) === null => ['state_moved'],
            default => $this->inside->whyNot($request, $by, static fn (WorkforceOffice $office): array => []),
        };
    }

    public function hold(Approval $request): void
    {
        $project = self::project($request);
        $project === null || OrderBoard::holdTheWorkOf((int) $project->office_id);
    }

    public function changedSince(Approval $request, User $by, string $act): array
    {
        $project = self::project($request);

        if ($project === null || $this->plan($project, $request) === null) {
            return ['state_moved'];
        }

        // Said to whoever says yes, before it is written that they did.
        return $act === Approval::APPROVED ? $this->inside->whyNot($request, $by, fn (WorkforceOffice $office): array => $this->desk->whatKeepsIt($project, $request, $office, $by)) : [];
    }

    public function decided(Approval $decided, User $by): void
    {
        $this->inside->do($decided, $by, function (WorkforceOffice $office) use ($decided, $by): void {
            $project = WorkforceProject::query()->findOrFail($decided->subject_id);
            $problems = $this->desk->answered($project, $decided, $office, $by);

            if ($problems !== []) {
                throw new RuntimeException('A plan was decided at the gate and did not begin: '.implode(', ', $problems));
            }

            $this->gate->answered($office, $decided, $by, ['deployment' => $project->chief_id, 'order' => $project->whole_id]);
        });
    }

    /** The version that was asked about, as long as it is the last one and says the same. */
    private function plan(WorkforceProject $project, Approval $request): ?WorkforcePlan
    {
        $last = $project->isOpen() ? WorkforcePlan::query()->whateverTheOffice()->where('project_id', $project->id)->latest('number')->first() : null;

        return $last?->state === WorkforcePlan::PROPOSED && (string) $last->number === (string) $request->subject_version && hash_equals($last->digest, (string) ($request->payload['digest'] ?? '')) ? $last : null;
    }

    public static function project(Approval $request): ?WorkforceProject
    {
        return WorkforceProject::query()->whateverTheOffice()->where('office_id', $request->payload['office'] ?? 0)->find($request->subject_id);
    }
}
