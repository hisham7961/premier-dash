<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Contracts\Proposal;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\TheBoard;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Domain\Workforce\Governance\AtTheGate;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\StrategyDecision;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceProject;

/**
 * Lays a joined result before whoever decides on it: the board of the company for its strategy, the one gate of
 * approvals for what is legal, and a person of the office for the rest. The project keeps where it lies, and the
 * decision itself stands only there.
 */
final readonly class LaysBefore
{
    public const ON_THE_BOARD = 'strategy_decision';

    public const AT_THE_GATE = 'approval';

    /** The board of the company said no. */
    private const NO = [StrategyDecision::REJECTED];

    /** It said yes, or carries it out already. */
    private const YES = [StrategyDecision::APPROVED, StrategyDecision::IN_PROGRESS, StrategyDecision::CLOSED, StrategyDecision::OUTCOME_MEASURED];

    private const PRESSES = ['low' => Severity::LOW, 'normal' => Severity::MEDIUM, 'high' => Severity::HIGH, 'urgent' => Severity::CRITICAL];

    public function __construct(private Book $book, private TheBoard $board, private CompanyKnowledge $knowledge, private StrategySwitch $strategy, private AtTheGate $gate, private OfficeContext $offices) {}

    public function lay(WorkforceProject $project, WorkforceOffice $office, int $result): void
    {
        if ($project->decides === 'none') {
            $this->book->put($project, $office, WorkforceProject::COMPLETED, null, null, ['result_id' => $result]);

            return;
        }

        $asker = OfficesInReach::person($project->asked_by, (int) $office->id);
        $laid = null;

        if ($asker !== null && $project->decides !== 'person' && OfficesInReach::whyNot($asker, (int) $office->id) === null) {
            // Asked in the name of whoever wanted it, and with what is open to them.
            $laid = $this->offices->within($office, $asker, fn (WorkforceOffice $office, User $asker): ?array => $project->decides === 'strategic' ? $this->onTheBoard($project, $office, $asker) : $this->atTheGate($project, $office, $asker, $result));
        }

        $this->book->put($project, $office, WorkforceProject::TO_DECIDE, null, match (true) {
            $laid !== null => 'lies_'.$laid['kind'],
            $project->decides === 'strategic' => 'the_board_is_not_there',
            $project->decides === 'legal' => 'the_gate_did_not_take_it',
            default => null,
        }, ['result_id' => $result, 'led_to' => $laid === null ? $project->led_to : [...array_values(array_filter($project->led_to, static fn (array $one): bool => $one !== $laid)), $laid]]);
    }

    /** Where it lies outside the office, or null: a person of the office decides. @return array{kind: string, id: int}|null */
    public static function liesWith(WorkforceProject $project): ?array
    {
        return $project->state === WorkforceProject::TO_DECIDE && str_starts_with((string) $project->why, 'lies_')
            ? array_find(array_reverse($project->led_to), static fn (array $one): bool => 'lies_'.$one['kind'] === $project->why) : null;
    }

    /** What the board of the company decided meanwhile. Null: nothing yet. */
    public function whatTheBoardSaid(WorkforceProject $project): ?bool
    {
        $lies = self::liesWith($project);
        $state = ($lies['kind'] ?? null) === self::ON_THE_BOARD ? StrategyDecision::query()->withoutGlobalScopes()->whereKey($lies['id'])->value('state') : null;

        return match (true) {
            in_array($state, self::YES, true) => true,
            in_array($state, self::NO, true) => false,
            default => null,
        };
    }

    /** @return array{kind: string, id: int}|null */
    private function onTheBoard(WorkforceProject $project, WorkforceOffice $office, User $asker): ?array
    {
        $company = $office->isOfAGroup() ? null : LegalEntity::query()->find($office->legal_entity_id);

        if ($company === null || ! $this->strategy->isOnFor($company) || ! OfficesInReach::holdsFor($asker, Permissions::STRATEGY_VIEW, $office)) {
            return null;
        }

        return ['kind' => self::ON_THE_BOARD, 'id' => $this->board->propose($this->knowledge->of($company), new Proposal(
            $project->plan->draft()->understood['kind'] ?? 'other', Said::of('strategy_workforce.asks', ['about' => $project->title]), self::PRESSES[$project->priority],
            'workforce.project:'.$project->id, '/workforce/projects/'.$project->id.'?office='.$office->id, $project->due_on?->toDateString(), needs: [Permissions::WORKFORCE_VIEW],
        ), $asker)];
    }

    /** @return array{kind: string, id: int}|null */
    private function atTheGate(WorkforceProject $project, WorkforceOffice $office, User $asker, int $result): ?array
    {
        [$asked] = $this->gate->ask($office, ApprovalOperation::WORKFORCE_DELIVERABLE_ACCEPT, $project, (string) $result, ['purpose' => $project->title, 'result' => $result, 'risk' => $project->risk], $asker,
            about: ['deployment' => $project->chief_id, 'order' => $project->whole_id]);

        return $asked instanceof Approval ? ['kind' => self::AT_THE_GATE, 'id' => (int) $asked->id] : null;
    }
}
