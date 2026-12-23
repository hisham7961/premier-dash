<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\ExecutiveRoles;
use App\Domain\Ai\Executives\ExecutiveStep;
use App\Domain\Ai\Executives\StepAt;
use App\Domain\Ai\Executives\StepTold;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Workspace\Acts\ActProposals;
use App\Domain\Legal\Workspace\Acts\ActsWanted;
use App\Domain\Legal\Workspace\Acts\WorkWanted;
use App\Models\LegalExecutiveRun;
use App\Models\Task;

/**
 * What follows from the others: work on the task list, and requests for approval. Never an act.
 *
 * Work inside the business is opened at once. Anything that would leave it is asked about on the one
 * gate and ends there, whatever the review found and however late it is.
 */
final readonly class Actions implements ExecutiveStep
{
    /** Asked about in one review. The next one takes up the rest, after these have been decided. */
    private const ASKED_AT_ONCE = 25;

    public function __construct(private WorkWanted $work, private ActsWanted $acts, private ActProposals $proposals) {}

    public function key(): string
    {
        return 'actions';
    }

    public function role(): string
    {
        return ExecutiveRoles::COMPLIANCE_OFFICER;
    }

    public function task(): ?string
    {
        return null;
    }

    public function needs(): array
    {
        return [Permissions::LEGAL_VIEW];
    }

    public function opens(): array
    {
        return [Permissions::LEGAL_MANAGE_OBLIGATIONS];
    }

    public function take(StepAt $at): StepTold
    {
        $told = new StepTold('work_and_approvals', substr(hash('sha256', (string) json_encode(AutonomyCatalogue::manifest())), 0, 12));

        if (! $at->by->hasPermission(Permissions::LEGAL_MANAGE_OBLIGATIONS)) {
            return $told->found('nothing_opened', []);
        }

        $this->open($at, $told);
        $this->ask($at, $told);

        return $told;
    }

    private function open(StepAt $at, StepTold $told): void
    {
        $byTheOfficer = $at->run->cause === LegalExecutiveRun::BY_SCHEDULE;
        $work = $this->work->open(
            $at->entity, $at->until(), $at->by,
            $byTheOfficer ? Task::BY_THE_OFFICER : Task::BY_A_PERSON,
            $byTheOfficer && $at->run->legal_officer_run_id !== null ? (int) $at->run->legal_officer_run_id : null,
            ['legal_executive_run_id' => (int) $at->run->id],
        );

        foreach ($work['made'] as $one) {
            $told->restsOn([$one['duty']->determined_rule_version_id]);
            $told->made[] = [
                'kind' => 'task', 'id' => (int) $one['task']->id, 'new' => $one['new'],
                'about' => ['kind' => ActsWanted::DUTY, 'id' => (int) $one['duty']->id],
                'rule_version_id' => $one['duty']->determined_rule_version_id === null ? null : (int) $one['duty']->determined_rule_version_id,
                'due_on' => $one['duty']->due_on?->toDateString(),
            ];
        }

        self::count($told, 'work_opened', array_column($work['made'], 'new'));

        foreach ($work['problems'] as $problem) {
            $told->found('work_not_opened', ['problem' => explode(':', $problem, 2)[0]], StepTold::OPEN);
        }
    }

    private function ask(StepAt $at, StepTold $told): void
    {
        $wanted = $this->acts->of($at->entity, $at->today, $at->until(), $at->books->pluck('id')->map(static fn ($id): int => (int) $id)->all(), $this->owed($at));
        $asked = [];

        foreach (array_slice($wanted, 0, self::ASKED_AT_ONCE) as $act) {
            $put = $this->proposals->put($act, $at->by);

            if ($put['approval_id'] === null) {
                $told->found('not_asked', ['act' => $act->act, 'problem' => explode(':', $put['problems'][0] ?? 'refused', 2)[0]], StepTold::OPEN, null, $act->companyId);

                continue;
            }

            $asked[] = $put['state'];
            $told->restsOn([$act->ruleVersionId]);
            $told->made[] = [
                'kind' => 'approval', 'id' => $put['approval_id'], 'new' => $put['state'] === ActProposals::ASKED, 'act' => $act->act,
                'about' => $act->payload()['about'], 'rule_version_id' => $act->ruleVersionId, 'due_on' => $act->dueOn,
            ];

            if ($act->companyId !== null) {
                $told->companies[$act->companyId] = $act->companyId;
            }
        }

        foreach ([ActProposals::ASKED => 'approval_asked', ActProposals::WAITING => 'approval_waiting', ActProposals::DECIDED => 'approval_decided'] as $state => $code) {
            self::count($told, $code, array_map(static fn (string $one): bool => $one === $state, $asked));
        }

        if (count($wanted) > self::ASKED_AT_ONCE) {
            $told->found('more_to_ask', ['count' => count($wanted) - self::ASKED_AT_ONCE], StepTold::OPEN);
        }
    }

    /**
     * The duties the tax adviser found money still owed on, and whether a return or an assessment
     * says how much.
     *
     * @return array<int, string>
     */
    private function owed(StepAt $at): array
    {
        $owed = [];

        foreach ($at->before->get('taxes')?->findings ?? [] as $finding) {
            if (in_array($finding['code'], ['tax_owed', 'tax_overdue'], true) && ($finding['about']['kind'] ?? null) === ActsWanted::DUTY) {
                $owed[(int) $finding['about']['id']] = in_array($finding['with']['standing'] ?? null, ['filed', 'assessed'], true) ? 'recorded' : 'worked_out';
            }
        }

        return $owed;
    }

    /** @param  list<bool>  $which */
    private static function count(StepTold $told, string $code, array $which): void
    {
        $count = count(array_filter($which));

        if ($count > 0) {
            $told->found($code, ['count' => $count]);
        }
    }
}
