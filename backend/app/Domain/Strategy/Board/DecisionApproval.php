<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Money\Money;
use App\Domain\Strategy\Approval\ApprovedRecord;
use App\Domain\Strategy\Approval\HearsItIsNotAskedAnyMore;
use App\Domain\Strategy\Approval\WhatIsApproved;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\Approval;
use App\Models\StrategyBoardResult;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** A decision of the board goes through the one gate: a yes is given to one version, as it stood when it was asked. */
final readonly class DecisionApproval implements ApprovedRecord, HearsItIsNotAskedAnyMore
{
    public const TABLE = 'strategy_decision_versions';

    public const OPERATION = ApprovalOperation::STRATEGY_DECISION_APPROVE;

    public function __construct(private WhatChanged $changed, private CompanyKnowledge $knowledge, private Lifecycle $lifecycle, private Changes $changes) {}

    public function find(Approval $request, bool $lock = false): ?Model
    {
        return StrategyDecisionVersion::query()->whateverItNeeds()->when($lock, static fn ($versions) => $versions->lockForUpdate())->find($request->subject_id);
    }

    public function whatIsApproved(Model $record): WhatIsApproved
    {
        $chosen = array_find($record->options, static fn (array $one): bool => $one['key'] === $record->chosen);

        return new WhatIsApproved(
            title: mb_substr($record->question.': '.($chosen['name'] ?? ''), 0, 250),
            version: $record->version,
            contentDigest: DecisionDigest::ofAll($record),
            budget: isset($chosen['cost']) ? Money::of($chosen['cost']['amount'], $chosen['cost']['currency']) : null,
            assumptions: array_column($record->assumptions, 'text'),
            responsibleId: $record->responsible_id === null ? null : (int) $record->responsible_id,
            until: $record->holds_until?->toDateString(),
            scope: $record->scope === null ? null : mb_substr($record->scope, 0, 250),
            toKnow: self::whatTheBoardSaid($record),
        );
    }

    /**
     * What the board said of the option that was chosen: whether it advised it, what stands in its way and who
     * spoke against it. It is part of what is signed, so whoever says yes was told.
     *
     * @return list<array{said: array<string, mixed>, needs: list<string>}>
     */
    private static function whatTheBoardSaid(StrategyDecisionVersion $record): array
    {
        $session = $record->session()->whateverItNeeds()->first();
        $result = $session?->result()->whateverItNeeds()->first();

        if ($result === null) {
            return [];
        }

        $names = array_column($result->matrix, 'name', 'key');
        $its = array_find($result->matrix, static fn (array $one): bool => $one['key'] === $record->chosen);
        $said = match ($result->recommended) {
            null => Said::allFromKept($result->why),
            $record->chosen => [Said::of('strategy_board.before_yes.advised')],
            default => [Said::of('strategy_board.before_yes.advised_another', ['name' => $names[$result->recommended] ?? $result->recommended])],
        };
        $told = array_map(static fn (array $one): array => ['said' => $one, 'needs' => $result->needs ?? []], [...Said::allToKept($said), ...$its['blockers'] ?? []]);

        foreach ($session->voices()->whateverItNeeds()->orderBy('id')->get() as $voice) {
            if (in_array($record->chosen, $voice->against ?? [], true)) {
                $told[] = ['said' => Said::of('strategy_board.before_yes.speaks_against_it', ['voice' => Said::of('strategy_board.voices.'.$voice->voice.'.name')])->toKept(), 'needs' => $voice->needs ?? []];
            }
        }

        return $told;
    }

    /** Whether the law stands in the way of what was chosen. As everywhere in the center, nobody says yes past it. */
    public static function isForbidden(StrategyDecisionVersion $record, ?StrategyBoardResult $result): bool
    {
        $its = array_find($result->matrix ?? [], static fn (array $one): bool => $one['key'] === $record->chosen);

        return ($its['marks'][Criteria::LAW]['blocks'] ?? null) !== null;
    }

    public function preparers(Model $record): array
    {
        return array_values(array_unique(array_map(intval(...), $record->writers)));
    }

    public function objections(Model $record, User $by): array
    {
        $company = $record->legalEntity()->firstOrFail();
        $result = $record->session()->whateverItNeeds()->first()?->result()->whateverItNeeds()->first();
        $told = WhatChanged::toldTo($by, (int) $company->id, $this->changed->since($this->knowledge->of($company), $record));
        $mayRead = ! $told['withheld'] && Packet::mayRead($by, (int) $company->id, Packet::together([$result->needs ?? [], $record->measure['needs'] ?? []]));

        return array_values(array_filter([
            $record->state === StrategyDecisionVersion::WAITING ? null : 'state_moved',
            $result === null ? 'the_board_was_not_heard' : null,
            // Nobody says yes to what they were not shown.
            $mayRead ? null : 'part_not_shown',
            $mayRead && self::isForbidden($record, $result) ? 'law_stands_in_the_way' : null,
            $told['changed'] === [] ? null : 'changed_since_it_was_asked',
            $told['cannot_be_checked'] === [] ? null : 'cannot_be_checked_now',
        ]));
    }

    public function decided(Model $record, Approval $decided, User $by): void
    {
        $isApproved = $decided->status === Approval::APPROVED;
        $decision = Lifecycle::hold($record->decision()->whateverItNeeds()->firstOrFail());

        if ($isApproved) {
            StrategyDecisionVersion::query()->whateverItNeeds()->where('decision_id', $decision->id)->where('state', StrategyDecisionVersion::APPROVED)->update(['state' => StrategyDecisionVersion::REPLACED]);
        }

        $record->forceFill([
            'state' => $isApproved ? StrategyDecisionVersion::APPROVED : StrategyDecisionVersion::REFUSED, 'decided_by' => $by->id, 'decided_at' => now(), 'decided_note' => $decided->decision_note ?? null,
        ])->save();
        $this->lifecycle->move($decision, $isApproved ? StrategyDecision::APPROVED : StrategyDecision::REJECTED, $isApproved ? 'approved' : 'refused', $by, $record->version, $decided->decision_note ?? null,
            // Another version was agreed on, and nothing of this one has been begun.
            set: ['look_again' => [], 'holder_id' => $record->responsible_id, ...($isApproved ? ['began_on' => null] : [])]);
        $this->changes->tell($record->legalEntity()->firstOrFail(), new Change(Change::PLAN, now()->toImmutable(), $record->getTable(), (int) $record->id));
    }

    /** Taken back, the board has still been heard, and the version can be written on. */
    public function notAskedAnyMore(Model $record, Approval $request, ?User $by): void
    {
        if ($record->state !== StrategyDecisionVersion::WAITING) {
            return;
        }

        $record->forceFill(['state' => StrategyDecisionVersion::DRAFT, 'approval_id' => null, 'submitted_by' => null, 'submitted_at' => null, 'digest' => null])->save();
        $this->lifecycle->move(Lifecycle::hold($record->decision()->whateverItNeeds()->firstOrFail()), StrategyDecision::UNDER_REVIEW, 'withdrawn', $by, $record->version);
    }
}
