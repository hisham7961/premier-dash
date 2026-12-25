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
use App\Models\StrategyDecisionVersion;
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

    /** What could not be laid where it belongs. It is tried again, and meanwhile whoever could decide there decides here. */
    private const NOT_LAID = ['the_board_is_not_there', 'the_gate_did_not_take_it'];

    /** Somebody on the board closed the question and said neither yes nor no to it. */
    private const CLOSED_THERE = 'the_board_closed_it';

    private const PRESSES = ['low' => Severity::LOW, 'normal' => Severity::MEDIUM, 'high' => Severity::HIGH, 'urgent' => Severity::CRITICAL];

    public function __construct(private Book $book, private TheBoard $board, private CompanyKnowledge $knowledge, private StrategySwitch $strategy, private AtTheGate $gate, private OfficeContext $offices) {}

    public function lay(WorkforceProject $project, WorkforceOffice $office, int $result): void
    {
        if ($project->decides === 'none') {
            $this->book->put($project, $office, WorkforceProject::COMPLETED, null, null, ['result_id' => $result]);

            return;
        }

        $laid = $this->laid($project, $office, $result);
        $this->waits($project, $office, $result, $laid, match (true) {
            $laid !== null => 'lies_'.$laid['kind'],
            $project->decides === 'strategic' => 'the_board_is_not_there',
            $project->decides === 'legal' => 'the_gate_did_not_take_it',
            default => null,
        });
    }

    /** What could not be laid before the board or the gate the last time, once more. Nothing is written where it still cannot. */
    public function again(WorkforceProject $project, WorkforceOffice $office): void
    {
        if ($project->state !== WorkforceProject::TO_DECIDE || $project->result_id === null || ! in_array($project->why, self::NOT_LAID, true)) {
            return;
        }

        $laid = $this->laid($project, $office, $project->result_id);
        $laid === null || $this->waits($project, $office, $project->result_id, $laid, 'lies_'.$laid['kind']);
    }

    /** Nobody is asked any more about a result that is not the last word, or of a project that is called off. */
    public function takeBack(WorkforceProject $project, ?User $by): void
    {
        $this->gate->drop(ApprovalOperation::WORKFORCE_DELIVERABLE_ACCEPT, $project, $by);

        foreach ($project->led_to as $one) {
            $one['kind'] === self::ON_THE_BOARD && $this->board->takeBack((int) $one['id'], $by);
        }
    }

    /** Whether somebody may say yes or no to the result here: whoever could where it belongs, and to a legal one nobody who asked for it. */
    public static function mayBeDecidedBy(WorkforceProject $project, User $by, WorkforceOffice $office): bool
    {
        return match ($project->decides) {
            'legal' => (int) $project->asked_by !== (int) $by->id && OfficesInReach::holdsFor($by, Permissions::LEGAL_APPROVE_ACTIONS, $office),
            'strategic' => OfficesInReach::holdsFor($by, Permissions::STRATEGY_APPROVE, $office),
            default => true,
        };
    }

    /** @return array{kind: string, id: int, result: int}|null where it lies now, or null where nobody took it */
    private function laid(WorkforceProject $project, WorkforceOffice $office, int $result): ?array
    {
        $asker = OfficesInReach::person($project->asked_by, (int) $office->id);

        // Asked in the name of whoever wanted it, and with what is open to them.
        return $asker === null || $project->decides === 'person' || OfficesInReach::whyNot($asker, (int) $office->id) !== null ? null
            : $this->offices->within($office, $asker, fn (WorkforceOffice $office, User $asker): ?array => $project->decides === 'strategic' ? $this->onTheBoard($project, $office, $asker, $result) : $this->atTheGate($project, $office, $asker, $result));
    }

    /** @param  array{kind: string, id: int, result: int}|null  $laid */
    private function waits(WorkforceProject $project, WorkforceOffice $office, int $result, ?array $laid, ?string $why): void
    {
        $this->book->put($project, $office, WorkforceProject::TO_DECIDE, null, $why, ['result_id' => $result, 'led_to' => $laid === null ? $project->led_to
            : [...array_values(array_filter($project->led_to, static fn (array $one): bool => [$one['kind'], $one['id']] !== [$laid['kind'], $laid['id']])), $laid]]);
    }

    /** Where this very result lies outside the office, or null: a person of the office decides. @return array{kind: string, id: int, result: int}|null */
    public static function liesWith(WorkforceProject $project): ?array
    {
        return $project->state === WorkforceProject::TO_DECIDE && str_starts_with((string) $project->why, 'lies_')
            ? array_find(array_reverse($project->led_to), static fn (array $one): bool => 'lies_'.$one['kind'] === $project->why && ($one['result'] ?? null) === $project->result_id) : null;
    }

    /** What the board of the company decided meanwhile on the result that lies there. Null: nothing yet. */
    public function whatTheBoardSaid(WorkforceProject $project): ?bool
    {
        $decision = $this->onTheBoardNow($project);

        return match (true) {
            $decision === null => null,
            in_array($decision->state, self::NO, true) => false,
            in_array($decision->state, self::YES, true) => self::wasApproved($decision) ? true : null,
            default => null,
        };
    }

    /** A question that was closed on the board without a word on it is a person's of the office again. */
    public function closedThere(WorkforceProject $project, WorkforceOffice $office): void
    {
        $decision = $this->onTheBoardNow($project);

        if ($decision?->state === StrategyDecision::CLOSED && ! self::wasApproved($decision)) {
            $this->book->put($project, $office, WorkforceProject::TO_DECIDE, null, self::CLOSED_THERE);
        }
    }

    private function onTheBoardNow(WorkforceProject $project): ?StrategyDecision
    {
        $lies = self::liesWith($project);

        return ($lies['kind'] ?? null) === self::ON_THE_BOARD ? StrategyDecision::query()->withoutGlobalScopes()->find($lies['id']) : null;
    }

    /** Closed can mean carried out, and dropped before anybody said yes. */
    private static function wasApproved(StrategyDecision $decision): bool
    {
        return $decision->state !== StrategyDecision::CLOSED || $decision->versions()->withoutGlobalScopes()->where('state', StrategyDecisionVersion::APPROVED)->exists();
    }

    /** A question for each result: the yes to one is no yes to another. @return array{kind: string, id: int, result: int}|null */
    private function onTheBoard(WorkforceProject $project, WorkforceOffice $office, User $asker, int $result): ?array
    {
        $company = $office->isOfAGroup() ? null : LegalEntity::query()->find($office->legal_entity_id);

        if ($company === null || ! $this->strategy->isOnFor($company) || ! OfficesInReach::holdsFor($asker, Permissions::STRATEGY_VIEW, $office)) {
            return null;
        }

        return ['kind' => self::ON_THE_BOARD, 'id' => $this->board->propose($this->knowledge->of($company), new Proposal(
            $project->plan->draft()->understood['kind'] ?? 'other', Said::of('strategy_workforce.asks', ['about' => $project->title]), self::PRESSES[$project->priority],
            'workforce.project:'.$project->id.':'.$result, '/workforce/projects/'.$project->id.'?office='.$office->id, $project->due_on?->toDateString(), needs: [Permissions::WORKFORCE_VIEW],
        ), $asker), 'result' => $result];
    }

    /** @return array{kind: string, id: int, result: int}|null */
    private function atTheGate(WorkforceProject $project, WorkforceOffice $office, User $asker, int $result): ?array
    {
        [$asked] = $this->gate->ask($office, ApprovalOperation::WORKFORCE_DELIVERABLE_ACCEPT, $project, (string) $result, ['purpose' => $project->title, 'result' => $result, 'risk' => $project->risk], $asker,
            about: ['deployment' => $project->chief_id, 'order' => $project->whole_id]);

        return $asked instanceof Approval ? ['kind' => self::AT_THE_GATE, 'id' => (int) $asked->id, 'result' => $result] : null;
    }
}
